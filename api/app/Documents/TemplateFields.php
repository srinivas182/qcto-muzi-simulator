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
                    'required' => ! in_array($f['kind'], ['tick', 'grid'], true) && ($f['source'] !== null || $f['kind'] === 'signature'), 'locked' => false, 'anchor' => $f['anchor'],
                ]);
            }
            $version->update(['fields_detected_at' => now(), 'fields_confirmed_at' => null]);
        });
    }

    /**
     * HQ or the provider confirms what fills each field. In a provider's copy, fields HQ made required stay required.
     *
     * @param  list<array{id: string, source?: string|null, required?: bool, remove?: bool, anchor?: array<string, mixed>, match?: string|null, cols?: list<string|null>}>  $changes
     * @param  list<array{label?: string, source?: string|null, required?: bool, anchor: array<string, mixed>, kind?: string, match?: string|null}>  $added  SF-2: fields placed on a flat PDF (SF-3d: or tick boxes)
     */
    public function confirm(DocumentTemplateVersion $version, array $changes, array $added = []): void
    {
        if ($version->published_at !== null) {
            throw ValidationException::withMessages(['fields' => 'A published version cannot change. Upload a new version.']);
        }
        $this->detect($version);
        $fields = $version->fields()->get()->keyBy('id');
        DB::transaction(function () use ($changes, $added, $fields, $version): void {
            foreach ($changes as $c) {
                $field = $fields->get($c['id']) ?? throw ValidationException::withMessages(['fields' => 'Unknown field.']);
                $placed = ($field->anchor['type'] ?? '') === 'pos';
                if (($c['remove'] ?? false) === true) { // SF-2: only a field placed on a flat PDF can be taken off
                    if (! $placed || $field->locked) {
                        throw ValidationException::withMessages(['fields' => "\"{$field->label}\" cannot be removed."]);
                    }
                    $field->delete();

                    continue;
                }
                if (isset($c['anchor']) && $placed) {
                    $field->anchor = self::place($c['anchor'], (int) $field->anchor['page']) + array_intersect_key($field->anchor, ['match' => true]);
                }
                if ($field->kind === 'grid' && isset($c['cols'])) { // SF-3d: what fills each register column
                    $cols = $field->anchor['cols'];
                    foreach ($cols as $k => $col) {
                        if (array_key_exists($k, $c['cols'])) {
                            $src = $c['cols'][$k];
                            if ($src !== null && ! isset(FieldDictionary::ROW_KEYS[$src])) {
                                throw ValidationException::withMessages(['fields' => "Unknown column source {$src}."]);
                            }
                            $cols[$k]['source'] = $src;
                        }
                    }
                    $field->anchor = ['cols' => $cols] + $field->anchor;
                }
                if ($field->kind === 'tick' && array_key_exists('match', $c)) { // SF-3d: the option this box stands for
                    $field->anchor = ['match' => self::match($c['match'])] + $field->anchor;
                }
                $source = array_key_exists('source', $c) ? $c['source'] : $field->source;
                if ($source !== null && ! FieldDictionary::exists($source)) {
                    throw ValidationException::withMessages(['fields' => "Unknown source {$source}."]);
                }
                $required = (bool) ($c['required'] ?? $field->required);
                if ($field->locked && ! $required) {
                    throw ValidationException::withMessages(['fields' => "\"{$field->label}\" is required by HQ and stays required."]);
                }
                $kind = in_array($field->kind, ['tick', 'grid'], true) ? $field->kind : ($source === null ? $field->kind : (str_starts_with($source, 'sign.') ? 'signature' : (str_starts_with($source, 'date.') && str_ends_with($source, '_signed') ? 'date' : (FieldDictionary::KEYS[$source][1] ?? 'text'))));
                $field->update(['source' => $source, 'required' => $required, 'kind' => $kind]);
            }
            $position = (int) $version->fields()->max('position');
            foreach ($added as $a) { // SF-2: a field HQ placed on a flat PDF by hand
                $source = $a['source'] ?? null;
                if ($source !== null && ! FieldDictionary::exists($source)) {
                    throw ValidationException::withMessages(['fields' => "Unknown source {$source}."]);
                }
                $tick = ($a['kind'] ?? null) === 'tick';
                $kind = $tick ? 'tick' : ($source === null ? 'text' : (str_starts_with($source, 'sign.') ? 'signature' : (FieldDictionary::KEYS[$source][1] ?? 'date')));
                $anchor = self::place($a['anchor'], (int) ($a['anchor']['page'] ?? 1)) + ($tick ? ['match' => self::match($a['match'] ?? null)] : []);
                DocumentTemplateField::query()->create([
                    'tenant_id' => $version->tenant_id, 'version_id' => $version->id, 'position' => ++$position, 'label' => mb_substr(trim((string) ($a['label'] ?? '')) ?: ($source !== null ? FieldDictionary::label($source) : 'Field'), 0, 160),
                    'kind' => $kind, 'source' => $source, 'suggested' => null, 'required' => ! $tick && (bool) ($a['required'] ?? $source !== null), 'locked' => false,
                    'anchor' => $anchor,
                ]);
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
            'source_label' => $f->source !== null ? FieldDictionary::label($f->source) : null, 'suggested' => $f->suggested, 'required' => $f->required, 'locked' => $f->locked,
            // SF-2: where a field sits on a flat PDF's page (points from the top-left)
            'place' => ($f->anchor['type'] ?? '') === 'pos' ? array_intersect_key($f->anchor, array_flip(['page', 'x', 'y', 'w', 'h'])) : null,
            'match' => $f->kind === 'tick' ? ($f->anchor['match'] ?? null) : null, // SF-3d: the option a tick box stands for
            'cols' => $f->kind === 'grid' ? array_map(fn (array $c) => ['label' => $c['label'], 'source' => $c['source']], $f->anchor['cols']) : null, // SF-3d: a register's columns
            'rows' => $f->kind === 'grid' && isset($f->anchor['rows']) ? count($f->anchor['rows']) : null];
    }

    /**
     * SF-2: a checked place on a page.
     *
     * @param  array<string, mixed>  $a
     * @return array{type: string, page: int, x: float, y: float, w: float, h: float}
     */
    private static function place(array $a, int $page): array
    {
        $n = fn (string $k, float $min, float $max, float $default) => max($min, min($max, is_numeric($a[$k] ?? null) ? (float) $a[$k] : $default));

        return ['type' => 'pos', 'page' => max(1, min(50, isset($a['page']) && is_numeric($a['page']) ? (int) $a['page'] : $page)),
            'x' => round($n('x', 0, 2000, 40), 1), 'y' => round($n('y', 0, 2000, 40), 1), 'w' => round($n('w', 20, 1200, 160), 1), 'h' => round($n('h', 6, 60, 12), 1)];
    }

    private static function match(mixed $m): ?string
    {
        $m = is_string($m) ? trim(mb_substr($m, 0, 80)) : '';

        return $m === '' ? null : $m;
    }

    /**
     * SF-2: the pages of a PDF version (size in points), for placing fields on them.
     *
     * @return list<array{w: float, h: float}>
     */
    public static function pages(DocumentTemplateVersion $version): array
    {
        if ($version->file_type !== 'pdf') {
            return [];
        }
        $run = Process::timeout(30)->run(['pdfinfo', '-f', '1', '-l', '50', Storage::disk('local')->path($version->file_path)]);
        preg_match_all('/^Page\s+\d+ size:\s+([\d.]+) x ([\d.]+)/m', $run->output(), $m, PREG_SET_ORDER);

        return array_map(fn (array $x) => ['w' => (float) $x[1], 'h' => (float) $x[2]], $m);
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
        $previous = '';
        $skip = [];
        foreach ($doc->grids() as $g) { // SF-3d: register tables, filled one learner per row
            $out[] = ['label' => 'Register: '.implode(', ', $g['headings']), 'kind' => 'grid', 'source' => null, 'anchor' => ['type' => 'table', 't' => $g['t'],
                'cols' => array_map(fn (string $h) => ['label' => mb_substr($h, 0, 60), 'source' => FieldDictionary::suggestRow($h)], $g['headings'])]];
            foreach ($g['rows'] as $row) {
                foreach ($row as $p) {
                    if ($p !== null) {
                        $skip[$p] = true;
                    }
                }
            }
        }
        foreach ($doc->paragraphs() as $i => $_) {
            if (isset($skip[$i])) {
                continue;
            }
            $text = $doc->text($i);
            if ($doc->isHeading($i)) {
                $section = trim($text);
                $lastSign = null;

                continue;
            }
            if (preg_match('/['.implode('', Tick::BOXES).']/u', $text)) { // SF-3d: "Gender: ☐ Male ☐ Female"
                $out = [...$out, ...self::boxes($i, $text, $previous, $section)];
                $previous = $text;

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
            if ($trim !== '') {
                $previous = $text;
            }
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

    /**
     * SF-3d: the tick boxes of one Word paragraph. Each box's option is the words after it (or, when the boxes come
     * last, the words before it); what fills it is suggested from the words before the first box, the cell or line
     * before, or the heading.
     *
     * @return list<array{label: string, kind: string, source: string|null, anchor: array<string, mixed>}>
     */
    private static function boxes(int $p, string $text, string $previous, string $section): array
    {
        $seg = array_map('trim', preg_split('/['.implode('', Tick::BOXES).']/u', $text) ?: []);
        $count = count($seg) - 1;
        $question = '';
        $options = [];
        if ($seg[$count] !== '') { // "Gender: ☐ Male ☐ Female": each option follows its box
            $question = $seg[0];
            $options = array_slice($seg, 1);
        } else { // "Gender: Male ☐ Female ☐": each option comes before its box
            $options = array_slice($seg, 0, $count);
            if (preg_match('/^(.*?)[:：]\s*(.+)$/u', $options[0] ?? '', $m)) {
                [$question, $options[0]] = [$m[1], $m[2]];
            }
        }
        $question = rtrim(trim($question), ' :：?');
        $context = $question !== '' ? $question : trim($previous);
        $out = [];
        foreach ($options as $n => $option) {
            $option = trim(mb_substr((string) preg_replace('/\s{3,}.*$/u', '', $option), 0, 60)); // the option ends where a wide gap starts
            if ($option === '') {
                continue;
            }
            $s = FieldDictionary::suggest($context !== '' ? $context : $option, $section);
            $out[] = ['label' => mb_substr(($question !== '' ? $question.': ' : '').$option, 0, 160), 'kind' => 'tick',
                'source' => $s['kind'] === 'text' ? $s['source'] : null, 'anchor' => ['type' => 'box', 'p' => $p, 'n' => $n, 'match' => $option]];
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
            if (! isset($name[1], $type[1])) {
                continue;
            }
            if (trim($type[1]) === 'Button') { // SF-3d: check boxes and option buttons become tick boxes
                preg_match_all('/^FieldStateOption: (.+)$/m', $block, $states);
                $on = array_values(array_filter(array_map('trim', $states[1]), fn (string $o) => $o !== 'Off'));
                $label = trim($alt[1] ?? $name[1]);
                $source = FieldDictionary::suggest($label)['source'];
                foreach ($on as $option) {
                    $generic = in_array(strtolower($option), ['yes', 'on', 'true', '1', 'x'], true);
                    $out[] = ['label' => mb_substr(count($on) > 1 ? "{$label}: {$option}" : $label, 0, 160), 'kind' => 'tick', 'source' => $source,
                        'anchor' => ['type' => 'pdf', 'name' => trim($name[1]), 'on' => $option, 'match' => $generic ? null : $option]];
                }

                continue;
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

        // SF-2: a flat PDF (no form fields): fields are suggested beside the form's own labels, placed on the page.
        return $out !== [] ? $out : FlatPdfFields::detect($path);
    }
}
