<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Documents;

use App\Audit\AuditLogger;
use App\Documents\FieldDictionary;
use App\Documents\GeneratedDocuments;
use App\Documents\TemplateFields;
use App\Documents\TemplateKinds;
use App\Documents\TemplateLibrary;
use App\Http\Controllers\Controller;
use App\Models\DocumentTemplate;
use App\Models\DocumentTemplateVersion;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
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

    /** U7-1b: the fields of a version, what fills each one, and the list to choose from. */
    public function fields(DocumentTemplate $template, DocumentTemplateVersion $version, TemplateFields $fields): JsonResponse
    {
        abort_unless($version->template_id === $template->id, 404);
        $fields->detect($version);
        $dictionary = [];
        foreach (array_keys(FieldDictionary::KEYS) as $key) {
            $dictionary[] = ['key' => $key, 'label' => FieldDictionary::label($key)];
        }
        foreach (FieldDictionary::SIGNERS as $who) {
            $dictionary[] = ['key' => "sign.{$who}", 'label' => FieldDictionary::label("sign.{$who}")];
            $dictionary[] = ['key' => "date.{$who}_signed", 'label' => FieldDictionary::label("date.{$who}_signed")];
        }

        return response()->json(['data' => [
            'fields' => $version->fields()->get()->map(fn ($f) => TemplateFields::present($f))->values()->all(),
            'confirmed' => $version->fields_confirmed_at !== null, 'published' => $version->published_at !== null,
            'editable' => $version->published_at === null && $this->library->present($template)['mine'], 'dictionary' => $dictionary,
            'row_dictionary' => array_map(fn (string $k, string $l) => ['key' => $k, 'label' => $l], array_keys(FieldDictionary::ROW_KEYS), FieldDictionary::ROW_KEYS), // SF-3d: register columns
            'pages' => TemplateFields::pages($version), // SF-2: a flat PDF's pages, to place fields on
        ]]);
    }

    /** U7-1b: confirm what fills each field (one click accepts every suggestion). */
    public function confirmFields(Request $request, DocumentTemplate $template, DocumentTemplateVersion $version, TemplateFields $fields, AuditLogger $audit): JsonResponse
    {
        abort_unless($version->template_id === $template->id, 404);
        $this->library->assertOwns($template);
        $data = $request->validate([
            'fields' => ['present', 'array', 'max:400'],
            'fields.*.id' => ['required', 'uuid'],
            'fields.*.source' => ['nullable', 'string', 'max:60'],
            'fields.*.required' => ['nullable', 'boolean'],
            'fields.*.remove' => ['nullable', 'boolean'], 'fields.*.match' => ['nullable', 'string', 'max:80'], // SF-3d: the option a tick box stands for
            'fields.*.cols' => ['nullable', 'array', 'max:20'], 'fields.*.cols.*' => ['nullable', 'string', 'max:40'], // SF-3d: a register's column sources
            'fields.*.anchor' => ['nullable', 'array'], 'fields.*.anchor.x' => ['numeric'], 'fields.*.anchor.y' => ['numeric'], 'fields.*.anchor.w' => ['numeric'], 'fields.*.anchor.h' => ['numeric'],
            'add' => ['sometimes', 'array', 'max:200'], 'add.*.label' => ['nullable', 'string', 'max:160'], 'add.*.source' => ['nullable', 'string', 'max:60'], 'add.*.required' => ['nullable', 'boolean'],
            'add.*.anchor' => ['required', 'array'], 'add.*.anchor.page' => ['required', 'integer', 'min:1', 'max:50'], 'add.*.anchor.x' => ['required', 'numeric'], 'add.*.anchor.y' => ['required', 'numeric'],
            'add.*.anchor.w' => ['nullable', 'numeric'], 'add.*.anchor.h' => ['nullable', 'numeric'],
            'add.*.kind' => ['nullable', 'in:text,tick'], 'add.*.match' => ['nullable', 'string', 'max:80'], // SF-3d: a tick box placed on a flat PDF
        ]);
        abort_if(($data['add'] ?? []) !== [] && $version->file_type !== 'pdf', 422, 'Fields are placed by hand only on PDF forms.');
        /** @var list<array{id: string, source?: string|null, required?: bool, remove?: bool, anchor?: array<string, mixed>, match?: string|null, cols?: list<string|null>}> $changes */
        $changes = $data['fields'];
        /** @var list<array{label?: string, source?: string|null, required?: bool, anchor: array<string, mixed>, kind?: string, match?: string|null}> $added */
        $added = $data['add'] ?? [];
        $fields->confirm($version, $changes, $added);
        $audit->record('template.fields_confirmed', $template, null, ['version' => $version->number], $this->actor($request));

        return $this->fields($template, $version->refresh(), $fields);
    }

    /** SF-2: one page of a PDF version as a picture (72 dpi: a pixel is a point), to place fields on. */
    public function page(DocumentTemplate $template, DocumentTemplateVersion $version, int $page): Response
    {
        abort_unless($version->template_id === $template->id && $version->file_type === 'pdf', 404);
        $png = Cache::remember("template-page:{$version->id}:{$page}", now()->addDay(), function () use ($version, $page): ?string {
            $dir = storage_path('app/tmp/page-'.Str::uuid()->toString());
            File::ensureDirectoryExists($dir);
            try {
                $run = Process::timeout(30)->run(['pdftoppm', '-png', '-r', '72', '-f', (string) $page, '-l', (string) $page, '-singlefile', Storage::disk('local')->path($version->file_path), $dir.'/p']);

                return $run->successful() && is_file($dir.'/p.png') ? base64_encode((string) file_get_contents($dir.'/p.png')) : null;
            } finally {
                File::deleteDirectory($dir);
            }
        });
        abort_if($png === null, 404);

        return response((string) base64_decode($png), 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'private, max-age=86400']);
    }

    /** U7-1b: the version filled with a made-up learner, marked SAMPLE. */
    public function preview(DocumentTemplate $template, DocumentTemplateVersion $version, GeneratedDocuments $documents): Response
    {
        abort_unless($version->template_id === $template->id, 404);
        $pdf = $documents->preview($version);

        return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="sample-'.$template->kind.'-v'.$version->number.'.pdf"', 'Cache-Control' => 'private, no-store']);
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
