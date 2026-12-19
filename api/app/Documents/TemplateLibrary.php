<?php

declare(strict_types=1);

namespace App\Documents;

use App\Audit\AuditLogger;
use App\Models\DocumentTemplate;
use App\Models\DocumentTemplateVersion;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * U7-1a: the template library. HQ owns the official SETA and QCTO forms (every provider gets them); a provider
 * owns its own documents and its copies of official forms. Every upload is a new version; published versions
 * never change. Which version a document uses is decided by versionFor().
 */
final class TemplateLibrary
{
    public function __construct(private readonly TenantContext $context, private readonly AuditLogger $audit, private readonly TemplateFields $fields) {}

    /**
     * HQ sees official templates; a provider sees published official templates and its own.
     *
     * @return Builder<DocumentTemplate>
     */
    public function visible(): Builder
    {
        $query = DocumentTemplate::query()->with('versions');
        if ($this->context->isPlatform()) {
            return $query->whereNull('tenant_id');
        }

        return $query->where(fn (Builder $q) => $q->where('tenant_id', $this->context->tenantId())
            ->orWhere(fn (Builder $o) => $o->whereNull('tenant_id')->where('status', 'published')));
    }

    /**
     * Provider forms suggested to HQ and not yet answered (HQ only).
     *
     * @return Collection<int, DocumentTemplate>
     */
    public function suggestions(): Collection
    {
        return DocumentTemplate::query()->with(['versions', 'tenant'])->whereNotNull('tenant_id')
            ->where('suggestion_status', 'pending')->orderBy('suggested_at')->get();
    }

    /** @param array{kind: string, title: string, body?: string|null, route?: string|null, note?: string|null, starts_on?: string|null} $meta */
    public function create(array $meta, UploadedFile $file, User $actor): DocumentTemplate
    {
        $official = $this->context->isPlatform();
        if ($official && ! in_array($meta['kind'], TemplateKinds::OFFICIAL, true)) {
            throw ValidationException::withMessages(['kind' => 'HQ templates are official SETA or QCTO forms.']);
        }

        return DB::transaction(function () use ($meta, $file, $actor, $official): DocumentTemplate {
            $template = DocumentTemplate::query()->create([
                'tenant_id' => $official ? null : $this->context->tenantId(),
                'kind' => $meta['kind'], 'title' => trim($meta['title']), 'body' => $meta['body'] ?? null,
                'route' => $meta['route'] ?? null, 'status' => 'draft',
            ]);
            $this->addVersion($template, $file, $actor, ['note' => $meta['note'] ?? null, 'starts_on' => $meta['starts_on'] ?? null]);
            $this->audit->record('template.created', $template, null, ['kind' => $template->kind, 'official' => $official], $actor);

            return $template->refresh();
        });
    }

    /** @param array{note?: string|null, starts_on?: string|null, required_change?: bool} $meta */
    public function addVersion(DocumentTemplate $template, UploadedFile $file, User $actor, array $meta = []): DocumentTemplateVersion
    {
        $this->assertOwns($template);
        $type = TemplateFiles::check($file);
        $raw = (string) file_get_contents((string) $file->getRealPath());
        $name = Str::limit(preg_replace('/[^\w .()-]+/u', '_', $file->getClientOriginalName()) ?: "template.{$type}", 190, '');
        if ($type === 'xlsx' || $type === 'xls') { // SF-2: an Excel form is kept as a PDF; its fields are placed on the page
            $raw = SpreadsheetPdf::convert($raw, $type);
            $type = 'pdf';
            $name = Str::limit(pathinfo($name, PATHINFO_FILENAME), 185, '').'.pdf';
        }

        return $this->storeVersion($template, $raw, $type, $name, $actor, $meta);
    }

