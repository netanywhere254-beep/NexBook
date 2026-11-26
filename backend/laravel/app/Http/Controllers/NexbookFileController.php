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


    public function previewCsv(Request $request, int $file): JsonResponse
    {
        $record = $this->owned($request, $file);
        abort_unless($record->extension === 'csv', 415, 'CSV preview is available only for CSV files.');
        abort_if($record->size_bytes > 5_000_000, 413, 'CSV import preview is limited to 5 MB.');
        abort_unless(Storage::disk('local')->exists($record->storage_path), 404);

        $path = Storage::disk('local')->path($record->storage_path);
        $contents = file_get_contents($path);
        abort_unless(is_string($contents), 500, 'The stored CSV could not be read.');
        abort_unless(mb_check_encoding($contents, 'UTF-8') && !str_contains($contents, chr(0)), 415, 'CSV files must be valid UTF-8 text without null bytes.');
        abort_unless(hash_equals((string) $record->sha256, hash('sha256', $contents)), 409, 'Stored file integrity check failed.');

        $stream = fopen($path, 'rb');
        abort_unless($stream !== false, 500, 'The CSV could not be opened.');
        try {
            $headers = fgetcsv($stream, 0, ',', '"', '');
            abort_unless(is_array($headers) && count($headers) > 0 && count($headers) <= 100, 422, 'CSV must contain between 1 and 100 columns in its first row.');

            $headers[0] = preg_replace('/^\\xEF\\xBB\\xBF/', '', (string) $headers[0]) ?? (string) $headers[0];
            $headers = array_map(static fn ($value): string => trim((string) $value), $headers);
            abort_if(in_array('', $headers, true), 422, 'Every CSV column must have a heading.');

            $normalised = array_map(static fn (string $value): string => mb_strtolower($value), $headers);
            abort_if(count(array_unique($normalised)) !== count($normalised), 422, 'CSV column headings must be unique.');

            $rows = [];
            $rowErrors = [];
            $totalRows = 0;
            while (($values = fgetcsv($stream, 0, ',', '"', '')) !== false) {
                if ($values === [null] || $values === []) {
                    continue;
                }

                $totalRows++;
                if ($totalRows > 500) {
                    return response()->json([
                        'message' => 'CSV preview is limited to 500 data rows. Split the file into smaller imports.',
                        'data' => ['valid' => false, 'headers' => $headers, 'rows' => $rows, 'row_errors' => $rowErrors, 'total_rows' => $totalRows - 1],
                    ], 422);
                }

                if (count($values) !== count($headers)) {
                    $rowErrors[] = [
                        'row' => $totalRows + 1,
                        'message' => 'This row contains ' . count($values) . ' values; expected ' . count($headers) . '.',
                    ];
                }

                if (count($rows) < 25) {
                    $normalisedValues = array_slice(array_pad($values, count($headers), null), 0, count($headers));
                    $rows[] = array_combine($headers, array_map(static fn ($value) => $value === null ? '' : (string) $value, $normalisedValues));
                }
            }
        } finally {
            fclose($stream);
        }

        return response()->json(['data' => [
            'valid' => count($rowErrors) === 0 && $totalRows > 0,
            'headers' => $headers,
            'rows' => $rows,
            'row_errors' => $rowErrors,
            'total_rows' => $totalRows,
            'preview_rows' => count($rows),
            'notice' => 'Preview only. No accounting records have been created or changed.',
        ]]);
    }

    public function mapCsvTransactions(Request $request, int $file): JsonResponse
    {
        $record = $this->owned($request, $file);
        abort_unless($record->extension === 'csv', 415, 'Transaction mapping is available only for CSV files.');
        abort_if($record->size_bytes > 5_000_000, 413, 'CSV mapping is limited to 5 MB.');
        abort_unless(Storage::disk('local')->exists($record->storage_path), 404);

        $mapping = $request->validate([
            'mapping' => ['required', 'array'],
            'mapping.date' => ['required', 'string', 'max:100'],
            'mapping.description' => ['required', 'string', 'max:100'],
            'mapping.amount' => ['required', 'string', 'max:100'],
            'mapping.reference' => ['nullable', 'string', 'max:100'],
        ])['mapping'];

        $stream = fopen(Storage::disk('local')->path($record->storage_path), 'rb');
        abort_unless($stream !== false, 500, 'The CSV could not be opened.');
        try {
            $headers = fgetcsv($stream, 0, ',', '"', '');
            abort_unless(is_array($headers) && count($headers) > 0 && count($headers) <= 100, 422, 'The CSV headings are invalid.');
            $headers[0] = preg_replace('/^\\xEF\\xBB\\xBF/', '', (string) $headers[0]) ?? (string) $headers[0];
            $headers = array_map(static fn ($value): string => trim((string) $value), $headers);
            $normalised = array_map(static fn (string $value): string => mb_strtolower($value), $headers);
            abort_if(in_array('', $headers, true) || count(array_unique($normalised)) !== count($normalised), 422, 'CSV headings must be non-empty and unique.');

            $selected = array_filter($mapping, static fn ($value) => $value !== null && $value !== '');
            abort_if(count(array_unique($selected)) !== count($selected), 422, 'Each mapped field must use a different CSV column.');
            foreach (['date', 'description', 'amount'] as $required) {
                abort_unless(in_array($mapping[$required], $headers, true), 422, 'Select an existing CSV column for each required field.');
            }
            abort_if(!empty($mapping['reference']) && !in_array($mapping['reference'], $headers, true), 422, 'The reference mapping must use an existing CSV column.');

            $indexes = array_flip($headers);
            $rows = [];
            $issues = [];
            $rowNumber = 1;
            while (($values = fgetcsv($stream, 0, ',', '"', '')) !== false) {
                if ($values === [null] || $values === []) continue;
                $rowNumber++;
                if ($rowNumber > 501) {
                    return response()->json(['message' => 'CSV mapping is limited to 500 data rows. Split the file into smaller imports.'], 422);
                }
                if (count($values) !== count($headers)) {
                    $issues[] = ['row' => $rowNumber, 'field' => 'row', 'message' => 'The number of values does not match the headings.'];
                    continue;
                }

                $date = trim((string) $values[$indexes[$mapping['date']]]);
                $description = trim((string) $values[$indexes[$mapping['description']]]);
                $amountRaw = trim((string) $values[$indexes[$mapping['amount']]]);
                $amount = str_replace([',', ' '], '', $amountRaw);
                $dateValid = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
                $dateErrors = \DateTimeImmutable::getLastErrors();
                if (!$dateValid || ($dateErrors !== false && ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0)) || $dateValid->format('Y-m-d') !== $date) {
                    $issues[] = ['row' => $rowNumber, 'field' => 'date', 'message' => 'Use an unambiguous YYYY-MM-DD date.'];
                }
                if ($description === '') $issues[] = ['row' => $rowNumber, 'field' => 'description', 'message' => 'Description is required.'];
                if ($amount === '' || !preg_match('/^-?\\d+(?:\\.\\d{1,2})?$/', $amount)) {
                    $issues[] = ['row' => $rowNumber, 'field' => 'amount', 'message' => 'Amount must be a number with no more than two decimal places.'];
                }
                if (count($rows) < 25) {
                    $rows[] = [
                        'source_row' => $rowNumber,
                        'date' => $date,
                        'description' => $description,
                        'amount' => $amountRaw,
                        'reference' => !empty($mapping['reference']) ? trim((string) $values[$indexes[$mapping['reference']]]) : null,
                    ];
                }
            }
        } finally {
            fclose($stream);
        }

        return response()->json(['data' => [
            'valid' => count($issues) === 0 && $rowNumber > 1,
            'total_rows' => max(0, $rowNumber - 1),
            'preview_rows' => $rows,
            'issues' => $issues,
            'notice' => 'Mapped preview only. No transactions, journal entries, or balances have been created or changed.',
        ]]);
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
