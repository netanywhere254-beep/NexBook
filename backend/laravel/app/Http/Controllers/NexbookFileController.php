<?php

namespace App\Http\Controllers;

use App\Models\NexbookFile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class NexbookFileController extends Controller
{
    public function editor(): \Illuminate\View\View
    {
        return view('nexbook.file-studio');
    }

    private const ALLOWED_MIMES = [
        'pdf', 'docx', 'odt', 'rtf', 'txt', 'md',
        'xlsx', 'csv', 'pptx', 'jpg', 'jpeg', 'png', 'webp',
    ];

    public function index(Request $request): JsonResponse
    {
        $organization = $request->attributes->get('activeOrganization');
        $files = NexbookFile::query()
            ->where('organization_id', $organization->id)
            ->select(['id', 'original_name', 'mime_type', 'extension', 'size_bytes', 'sha256', 'processing_status', 'created_at'])
            ->latest()
            ->paginate(30);

        return response()->json($files);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'file' => ['required', 'file', 'max:25600', 'mimes:' . implode(',', self::ALLOWED_MIMES)],
        ]);

        $upload = $data['file'];
        $extension = strtolower($upload->getClientOriginalExtension());
        abort_unless(in_array($extension, self::ALLOWED_MIMES, true), 422, 'This file extension is not supported.');

        $organization = $request->attributes->get('activeOrganization');
        $path = $upload->store('nexbook/files/' . $organization->id, 'local');
        if (!$path) {
            return response()->json(['message' => 'The file could not be stored.'], 500);
        }

        $record = NexbookFile::create([
            'organization_id' => $organization->id,
            'uploaded_by' => $request->user()->id,
            'original_name' => Str::limit(basename($upload->getClientOriginalName()), 255, ''),
            'storage_path' => $path,
            'mime_type' => $upload->getMimeType() ?: 'application/octet-stream',
            'extension' => $extension,
            'size_bytes' => (int) $upload->getSize(),
            'sha256' => hash_file('sha256', $upload->getRealPath()),
            'processing_status' => 'stored',
            'metadata' => ['conversion' => 'not_started', 'preview' => 'not_generated'],
        ]);

        return response()->json([
            'data' => $record->only(['id', 'original_name', 'mime_type', 'extension', 'size_bytes', 'sha256', 'processing_status', 'created_at']),
            'notice' => 'Stored privately. Conversion and preview are not enabled until the isolated processing service is configured.',
        ], 201);
    }

    public function textContent(Request $request, int $file): JsonResponse
    {
        $record = $this->owned($request, $file);
        abort_unless(in_array($record->extension, ['txt', 'md'], true), 415, 'Only plain text and Markdown files can be edited here.');
        abort_unless(Storage::disk('local')->exists($record->storage_path), 404);
        abort_if($record->size_bytes > 1_000_000, 413, 'This file is too large for the text editor.');

        $content = Storage::disk('local')->get($record->storage_path);
        abort_unless(is_string($content) && mb_check_encoding($content, 'UTF-8') && !str_contains($content, chr(0)), 415, 'This file is not valid UTF-8 text.');
        abort_unless(hash_equals((string) $record->sha256, hash('sha256', $content)), 409, 'Stored file integrity check failed.');

        return response()->json(['data' => [
            'id' => $record->id,
            'name' => $record->original_name,
            'extension' => $record->extension,
            'content' => $content,
            'sha256' => $record->sha256,
        ]]);
    }

    public function updateText(Request $request, int $file): JsonResponse
    {
        $organization = $request->attributes->get('activeOrganization');
        $data = $request->validate([
            'content' => ['present', 'string', 'max:1000000'],
            'expected_sha256' => ['required', 'string', 'size:64', 'regex:/^[a-f0-9]{64}$/i'],
        ]);
        abort_unless(mb_check_encoding($data['content'], 'UTF-8') && !str_contains($data['content'], chr(0)), 422, 'Text content must be valid UTF-8 without null bytes.');
        abort_if(strlen($data['content']) > 1_000_000, 413, 'Text files are limited to 1 MB in the editor.');

        $newPath = null;
        $oldPath = null;
        try {
            $record = DB::transaction(function () use ($organization, $file, $data, &$newPath, &$oldPath): NexbookFile {
                $record = NexbookFile::query()
                    ->where('organization_id', $organization->id)
                    ->lockForUpdate()
                    ->findOrFail($file);
                abort_unless(in_array($record->extension, ['txt', 'md'], true), 415, 'Only plain text and Markdown files can be edited here.');
                abort_unless(hash_equals((string) $record->sha256, strtolower($data['expected_sha256'])), 409, 'This file changed since you opened it. Reload before saving.');

                $oldPath = $record->storage_path;
                $newPath = 'nexbook/files/' . $organization->id . '/edited/' . Str::uuid() . '.' . $record->extension;
                if (!Storage::disk('local')->put($newPath, $data['content'])) {
                    throw new \RuntimeException('The edited file could not be stored.');
                }

                $record->forceFill([
                    'storage_path' => $newPath,
                    'size_bytes' => strlen($data['content']),
                    'sha256' => hash('sha256', $data['content']),
                    'mime_type' => $record->extension === 'md' ? 'text/markdown' : 'text/plain',
                ])->save();

                return $record;
            });
        } catch (\Throwable $exception) {
            if ($newPath !== null) {
                Storage::disk('local')->delete($newPath);
            }
            throw $exception;
        }

        if ($oldPath !== null && $oldPath !== $newPath) {
            Storage::disk('local')->delete($oldPath);
        }

        return response()->json(['data' => [
            'id' => $record->id,
            'size_bytes' => $record->size_bytes,
            'sha256' => $record->sha256,
            'updated_at' => $record->updated_at,
        ]]);
    }

    public function download(Request $request, int $file): Response
    {
        $record = $this->owned($request, $file);
        abort_unless(Storage::disk('local')->exists($record->storage_path), 404);

        $safeName = preg_replace('/[\r\n"]+/', '_', basename($record->original_name)) ?: 'download.' . $record->extension;
        return Storage::disk('local')->download($record->storage_path, $safeName, [
            'Content-Type' => $record->mime_type,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function destroy(Request $request, int $file): Response
    {
        $record = $this->owned($request, $file);
        Storage::disk('local')->delete($record->storage_path);
        $record->delete();

        return response()->noContent();
    }

    private function owned(Request $request, int $id): NexbookFile
    {
        $organization = $request->attributes->get('activeOrganization');
        return NexbookFile::query()
            ->where('organization_id', $organization->id)
            ->findOrFail($id);
    }
}
