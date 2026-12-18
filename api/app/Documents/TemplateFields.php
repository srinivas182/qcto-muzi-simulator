<?php

declare(strict_types=1);

namespace App\Documents;

use App\Models\DocumentTemplateField;
use App\Models\DocumentTemplateVersion;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * U7-1b: finds the fields of a template version and suggests what fills each one. Word: {{placeholders}},
 * "Label: ______" blanks, "Label:" at the end of a line, and a label cell next to an empty cell. PDF: its form
 * fields. HQ or the provider confirms the suggestions; HQ's required fields are locked in a provider's copy.
 */
final class TemplateFields
{
    private const TOKEN = '/\{\{\s*([a-z_]+(?:\.[a-z_]+)+)\s*\}\}/';

    /** Finds the fields (once per version; again only when asked) and stores them unconfirmed. */
    public function detect(DocumentTemplateVersion $version, bool $again = false): void
    {
        if ($version->fields_detected_at !== null && ! $again) {
            return;
        }
        $path = Storage::disk('local')->path($version->file_path);
        $found = $version->file_type === 'pdf' ? $this->fromPdf($path) : $this->fromDocx($path);
        DB::transaction(function () use ($version, $found): void {
            DocumentTemplateField::query()->where('version_id', $version->id)->delete();
            foreach ($found as $i => $f) {
                DocumentTemplateField::query()->create([
                    'tenant_id' => $version->tenant_id, 'version_id' => $version->id, 'position' => $i, 'label' => mb_substr($f['label'], 0, 160),
                    'kind' => $f['kind'], 'source' => $f['source'], 'suggested' => $f['source'],
                    'required' => $f['source'] !== null || $f['kind'] === 'signature', 'locked' => false, 'anchor' => $f['anchor'],
                ]);
            }
            $version->update(['fields_detected_at' => now(), 'fields_confirmed_at' => null]);
        });
    }

    /**
     * HQ or the provider confirms what fills each field. In a provider's copy, fields HQ made required stay required.
     *
     * @param  list<array{id: string, source?: string|null, required?: bool}>  $changes
     */
    public function confirm(DocumentTemplateVersion $version, array $changes): void
    {
        if ($version->published_at !== null) {
            throw ValidationException::withMessages(['fields' => 'A published version cannot change. Upload a new version.']);
        }
        $this->detect($version);
        $fields = $version->fields()->get()->keyBy('id');
        DB::transaction(function () use ($changes, $fields, $version): void {
            foreach ($changes as $c) {
                $field = $fields->get($c['id']) ?? throw ValidationException::withMessages(['fields' => 'Unknown field.']);
                $source = array_key_exists('source', $c) ? $c['source'] : $field->source;
                if ($source !== null && ! FieldDictionary::exists($source)) {
                    throw ValidationException::withMessages(['fields' => "Unknown source {$source}."]);
                }
                $required = (bool) ($c['required'] ?? $field->required);
                if ($field->locked && ! $required) {
                    throw ValidationException::withMessages(['fields' => "\"{$field->label}\" is required by HQ and stays required."]);
                }
                $kind = $source === null ? $field->kind : (str_starts_with($source, 'sign.') ? 'signature' : (str_starts_with($source, 'date.') && str_ends_with($source, '_signed') ? 'date' : (FieldDictionary::KEYS[$source][1] ?? 'text')));
                $field->update(['source' => $source, 'required' => $required, 'kind' => $kind]);
            }
            $version->update(['fields_confirmed_at' => now()]);
        });
    }

    /** A provider's copy starts with the official version's confirmed fields; HQ's required ones are locked. */
    public function copyFields(DocumentTemplateVersion $from, DocumentTemplateVersion $to): void
    {
        $this->detect($from);
        foreach ($from->fields()->get() as $f) {
            DocumentTemplateField::query()->create([
                'tenant_id' => $to->tenant_id, 'version_id' => $to->id, 'position' => $f->position, 'label' => $f->label, 'kind' => $f->kind,
                'source' => $f->source, 'suggested' => $f->suggested, 'required' => $f->required, 'locked' => $f->required, 'anchor' => $f->anchor,
            ]);
        }
        $to->update(['fields_detected_at' => now(), 'fields_confirmed_at' => $from->fields_confirmed_at]);
    }

    /** @return array<string, mixed> */
    public static function present(DocumentTemplateField $f): array
    {
        return ['id' => $f->id, 'position' => $f->position, 'label' => $f->label, 'kind' => $f->kind, 'source' => $f->source,
            'source_label' => $f->source !== null ? FieldDictionary::label($f->source) : null, 'suggested' => $f->suggested, 'required' => $f->required, 'locked' => $f->locked];
    }

