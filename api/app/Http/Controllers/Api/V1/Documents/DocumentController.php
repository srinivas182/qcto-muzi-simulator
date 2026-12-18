<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Documents;

use App\Audit\AuditLogger;
use App\Documents\GeneratedDocuments;
use App\Documents\TemplateKinds;
use App\Http\Controllers\Controller;
use App\Models\Enrolment;
use App\Models\GeneratedDocument;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * U7-1b: a provider makes a learner's document from the template in force (draft or final) and downloads it.
 * The apply-to-exit screens (U7-3 onwards) call the same endpoint at each step.
 */
final class DocumentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['enrolment_id' => ['required', 'uuid']]);
        $docs = GeneratedDocument::query()->with('version.template')->where('enrolment_id', $data['enrolment_id'])->latest()->get();

        return response()->json(['data' => $docs->map(fn (GeneratedDocument $d) => $this->present($d))->values()->all()]);
    }

    public function store(Request $request, GeneratedDocuments $documents): JsonResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(TemplateKinds::all())],
            'body' => ['nullable', 'string', 'max:80'],
            'enrolment_id' => ['nullable', 'uuid'],
            'final' => ['nullable', 'boolean'],
            'values' => ['nullable', 'array', 'max:200'],
            'values.*' => ['nullable', 'string', 'max:500'],
        ]);
        $enrolment = isset($data['enrolment_id']) ? Enrolment::query()->with(['learner', 'cohort.centre', 'cohort.version', 'programme'])->findOrFail($data['enrolment_id']) : null;
        /** @var array<string, string|null> $typed */
        $typed = $data['values'] ?? [];
        /** @var User $actor */
        $actor = $request->user();
        $doc = $documents->make((string) $data['kind'], $data['body'] ?? null, $enrolment, $typed, (bool) ($data['final'] ?? false), $actor);

        return response()->json(['data' => $this->present($doc->load('version.template'))], 201);
    }

    public function download(Request $request, GeneratedDocument $document, AuditLogger $audit): StreamedResponse
    {
        abort_if($document->file_path === null, 404);
        /** @var User $actor */
        $actor = $request->user();
        $audit->record('document.downloaded', $document, null, ['number' => $document->number], $actor);

        return Storage::disk('local')->download($document->file_path, $document->number.'.pdf', ['Cache-Control' => 'private, no-store']);
    }

    /** @return array<string, mixed> */
    private function present(GeneratedDocument $d): array
    {
        return ['id' => $d->id, 'number' => $d->number, 'status' => $d->status, 'missing' => $d->missing, 'kind' => $d->version->template->kind,
            'title' => $d->version->template->title, 'version' => $d->version->number, 'created_at' => $d->created_at?->toIso8601String()];
    }
}
