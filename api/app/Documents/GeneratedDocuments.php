<?php

declare(strict_types=1);

namespace App\Documents;

use App\Audit\AuditLogger;
use App\Models\DocumentTemplate;
use App\Models\DocumentTemplateField;
use App\Models\DocumentTemplateVersion;
use App\Models\Enrolment;
use App\Models\GeneratedDocument;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * U7-1b: makes a learner's document from the template in force. A draft may have gaps (it says DRAFT on every
 * page); a final document is refused while any required field is empty, and lists what is missing. Signature
 * fields stay open until signed (U7-3). A final document is never changed: a new one replaces it.
 */
final class GeneratedDocuments
{
    public function __construct(
        private readonly TemplateLibrary $library,
        private readonly TemplateFields $fields,
        private readonly DocumentFiller $filler,
        private readonly TenantContext $context,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array<string, string|null>  $typed  field id => value, for fields filled by hand
     * @param  array<string, string|null>  $extra  dictionary key => value from the caller (U7-3c: signatures and their dates)
     * @param  list<array{title: string, columns: list<string>, rows: list<list<string|int|null>>}>  $annex  U7-5a: tables after the form
     * @param  array{project_id: string, subject: string}|null  $subject  U7-5a: a project's own document
     */
    public function make(string $kind, ?string $body, ?Enrolment $enrolment, array $typed, bool $final, User $actor, array $extra = [], array $annex = [], ?array $subject = null): GeneratedDocument
    {
        /** @var Tenant $tenant */
        $tenant = $this->context->tenant();
        $body ??= self::bodyFor($enrolment, $extra);
        $template = $this->library->current($kind, $body) ?? throw ValidationException::withMessages(['kind' => 'There is no published template for this document yet.']);
        $version = $this->library->versionFor($template, $enrolment?->cohort->starts_on) ?? throw ValidationException::withMessages(['kind' => 'This template has no version in force yet.']);
        $this->fields->detect($version);
        $fields = $version->fields()->get();
        $values = $extra + FieldDictionary::values($tenant, $enrolment);
        foreach ($fields as $f) {
            if ($f->source === null && array_key_exists($f->id, $typed)) {
                $values['field:'.$f->id] = $typed[$f->id] !== null ? trim((string) $typed[$f->id]) : null;
            }
        }
        $missing = $this->missing($fields, $values);
        if ($final && $missing !== []) {
            throw ValidationException::withMessages(['missing' => $missing]);
        }

        return DB::transaction(function () use ($template, $version, $fields, $values, $missing, $final, $enrolment, $actor, $tenant, $annex, $subject): GeneratedDocument {
            $number = $this->number();
            $rows = $fields->contains('kind', 'grid') ? FieldDictionary::rows($enrolment) : []; // SF-3d: the class, for registers
            // OB-3: a starter is printed on the academy's letterhead (the centre's contacts when it is for a centre).
            $lh = $version->is_starter ? Letterhead::for($tenant, $enrolment?->cohort?->centre) : null;
            $pdf = $this->filler->fill($version, $fields, $values, $this->stampText($template, $version, $number), $final ? null : 'DRAFT', $annex, $rows, $lh);
            $path = "documents/{$tenant->id}/{$number}.pdf";
            Storage::disk('local')->put($path, $pdf);
            $stored = [];
            foreach ($fields as $f) {
                $key = $f->source ?? 'field:'.$f->id;
                $v = $values[$key] ?? null;
                $stored[$key] = in_array($key, FieldDictionary::SENSITIVE, true) && $v !== null ? '•••'.substr($v, -4) : $v;
            }
            $doc = GeneratedDocument::query()->create([
                'version_id' => $version->id, 'enrolment_id' => $enrolment?->id, 'project_id' => $subject['project_id'] ?? null, 'subject' => $subject['subject'] ?? null, 'number' => $number, 'status' => $final ? 'final' : 'draft',
                'file_path' => $path, 'values' => $stored, 'missing' => $missing, 'generated_by' => $actor->id,
            ]);
            if ($final && $subject !== null) { // U7-5a: a new final report for the same date replaces the last one
                GeneratedDocument::query()->where('project_id', $subject['project_id'])->where('subject', $subject['subject'])->where('status', 'final')->where('id', '!=', $doc->id)
                    ->update(['status' => 'replaced', 'replaced_by_id' => $doc->id]);
            }
            if ($final && $enrolment !== null) {
                GeneratedDocument::query()->where('enrolment_id', $enrolment->id)->where('status', 'final')->where('id', '!=', $doc->id)
                    ->whereIn('version_id', DocumentTemplateVersion::query()->where('template_id', $template->id)->select('id'))
                    ->update(['status' => 'replaced', 'replaced_by_id' => $doc->id]);
            }
            $this->audit->record('document.generated', $doc, null, ['kind' => $template->kind, 'version' => $version->number, 'final' => $final, 'number' => $number], $actor);

            return $doc;
        });
    }

    /**
     * U7-3c: what a document would still miss for this learner, without making it.
     *
     * @return list<string>|null null when there is no published template for the kind
     */
    public function missingFor(string $kind, ?string $body, Enrolment $enrolment): ?array
    {
        /** @var Tenant $tenant */
        $tenant = $this->context->tenant();
        $template = $this->library->current($kind, $body ?? self::bodyFor($enrolment));
        $version = $template !== null ? $this->library->versionFor($template, $enrolment->cohort->starts_on) : null;
        if ($version === null) {
            return null;
        }
        $this->fields->detect($version);

        return $this->missing($version->fields()->get(), FieldDictionary::values($tenant, $enrolment));
    }

    /** A filled preview with a made-up learner, marked SAMPLE (for HQ and providers checking a template). */
    public function preview(DocumentTemplateVersion $version): string
    {
        $this->fields->detect($version);
        $tenant = $this->context->tenant() ?? new Tenant(['name' => 'Sample Training Provider', 'accreditation_number' => 'SDP/0000/2027', 'address' => ['line1' => '1 Sample Avenue', 'city' => 'Johannesburg']]);
        $fields = $version->fields()->get();
        $values = FieldDictionary::sample($tenant);
        foreach ($fields as $f) {
            if ($f->source === null && ! in_array($f->kind, ['signature', 'grid'], true)) {
                $values['field:'.$f->id] = 'Sample';
            }
        }

        $lh = $version->is_starter ? Letterhead::for($tenant) : null;

        return $this->filler->fill($version, $fields, $values, $this->stampText($version->template, $version, 'SAMPLE'), 'SAMPLE', [], FieldDictionary::sampleRows(), $lh);
    }

    /**
     * Required fields still empty. Signatures (and the dates beside them) are filled when signed, so not counted.
     *
     * @param  Collection<int, DocumentTemplateField>  $fields
     * @param  array<string, string|null>  $values
     * @return list<string>
     */
    public function missing(Collection $fields, array $values): array
    {
        return $fields->filter(function (DocumentTemplateField $f) use ($values): bool {
            if (! $f->required || $f->kind === 'signature' || ($f->source !== null && str_ends_with($f->source, '_signed'))) {
                return false;
            }
            $v = $values[$f->source ?? 'field:'.$f->id] ?? null;

            return $v === null || trim($v) === '';
        })->map(fn (DocumentTemplateField $f) => $f->label)->unique()->values()->all();
    }

    /**
     * SF-1: whose form a document uses: the learner's programme's certifying body (Services SETA, MICT SETA, QCTO…),
     * or, for a project's own document, the project's funding SETA.
     *
     * @param  array<string, string|null>  $extra
     */
    public static function bodyFor(?Enrolment $enrolment, array $extra = []): ?string
    {
        $body = $enrolment?->programme->quality_body ?? ($extra['project.funding_seta'] ?? null);

        return $body !== null && trim($body) !== '' ? trim($body) : null;
    }

    private function stampText(DocumentTemplate $template, DocumentTemplateVersion $version, string $number): string
    {
        return sprintf('%s · version %d%s · Document %s · Made %s', $template->title, $version->number, $version->is_starter ? ' (starter)' : '', $number, now()->format('Y-m-d H:i'));
    }

    private function number(): string
    {
        do {
            $n = 'D'.now()->format('y').strtoupper(Str::random(7));
        } while (GeneratedDocument::query()->where('number', $n)->exists());

        return $n;
    }
}