    /** @param array{note?: string|null, starts_on?: string|null, required_change?: bool, is_starter?: bool, detect?: bool} $meta */
    private function storeVersion(DocumentTemplate $template, string $raw, string $type, string $name, ?User $actor, array $meta): DocumentTemplateVersion
    {
        $number = (int) DocumentTemplateVersion::query()->where('template_id', $template->id)->max('number') + 1;
        $path = sprintf('templates/%s/%s/v%d.%s', $template->tenant_id ?? 'official', $template->id, $number, $type);
        Storage::disk('local')->put($path, $raw);

        $version = DocumentTemplateVersion::query()->create([
            'tenant_id' => $template->tenant_id, 'template_id' => $template->id, 'number' => $number,
            'file_path' => $path, 'file_name' => $name, 'file_type' => $type, 'sha256' => hash('sha256', $raw), 'size' => strlen($raw),
            'note' => $meta['note'] ?? null, 'starts_on' => $meta['starts_on'] ?? null,
            'required_change' => (bool) ($meta['required_change'] ?? false), 'is_starter' => (bool) ($meta['is_starter'] ?? false),
            'uploaded_by' => $actor?->id,
        ]);
        if ($meta['detect'] ?? true) {
            try {
                $this->fields->detect($version); // U7-1b: suggest what fills each field straight away
            } catch (\RuntimeException) {
                throw ValidationException::withMessages(['file' => 'This Word file could not be read. Open it in Word, save it as .docx and upload it again.']);
            }
        }

        return $version;
    }

    /** @param array{note?: string|null, starts_on?: string|null, required_change?: bool} $meta */
    public function publish(DocumentTemplateVersion $version, User $actor, array $meta = []): DocumentTemplateVersion
    {
        $template = $version->template;
        $this->assertOwns($template);
        if ($version->published_at !== null) {
            throw ValidationException::withMessages(['version' => 'This version is already published.']);
        }
        $this->fields->detect($version);
        if ($version->fields_confirmed_at === null && $version->fields()->exists()) {
            throw ValidationException::withMessages(['version' => 'Check the fields first: confirm what fills each one, then publish.']);
        }
        $version->fill([
            'note' => $meta['note'] ?? $version->note,
            'starts_on' => $meta['starts_on'] ?? $version->starts_on?->toDateString() ?? now()->toDateString(),
            'required_change' => (bool) ($meta['required_change'] ?? $version->required_change),
            'published_at' => now(), 'published_by' => $actor->id,
        ])->save();
        $template->update(['status' => 'published']);
        $this->audit->record('template.published', $template, null, ['version' => $version->number, 'required_change' => $version->required_change], $actor);

        return $version;
    }

    public function retire(DocumentTemplate $template, User $actor): DocumentTemplate
    {
        $this->assertOwns($template);
        $template->update(['status' => 'retired']);
        $this->audit->record('template.retired', $template, null, [], $actor);

        return $template;
    }

    /** A provider copies an official form to adapt it (required fields stay locked, U7-1b). */
    public function copy(DocumentTemplate $official, User $actor): DocumentTemplate
    {
        if (! $official->isOfficial() || $this->context->isPlatform()) {
            throw new AuthorizationException('Only providers copy official forms.');
        }
        $source = $this->versionFor($official) ?? throw ValidationException::withMessages(['template' => 'This form has no published version yet.']);

        return DB::transaction(function () use ($official, $source, $actor): DocumentTemplate {
            $copy = DocumentTemplate::query()->create([
                'tenant_id' => $this->context->tenantId(), 'kind' => $official->kind, 'title' => $official->title.' (our copy)',
                'body' => $official->body, 'route' => $official->route, 'status' => 'draft', 'based_on_id' => $official->id,
            ]);
            $raw = (string) Storage::disk('local')->get($source->file_path);
            $version = $this->storeVersion($copy, $raw, $source->file_type, $source->file_name, $actor, ['note' => "Copied from official version {$source->number}", 'detect' => false]);
            $this->fields->copyFields($source, $version); // HQ's required fields stay required (locked)
            $this->audit->record('template.copied', $copy, null, ['from' => $official->id, 'version' => $source->number], $actor);

            return $copy->refresh();
        });
    }

    /** A provider suggests its form (for example a newer SETA version it received first) to HQ. */
    public function suggest(DocumentTemplate $template, ?string $note, User $actor): DocumentTemplate
    {
        $this->assertOwns($template);
        if ($template->isOfficial() || ! in_array($template->kind, TemplateKinds::OFFICIAL, true)) {
            throw ValidationException::withMessages(['template' => 'Only a SETA or QCTO form can be suggested to HQ.']);
        }
        $template->update(['suggestion_status' => 'pending', 'suggestion_note' => $note, 'suggested_at' => now()]);
        $this->audit->record('template.suggested', $template, null, ['kind' => $template->kind], $actor);

        return $template;
    }

