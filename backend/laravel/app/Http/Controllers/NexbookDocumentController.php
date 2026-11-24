<?php

namespace App\Http\Controllers;

use App\Models\NexbookDocument;
use App\Models\NexbookDocumentRevision;
use App\Services\Nexisp\NexbookDocxExportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\View\View;

class NexbookDocumentController extends Controller
{
    public function editor(): View
    {
        return view('nexbook.writer');
    }

    public function index(Request $request): JsonResponse
    {
        $organization = $request->attributes->get('activeOrganization');
        $query = NexbookDocument::query()
            ->where('organization_id', $organization->id)
            ->select(['id', 'title', 'format', 'tags', 'is_favorite', 'version', 'updated_at'])
            ->latest('updated_at');

        if ($request->filled('search')) {
            $data = $request->validate(['search' => ['string', 'max:120']]);
            $term = trim($data['search']);
            $query->where(function ($builder) use ($term): void {
                $builder->where('title', 'like', '%' . addcslashes($term, '%_') . '%')
                    ->orWhere('content', 'like', '%' . addcslashes($term, '%_') . '%');
            });
        }

        if ($request->boolean('favorites')) {
            $query->where('is_favorite', true);
        }

        return response()->json($query->paginate(min(max((int) $request->query('per_page', 20), 1), 100)));
    }

    public function store(Request $request): JsonResponse
    {
        $organization = $request->attributes->get('activeOrganization');
        $data = $this->validatedDocument($request);
        $document = DB::transaction(function () use ($organization, $request, $data): NexbookDocument {
            $document = NexbookDocument::create([
                ...$data,
                'organization_id' => $organization->id,
                'created_by' => $request->user()->id,
                'format' => $data['format'] ?? 'markdown',
                'version' => 1,
                'updated_by' => $request->user()->id,
            ]);
            $this->snapshot($document, (int) $request->user()->id);
            return $document;
        });

        return response()->json(['data' => $document], 201);
    }

    public function show(Request $request, int $document): JsonResponse
    {
        return response()->json(['data' => $this->ownedDocument($request, $document)]);
    }

    public function update(Request $request, int $document): JsonResponse
    {
        $data = $this->validatedDocument($request);
        $record = DB::transaction(function () use ($request, $document, $data): NexbookDocument {
            $record = $this->ownedDocument($request, $document, true);
            $record->fill([...$data, 'updated_by' => $request->user()->id]);
            if ($record->isDirty(['title', 'content', 'format', 'tags', 'is_favorite'])) {
                $record->version++;
                $record->save();
                $this->snapshot($record, (int) $request->user()->id);
            }
            return $record->refresh();
        });

        return response()->json(['data' => $record]);
    }

    public function destroy(Request $request, int $document): Response
    {
        $this->ownedDocument($request, $document)->delete();
        return response()->noContent();
    }

    public function revisions(Request $request, int $document): JsonResponse
    {
        $record = $this->ownedDocument($request, $document);
        return response()->json(['data' => $record->revisions()->get([
            'id', 'document_id', 'edited_by', 'version', 'title', 'format', 'created_at',
        ])]);
    }

    public function restoreRevision(Request $request, int $document, int $revision): JsonResponse
    {
        $record = $this->ownedDocument($request, $document);
        $snapshot = NexbookDocumentRevision::query()
            ->where('document_id', $record->id)
            ->whereKey($revision)
            ->firstOrFail();

        $record = DB::transaction(function () use ($record, $snapshot, $request): NexbookDocument {
            $record = NexbookDocument::query()->where('organization_id', $record->organization_id)
                ->lockForUpdate()->findOrFail($record->id);
            $record->title = $snapshot->title;
            $record->content = $snapshot->content;
            $record->format = $snapshot->format;
            $record->version++;
            $record->updated_by = $request->user()->id;
            $record->save();
            $this->snapshot($record, (int) $request->user()->id);
            return $record->refresh();
        });

        return response()->json(['data' => $record]);
    }

    public function export(Request $request, int $document, NexbookDocxExportService $docx): Response
    {
        $record = $this->ownedDocument($request, $document);
        $format = $request->query('format', 'txt');
        abort_unless(in_array($format, ['txt', 'md', 'rtf', 'docx'], true), 422, 'Supported formats: docx, rtf, txt, md.');

        $base = str($record->title)->slug()->limit(80, '')->toString() ?: 'nexbook-note';
        $content = (string) $record->content;
        if ($format === 'docx') {
            $paragraphs = [];
            foreach (preg_split('/\\r\\n|\\r|\\n/', $content) ?: [] as $line) {
                $style = 'Normal';
                $text = $line;
                if ($record->format === 'markdown') {
                    if (preg_match('/^###\\s+(.*)$/', $line, $match)) {
                        $style = 'Heading3'; $text = $match[1];
                    } elseif (preg_match('/^##\\s+(.*)$/', $line, $match)) {
                        $style = 'Heading2'; $text = $match[1];
                    } elseif (preg_match('/^#\\s+(.*)$/', $line, $match)) {
                        $style = 'Heading1'; $text = $match[1];
                    } elseif (str_starts_with($line, '> ')) {
                        $style = 'Quote'; $text = substr($line, 2);
                    } elseif (str_starts_with($line, '- ') || str_starts_with($line, '* ')) {
                        $style = 'ListParagraph'; $text = '• ' . substr($line, 2);
                    }
                }
                $paragraphs[] = ['style' => $style, 'text' => $text];
            }
            array_unshift($paragraphs, ['style' => 'Title', 'text' => $record->title]);
            return $docx->download($base . '.docx', $paragraphs);
        }

        if ($format === 'rtf') {
            $slash = chr(92);
            $escaped = str_replace($slash, $slash . $slash, $content);
            $escaped = str_replace(['{', '}'], [$slash . '{', $slash . '}'], $escaped);
            $escaped = str_replace(["\r\n", "\n", "\r"], [$slash . 'par ', $slash . 'par ', ''], $escaped);
            $body = '{' . $slash . 'rtf1' . $slash . 'ansi' . $slash . 'deff0 {' . $slash . 'fonttbl {' . $slash . 'f0 Arial;}}' . $slash . 'f0' . $slash . 'fs22 ' . $escaped . '}';
            return response($body, 200, [
                'Content-Type' => 'application/rtf; charset=utf-8',
                'Content-Disposition' => 'attachment; filename="' . $base . '.rtf"',
            ]);
        }

        return response($content, 200, [
            'Content-Type' => 'text/plain; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="' . $base . '.' . $format . '"',
        ]);
    }

    private function validatedDocument(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'min:1', 'max:180'],
            'content' => ['nullable', 'string', 'max:1000000'],
            'format' => ['sometimes', 'string', 'in:markdown,plain'],
            'tags' => ['sometimes', 'array', 'max:20'],
            'tags.*' => ['string', 'max:40'],
            'is_favorite' => ['sometimes', 'boolean'],
        ]);
    }

    private function ownedDocument(Request $request, int $id, bool $lock = false): NexbookDocument
    {
        $organization = $request->attributes->get('activeOrganization');
        $query = NexbookDocument::query()->where('organization_id', $organization->id);
        if ($lock) {
            $query->lockForUpdate();
        }
        return $query->findOrFail($id);
    }

    private function snapshot(NexbookDocument $document, int $userId): void
    {
        NexbookDocumentRevision::create([
            'document_id' => $document->id,
            'edited_by' => $userId,
            'version' => $document->version,
            'title' => $document->title,
            'content' => $document->content,
            'format' => $document->format,
        ]);
    }
}
