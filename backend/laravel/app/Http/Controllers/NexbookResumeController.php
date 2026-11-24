<?php

namespace App\Http\Controllers;

use App\Models\NexbookResume;
use App\Services\Nexisp\NexbookDocxExportService;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NexbookResumeController extends Controller
{
    public function editor(): \Illuminate\View\View
    {
        return view('nexbook.resume-studio');
    }

    public function index(Request $request): JsonResponse
    {
        $organization = $request->attributes->get('activeOrganization');
        return response()->json(NexbookResume::query()
            ->where('organization_id', $organization->id)
            ->select(['id', 'title', 'template_key', 'status', 'version', 'updated_at'])
            ->latest('updated_at')->paginate(20));
    }

    public function store(Request $request): JsonResponse
    {
        $organization = $request->attributes->get('activeOrganization');
        $data = $this->validated($request);
        $resume = NexbookResume::create([
            ...$data,
            'organization_id' => $organization->id,
            'created_by' => $request->user()->id,
        ]);
        return response()->json(['data' => $resume->refresh()], 201);
    }

    public function show(Request $request, int $resume): JsonResponse
    {
        return response()->json(['data' => $this->owned($request, $resume)]);
    }

    public function update(Request $request, int $resume): JsonResponse
    {
        $record = $this->owned($request, $resume);
        $data = $this->validated($request);
        $record->fill($data);
        $record->version++;
        $record->save();
        return response()->json(['data' => $record->refresh()]);
    }

    public function export(Request $request, int $resume, NexbookDocxExportService $docx): Response
    {
        $record = $this->owned($request, $resume);
        $content = $record->content ?? [];
        $personal = $content['personal'] ?? [];
        $paragraphs = [
            ['style' => 'Title', 'text' => (string) ($personal['name'] ?? $record->title)],
            ['style' => 'Normal', 'text' => implode(' · ', array_filter([
                $personal['email'] ?? null, $personal['phone'] ?? null, $personal['location'] ?? null,
            ]))],
        ];

        $sections = [
            'PROFILE' => isset($content['summary']) ? [(string) $content['summary']] : [],
            'EXPERIENCE' => $content['experience'] ?? [],
            'EDUCATION' => $content['education'] ?? [],
            'SKILLS' => isset($content['skills']) ? [implode(' · ', $content['skills'])] : [],
            'CERTIFICATIONS' => $content['certifications'] ?? [],
            'LANGUAGES' => $content['languages'] ?? [],
            'REFERENCES' => $content['references'] ?? [],
        ];
        foreach ($sections as $heading => $items) {
            if (!is_array($items) || $items === []) continue;
            $paragraphs[] = ['style' => 'Heading1', 'text' => $heading];
            foreach ($items as $item) {
                if (is_scalar($item) && trim((string) $item) !== '') {
                    $paragraphs[] = ['style' => 'ListParagraph', 'text' => '• ' . trim((string) $item)];
                }
            }
        }

        $filename = str($record->title)->slug()->limit(80, '')->toString() ?: 'nexbook-resume';
        return $docx->download($filename . '.docx', $paragraphs);
    }

    public function destroy(Request $request, int $resume): JsonResponse
    {
        $this->owned($request, $resume)->delete();
        return response()->json([], 204);
    }

    private function owned(Request $request, int $id): NexbookResume
    {
        $organization = $request->attributes->get('activeOrganization');
        return NexbookResume::query()->where('organization_id', $organization->id)->findOrFail($id);
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'min:1', 'max:180'],
            'template_key' => ['required', 'string', 'in:professional,modern,classic,creative,compact'],
            'status' => ['sometimes', 'string', 'in:draft,ready,archived'],
            'content' => ['required', 'array'],
            'content.personal' => ['sometimes', 'array'],
            'content.personal.name' => ['sometimes', 'string', 'max:160'],
            'content.personal.email' => ['sometimes', 'nullable', 'email', 'max:254'],
            'content.personal.phone' => ['sometimes', 'nullable', 'string', 'max:40'],
            'content.personal.location' => ['sometimes', 'nullable', 'string', 'max:160'],
            'content.summary' => ['sometimes', 'string', 'max:5000'],
            'content.experience' => ['sometimes', 'array', 'max:30'],
            'content.experience.*' => ['string', 'max:5000'],
            'content.education' => ['sometimes', 'array', 'max:30'],
            'content.education.*' => ['string', 'max:2000'],
            'content.skills' => ['sometimes', 'array', 'max:100'],
            'content.skills.*' => ['string', 'max:120'],
            'content.certifications' => ['sometimes', 'array', 'max:50'],
            'content.certifications.*' => ['string', 'max:500'],
            'content.languages' => ['sometimes', 'array', 'max:30'],
            'content.languages.*' => ['string', 'max:120'],
            'content.references' => ['sometimes', 'array', 'max:30'],
            'content.references.*' => ['string', 'max:500'],
        ]);
    }
}
