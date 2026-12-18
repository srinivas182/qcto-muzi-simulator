<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Documents;

use App\Audit\AuditLogger;
use App\Documents\TemplateKinds;
use App\Documents\TemplateLibrary;
use App\Http\Controllers\Controller;
use App\Models\DocumentTemplate;
use App\Models\DocumentTemplateVersion;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * U7-1a: the template library, for HQ (/platform/templates: official SETA and QCTO forms) and for a provider
 * (/templates: official forms plus its own). The same actions; TemplateLibrary decides what each side may do.
 */
final class TemplateController extends Controller
{
    public function __construct(private readonly TemplateLibrary $library, private readonly TenantContext $context) {}

    public function index(): JsonResponse
    {
        $this->library->ensureStarters();
        $platform = $this->context->isPlatform();
        $templates = $this->library->visible()->orderBy('kind')->orderBy('title')->get();

        return response()->json(['data' => [
            'templates' => $templates->map(fn (DocumentTemplate $t) => $this->library->present($t))->values()->all(),
            'suggestions' => $platform ? $this->library->suggestions()->map(fn (DocumentTemplate $t) => $this->library->present($t))->values()->all() : [],
            'kinds' => ['official' => TemplateKinds::OFFICIAL, 'provider' => $platform ? [] : TemplateKinds::PROVIDER],
        ]]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in($this->context->isPlatform() ? TemplateKinds::OFFICIAL : TemplateKinds::all())],
            'title' => ['required', 'string', 'max:160'],
            'body' => ['nullable', 'string', 'max:80'],
            'route' => ['nullable', Rule::in(TemplateKinds::ROUTES)],
            'note' => ['nullable', 'string', 'max:500'],
            'starts_on' => ['nullable', 'date_format:Y-m-d'],
            'file' => ['required', 'file', 'max:10240'],
        ]);
        $template = $this->library->create($data, $request->file('file'), $this->actor($request));

        return response()->json(['data' => $this->library->present($template)], 201);
    }

    public function version(Request $request, DocumentTemplate $template): JsonResponse
    {
        $data = $request->validate([
            'note' => ['nullable', 'string', 'max:500'],
            'starts_on' => ['nullable', 'date_format:Y-m-d'],
            'required_change' => ['nullable', 'boolean'],
            'file' => ['required', 'file', 'max:10240'],
        ]);
        $this->library->addVersion($template, $request->file('file'), $this->actor($request), [
            'note' => $data['note'] ?? null, 'starts_on' => $data['starts_on'] ?? null, 'required_change' => (bool) ($data['required_change'] ?? false),
        ]);

        return response()->json(['data' => $this->library->present($template->refresh())], 201);
    }

    public function publish(Request $request, DocumentTemplate $template, DocumentTemplateVersion $version): JsonResponse
    {
        abort_unless($version->template_id === $template->id, 404);
        $data = $request->validate([
            'note' => ['nullable', 'string', 'max:500'],
            'starts_on' => ['nullable', 'date_format:Y-m-d'],
            'required_change' => ['nullable', 'boolean'],
        ]);
        $this->library->publish($version, $this->actor($request), array_filter($data, fn ($v) => $v !== null));

        return response()->json(['data' => $this->library->present($template->refresh())]);
    }

    public function retire(Request $request, DocumentTemplate $template): JsonResponse
    {
        return response()->json(['data' => $this->library->present($this->library->retire($template, $this->actor($request))->refresh())]);
    }

    public function copy(Request $request, DocumentTemplate $template): JsonResponse
    {
        return response()->json(['data' => $this->library->present($this->library->copy($template, $this->actor($request)))], 201);
    }

    public function suggest(Request $request, DocumentTemplate $template): JsonResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);

        return response()->json(['data' => $this->library->present($this->library->suggest($template, $data['note'] ?? null, $this->actor($request))->refresh())]);
    }

    public function accept(Request $request, DocumentTemplate $template): JsonResponse
    {
        return response()->json(['data' => $this->library->present($this->library->accept($template, $this->actor($request)))]);
    }

    public function decline(Request $request, DocumentTemplate $template): JsonResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);

        return response()->json(['data' => $this->library->present($this->library->decline($template, $data['note'] ?? null, $this->actor($request))->refresh())]);
    }

    /** The template file itself (never a public URL); each download is recorded. */
    public function download(Request $request, DocumentTemplate $template, DocumentTemplateVersion $version, AuditLogger $audit): StreamedResponse
    {
        abort_unless($version->template_id === $template->id, 404);
        $audit->record('template.downloaded', $template, null, ['version' => $version->number], $this->actor($request));

        return Storage::disk('local')->download($version->file_path, $version->file_name, ['Cache-Control' => 'private, no-store']);
    }

    private function actor(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