    /**
     * HQ accepts a provider's suggestion: its latest file becomes a new draft version of the official template of
     * the same kind and body (or a new official template). HQ then checks the fields and publishes it.
     */
    public function accept(DocumentTemplate $suggested, User $actor): DocumentTemplate
    {
        if (! $this->context->isPlatform() || $suggested->suggestion_status !== 'pending') {
            throw ValidationException::withMessages(['template' => 'This suggestion is not waiting for HQ.']);
        }
        $source = $suggested->versions()->first() ?? throw ValidationException::withMessages(['template' => 'The suggestion has no file.']);

        return DB::transaction(function () use ($suggested, $source, $actor): DocumentTemplate {
            $official = DocumentTemplate::query()->whereNull('tenant_id')->where('kind', $suggested->kind)
                ->where('body', $suggested->body)->where('status', '!=', 'retired')->first()
                ?? DocumentTemplate::query()->create(['tenant_id' => null, 'kind' => $suggested->kind, 'title' => $suggested->title,
                    'body' => $suggested->body, 'route' => $suggested->route, 'status' => 'draft']);
            $raw = (string) Storage::disk('local')->get($source->file_path);
            $this->storeVersion($official, $raw, $source->file_type, $source->file_name, $actor, ['note' => 'Suggested by '.($suggested->tenant->name ?? 'a provider').($suggested->suggestion_note ? ': '.$suggested->suggestion_note : '')]);
            $suggested->update(['suggestion_status' => 'accepted']);
            $this->audit->record('template.suggestion_accepted', $official, null, ['from' => $suggested->id, 'tenant' => $suggested->tenant_id], $actor);

            return $official->refresh();
        });
    }

    public function decline(DocumentTemplate $suggested, ?string $note, User $actor): DocumentTemplate
    {
        if (! $this->context->isPlatform() || $suggested->suggestion_status !== 'pending') {
            throw ValidationException::withMessages(['template' => 'This suggestion is not waiting for HQ.']);
        }
        $suggested->update(['suggestion_status' => 'declined', 'suggestion_note' => $note ?? $suggested->suggestion_note]);
        $this->audit->record('template.suggestion_declined', $suggested, null, ['note' => $note], $actor);

        return $suggested;
    }

    /**
     * The version a document uses. New documents: the latest published version in force today. A class that
     * started earlier keeps the version in force on its start date, unless a later version is a required change.
     */
    public function versionFor(DocumentTemplate $template, ?Carbon $startedOn = null): ?DocumentTemplateVersion
    {
        $today = now()->startOfDay();
        $published = $template->versions()->whereNotNull('published_at')->get()
            ->filter(fn (DocumentTemplateVersion $v) => $v->starts_on === null || $v->starts_on->lte($today))
            ->sortByDesc('number')->values();
        $latest = $published->first();
        if ($latest === null || $startedOn === null) {
            return $latest;
        }
        $atStart = $published->first(fn (DocumentTemplateVersion $v) => $v->starts_on === null || $v->starts_on->lte($startedOn)) ?? $published->last();
        $required = $published->first(fn (DocumentTemplateVersion $v) => $v->required_change && $atStart !== null && $v->number > $atStart->number);

        return $required ?? $atStart;
    }

    /** The template a provider uses for a kind: its own published one first, otherwise the official form. */
    public function current(string $kind, ?string $body = null): ?DocumentTemplate
    {
        /** @param Builder<DocumentTemplate> $q */
        $pick = function (Builder $q) use ($kind, $body): ?DocumentTemplate {
            $q->where('kind', $kind)->where('status', 'published');
            if ($body !== null) {
                // SF-1: the form of the programme's SETA first ("Services SETA" = "services seta"), else a general one.
                $q->where(fn (Builder $w) => $w->whereRaw('lower(trim(body)) = ?', [mb_strtolower(trim($body))])->orWhereNull('body'));
                $q->orderByRaw('body IS NULL');
            } else {
                $q->orderByRaw('body IS NOT NULL'); // no SETA known: the general form first
            }

            $found = $q->orderByDesc('updated_at')->first();

            return $found instanceof DocumentTemplate ? $found : null;
        };
        $tenant = $this->context->tenantId();

        return ($tenant !== null ? $pick(DocumentTemplate::query()->where('tenant_id', $tenant)) : null)
            ?? $pick(DocumentTemplate::query()->whereNull('tenant_id'));
    }

