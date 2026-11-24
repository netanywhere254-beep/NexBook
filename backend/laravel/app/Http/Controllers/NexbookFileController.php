<?php

namespace App\Http\Controllers;

use App\Models\NexbookFile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class NexbookFileController extends Controller
{
    public function editor(): \\Illuminate\\View\\View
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