    /** @return list<array{label: string, kind: string, source: string|null, anchor: array<string, mixed>}> */
    private function fromDocx(string $path): array
    {
        $doc = new DocxBody($path);
        $out = [];
        $tokens = [];
        $cells = [];
        $section = '';
        $lastSign = null;
        $add = function (string $label, array $anchor, string $context) use (&$out, &$lastSign, &$section): void {
            $s = FieldDictionary::suggest($label, $context !== '' ? $context : $section);
            if ($s['kind'] === 'signature') {
                $lastSign = $s['source'];
            } elseif ($s['source'] === null && $s['kind'] === 'date' && $lastSign !== null) {
                $s = ['source' => FieldDictionary::signedDate($lastSign), 'kind' => 'date'];
            }
            $out[] = ['label' => $label !== '' ? $label : 'Blank', 'kind' => $s['kind'], 'source' => $s['source'], 'anchor' => $anchor];
        };
        foreach ($doc->paragraphs() as $i => $_) {
            $text = $doc->text($i);
            if ($doc->isHeading($i)) {
                $section = trim($text);
                $lastSign = null;

                continue;
            }
            if (preg_match_all(self::TOKEN, $text, $m, PREG_SET_ORDER)) {
                foreach ($m as $hit) {
                    if (isset($tokens[$hit[0]])) {
                        continue;
                    }
                    $tokens[$hit[0]] = true;
                    $key = $hit[1];
                    $kind = str_starts_with($key, 'sign.') ? 'signature' : (str_starts_with($key, 'date.') && str_ends_with($key, '_signed') ? 'date' : (FieldDictionary::KEYS[$key][1] ?? 'text'));
                    $out[] = ['label' => FieldDictionary::exists($key) ? FieldDictionary::label($key) : $key, 'kind' => $kind,
                        'source' => FieldDictionary::exists($key) ? $key : null, 'anchor' => ['type' => 'placeholder', 'token' => $hit[0]]];
                }

                continue;
            }
            if (preg_match_all('/([^_:\t]{0,60}?)\s*[:：]?\s*_{3,}/u', $text, $m, PREG_SET_ORDER)) {
                foreach ($m as $n => $hit) {
                    $add(trim($hit[1]), ['type' => 'blank', 'p' => $i, 'n' => $n], '');
                }

                continue;
            }
            $trim = trim($text);
            if ($trim === '' || mb_strlen($trim) > 80) {
                continue;
            }
            $next = $doc->emptyNextCell($i);
            if ($next !== null && ! isset($cells[$next])) {
                $cells[$next] = true;
                $add(rtrim($trim, ' :：'), ['type' => 'cell', 'p' => $next], '');
            } elseif (preg_match('/[:：]$/u', $trim) && $doc->cellOf($i) === null) {
                $add(rtrim($trim, ' :：'), ['type' => 'after', 'p' => $i], '');
            }
        }

        return $out;
    }

    /** @return list<array{label: string, kind: string, source: string|null, anchor: array<string, mixed>}> */
    private function fromPdf(string $path): array
    {
        $run = Process::timeout(30)->run(['pdftk', $path, 'dump_data_fields_utf8']);
        if (! $run->successful()) {
            return [];
        }
        $out = [];
        $lastSign = null;
        foreach (preg_split('/^---$/m', $run->output()) ?: [] as $block) {
            preg_match('/^FieldType: (.+)$/m', $block, $type);
            preg_match('/^FieldName: (.+)$/m', $block, $name);
            preg_match('/^FieldNameAlt: (.+)$/m', $block, $alt);
            if (! isset($name[1], $type[1]) || trim($type[1]) === 'Button') {
                continue; // check boxes and buttons are ticked by hand
            }
            $label = trim($alt[1] ?? $name[1]);
            $s = FieldDictionary::suggest($label);
            if (trim($type[1]) === 'Signature') {
                $s = ['source' => $s['kind'] === 'signature' ? $s['source'] : 'sign.learner', 'kind' => 'signature'];
            }
            if ($s['kind'] === 'signature') {
                $lastSign = $s['source'];
            } elseif ($s['source'] === null && $s['kind'] === 'date' && $lastSign !== null) {
                $s = ['source' => FieldDictionary::signedDate($lastSign), 'kind' => 'date'];
            }
            $out[] = ['label' => $label, 'kind' => $s['kind'], 'source' => $s['source'], 'anchor' => ['type' => 'pdf', 'name' => trim($name[1])]];
        }

        return $out;
    }
}