    /** Creates the starter set once (HQ context); official uploads later replace each starter as a new version. */
    public function ensureStarters(): int
    {
        $made = 0;
        $this->context->runAs(null, function () use (&$made): void {
            $have = DocumentTemplate::query()->whereNull('tenant_id')->pluck('kind')->all();
            foreach (StarterTemplates::definitions() as $kind => $d) {
                if (in_array($kind, $have, true)) {
                    continue;
                }
                $tmp = tempnam(sys_get_temp_dir(), 'starter');
                DocxWriter::write((string) $tmp, StarterTemplates::blocks($kind));
                $raw = (string) file_get_contents((string) $tmp);
                @unlink((string) $tmp);
                $template = DocumentTemplate::query()->create(['tenant_id' => null, 'kind' => $kind, 'title' => $d['title'], 'route' => $d['route'], 'status' => 'published']);
                $rev = StarterTemplates::REVISIONS[$kind] ?? null;
                $version = $this->storeVersion($template, $raw, 'docx', Str::slug($d['title']).'-starter.docx', null, ['note' => $rev !== null ? "Starter r{$rev}" : 'Starter', 'is_starter' => true]);
                $version->update(['published_at' => now(), 'starts_on' => now()->toDateString(), 'fields_confirmed_at' => now()]);
                $made++;
            }
            // U7-5a: a revised starter replaces an older starter still in use (never an uploaded official form).
            foreach (StarterTemplates::REVISIONS as $kind => $rev) {
                $template = DocumentTemplate::query()->whereNull('tenant_id')->where('kind', $kind)->first();
                $latest = $template?->versions()->orderByDesc('number')->first();
                if ($template === null || $latest === null || ! $latest->is_starter || $latest->note === "Starter r{$rev}") {
                    continue;
                }
                $tmp = tempnam(sys_get_temp_dir(), 'starter');
                DocxWriter::write((string) $tmp, StarterTemplates::blocks($kind));
                $raw = (string) file_get_contents((string) $tmp);
                @unlink((string) $tmp);
                $version = $this->storeVersion($template, $raw, 'docx', Str::slug($template->title)."-starter-r{$rev}.docx", null, ['note' => "Starter r{$rev}", 'is_starter' => true]);
                $version->update(['published_at' => now(), 'starts_on' => now()->toDateString(), 'fields_confirmed_at' => now()]);
            }
            // Starters made before fields existed (U7-1a): their {{placeholders}} are the fields, already right.
            foreach (DocumentTemplateVersion::query()->whereNull('tenant_id')->where('is_starter', true)->whereNull('fields_detected_at')->get() as $old) {
                $this->fields->detect($old);
                $old->update(['fields_confirmed_at' => now()]);
            }
        }, platform: true);

        return $made;
    }

    public function assertOwns(DocumentTemplate $template): void
    {
        $mine = $this->context->isPlatform() ? $template->isOfficial() : $template->tenant_id === $this->context->tenantId();
        if (! $mine) {
            throw new AuthorizationException($template->isOfficial() ? 'Official forms are changed by HQ. Make a copy to adapt it.' : 'This template belongs to another provider.');
        }
    }

    /** @return array<string, mixed> */
    public function present(DocumentTemplate $t): array
    {
        $versions = $t->versions;
        $live = $this->versionFor($t);
        $v = fn (DocumentTemplateVersion $x) => ['id' => $x->id, 'number' => $x->number, 'file_name' => $x->file_name, 'file_type' => $x->file_type,
            'size' => $x->size, 'note' => $x->note, 'starts_on' => $x->starts_on?->toDateString(), 'required_change' => $x->required_change,
            'is_starter' => $x->is_starter, 'published_at' => $x->published_at?->toIso8601String(), 'created_at' => $x->created_at?->toIso8601String(),
            'fields_confirmed' => $x->fields_confirmed_at !== null];

        return [
            'id' => $t->id, 'kind' => $t->kind, 'title' => $t->title, 'body' => $t->body, 'route' => $t->route, 'status' => $t->status,
            'official' => $t->isOfficial(), 'mine' => $this->context->isPlatform() ? $t->isOfficial() : $t->tenant_id === $this->context->tenantId(),
            'based_on_id' => $t->based_on_id, 'starter' => $live !== null && $live->is_starter,
            'suggestion' => $t->suggestion_status === null ? null : ['status' => $t->suggestion_status, 'note' => $t->suggestion_note,
                'at' => $t->suggested_at?->toIso8601String(), 'provider' => $this->context->isPlatform() ? $t->tenant?->name : null],
            'live' => $live ? $v($live) : null,
            'draft' => ($d = $versions->first(fn (DocumentTemplateVersion $x) => $x->published_at === null)) ? $v($d) : null,
            'versions' => $versions->map($v)->values()->all(),
        ];
    }
}
