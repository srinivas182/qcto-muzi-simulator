<?php

declare(strict_types=1);

namespace App\Documents;

use App\Models\DocumentTemplateField;
use App\Models\DocumentTemplateVersion;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * U7-1b: fills a template version and makes the PDF. Word: the original file is filled in place and converted by
 * LibreOffice (so the layout is the SETA's own). PDF: the form fields are filled and flattened. Every page is then
 * stamped with the template and version, the document number, the date and the locked Mayura footer.
 */
final class DocumentFiller
{
    public const FOOTER = 'Developed and Maintained by Mayura Consultancy Services · www.mayuraconsultancy.com';

    /** @var array<string, list<list<string>>> SF-3d: per register field, the cell values of each printed row */
    private array $gridRows = [];

    /**
     * SF-3d: share the learners out over the form's registers in order; the rest go to an annex with the same columns.
     *
     * @param  Collection<int, DocumentTemplateField>  $fields
     * @param  list<array<string, string|null>>  $rows
     * @return array{0: array<string, list<list<string>>>, 1: array{title: string, columns: list<string>, rows: list<list<string|int|null>>}|null}
     */
    private static function assignRows(Collection $fields, array $rows): array
    {
        $grids = $fields->filter(fn (DocumentTemplateField $f) => $f->kind === 'grid')->sortBy('position')->values();
        if ($grids->isEmpty()) {
            return [[], null];
        }
        $cell = fn (array $cols, array $row) => array_map(fn (array $c) => (string) ($c['source'] !== null ? ($row[$c['source']] ?? '') : ''), $cols);
        $out = [];
        $i = 0;
        foreach ($grids as $g) {
            $capacity = isset($g->anchor['rows']) ? count($g->anchor['rows']) : PHP_INT_MAX; // a Word table's own rows are counted when filled
            $take = $g->anchor['type'] === 'table' ? array_slice($rows, $i) : array_slice($rows, $i, $capacity);
            $out[$g->id] = array_map(fn (array $r) => $cell($g->anchor['cols'], $r), $take);
            $i += count($take);
        }
        $cols = $grids->first()->anchor['cols'];
        $rest = array_slice($rows, $i);

        return [$out, $rest === [] ? null : ['title' => 'Register (continued)', 'columns' => array_column($cols, 'label'), 'rows' => array_map(fn (array $r) => $cell($cols, $r), $rest)]];
    }

    /**
     * @param  Collection<int, DocumentTemplateField>  $fields
     * @param  array<string, string|null>  $values  dictionary key => value, or "field:<id>" => typed value
     * @param  list<array{title: string, columns: list<string>, rows: list<list<string|int|null>>}>  $annex  U7-5a: tables after the form (repeating rows)
     * @param  list<array<string, string|null>>  $rows  SF-3d: one learner per register row (FieldDictionary::rows)
     * @param  array<string, mixed>|null  $letterhead  OB-3: Letterhead::for(), printed at the top of every page (starters)
     * @return string the PDF's bytes
     */
    public function fill(DocumentTemplateVersion $version, Collection $fields, array $values, string $stamp, ?string $watermark = null, array $annex = [], array $rows = [], ?array $letterhead = null): string
    {
        [$this->gridRows, $over] = self::assignRows($fields, $rows);
        if ($over !== null) {
            $annex[] = $over; // learners beyond the form's printed rows
        }
        $dir = storage_path('app/tmp/fill-'.Str::uuid()->toString());
        File::ensureDirectoryExists($dir);
        try {
            $source = Storage::disk('local')->path($version->file_path);
            $value = fn (DocumentTemplateField $f): string => (string) ($f->source !== null ? ($values[$f->source] ?? '') : ($values['field:'.$f->id] ?? ''));
            $leftover = [];
            if ($version->file_type === 'pdf') {
                $filled = $this->fillPdf($source, $fields, $value, $dir);
            } else {
                [$docx, $leftover] = $this->fillDocx($source, $fields, $value, $dir);
                $filled = $this->convert($docx, $dir);
            }
            if ($leftover !== []) {
                $grid = $fields->first(fn (DocumentTemplateField $f) => $f->kind === 'grid');
                $annex[] = ['title' => 'Register (continued)', 'columns' => $grid !== null ? array_column($grid->anchor['cols'], 'label') : [], 'rows' => $leftover];
            }

            if ($annex !== []) {
                $filled = $this->withAnnex($filled, $annex, $dir, $letterhead !== null);
            }

            return $this->stamp($filled, $stamp, $watermark, $dir, $letterhead);
        } finally {
            File::deleteDirectory($dir);
        }
    }

    /**
     * @param  Collection<int, DocumentTemplateField>  $fields
     * @return array{0: string, 1: list<list<string>>} the filled file, and learners beyond a register table's rows
     */
    private function fillDocx(string $source, Collection $fields, callable $value, string $dir): array
    {
        $doc = new DocxBody($source);
        $tokens = [];
        $edits = [];
        foreach ($fields as $f) {
            $a = $f->anchor;
            match ($a['type'] ?? '') {
                'placeholder' => $tokens[(string) $a['token']] = $value($f),
                'blank', 'after', 'cell' => $edits[(int) $a['p']][] = ['type' => $a['type'], 'n' => (int) ($a['n'] ?? 0), 'value' => $value($f)],
                'box' => $edits[(int) $a['p']][] = ['type' => 'box', 'n' => (int) ($a['n'] ?? 0), 'value' => Tick::on($value($f), $a['match'] ?? null) ? 'on' : ''], // SF-3d
                default => null,
            };
        }
        $tables = [];
        foreach ($fields as $f) {
            if (($f->anchor['type'] ?? '') === 'table') {
                $tables[(int) $f->anchor['t']] = $this->gridRows[$f->id] ?? [];
            }
        }
        $leftover = [];
        foreach ($doc->grids() as $g) { // SF-3d: one learner per empty row of a register table
            $want = $tables[$g['t']] ?? null;
            if ($want === null) {
                continue;
            }
            foreach ($want as $r => $values) {
                if (! isset($g['rows'][$r])) {
                    $leftover = [...$leftover, ...array_slice($want, $r)];
                    break;
                }
                foreach ($values as $c => $v) {
                    $p = $g['rows'][$r][$c] ?? null;
                    if ($p !== null && $v !== '') {
                        $edits[$p][] = ['type' => 'cell', 'n' => 0, 'value' => $v];
                    }
                }
            }
        }
        foreach ($doc->paragraphs() as $i => $_) {
            $text = $doc->text($i);
            $changed = false;
            if (str_contains($text, '{{')) {
                $text = (string) preg_replace_callback('/\{\{\s*[a-z_]+(?:\.[a-z_]+)+\s*\}\}/', fn ($m) => $tokens[$m[0]] ?? '', $text);
                $changed = true;
            }
            foreach ($edits[$i] ?? [] as $e) {
                if ($e['type'] === 'blank') {
                    $n = -1;
                    $text = (string) preg_replace_callback('/_{3,}/', function ($m) use (&$n, $e) {
                        $n++;

                        return $n === $e['n'] && $e['value'] !== '' ? ' '.$e['value'].' ' : $m[0];
                    }, $text);
                } elseif ($e['type'] === 'after' && $e['value'] !== '') {
                    $text = rtrim($text).' '.$e['value'];
                } elseif ($e['type'] === 'cell') {
                    $text = $e['value'];
                } elseif ($e['type'] === 'box' && $e['value'] === 'on') { // SF-3d: tick the n-th box of the paragraph
                    $n = -1;
                    $text = (string) preg_replace_callback('/['.implode('', Tick::BOXES).']/u', function ($m) use (&$n, $e) {
                        $n++;

                        return $n === $e['n'] ? Tick::TICKED : $m[0];
                    }, $text);
                }
                $changed = true;
            }
            if ($changed) {
                $doc->setText($i, $text);
            }
        }
        $out = $dir.'/filled.docx';
        $doc->saveTo($out);

        return [$out, $leftover];
    }

    private function convert(string $docx, string $dir): string
    {
        $run = Process::timeout(90)->env(['HOME' => $dir])->run([
            'soffice', '-env:UserInstallation=file://'.$dir.'/profile', '--headless', '--norestore', '--nologo',
            '--convert-to', 'pdf', '--outdir', $dir, $docx,
        ]);
        $pdf = $dir.'/'.pathinfo($docx, PATHINFO_FILENAME).'.pdf';
        if (! $run->successful() || ! is_file($pdf)) {
            throw new RuntimeException('The Word file could not be turned into a PDF. Try again, or save the form again in Word and upload it.');
        }

        return $pdf;
    }

    /** @param  Collection<int, DocumentTemplateField>  $fields */
    private function fillPdf(string $source, Collection $fields, callable $value, string $dir): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?><xfdf xmlns="http://ns.adobe.com/xfdf/" xml:space="preserve"><fields>';
        $buttons = [];
        foreach ($fields as $f) {
            if (($f->anchor['type'] ?? '') !== 'pdf') {
                continue;
            }
            $name = (string) $f->anchor['name'];
            if ($f->kind === 'tick') { // SF-3d: a check box or option button: its "on" state when ticked, else Off
                if (Tick::on($value($f), $f->anchor['match'] ?? null)) {
                    $buttons[$name] = (string) ($f->anchor['on'] ?? 'Yes');
                } else {
                    $buttons[$name] ??= 'Off';
                }

                continue;
            }
            $xml .= '<field name="'.htmlspecialchars($name, ENT_XML1 | ENT_QUOTES).'"><value>'.htmlspecialchars($value($f), ENT_XML1).'</value></field>';
        }
        foreach ($buttons as $name => $state) {
            $xml .= '<field name="'.htmlspecialchars($name, ENT_XML1 | ENT_QUOTES).'"><value>'.htmlspecialchars($state, ENT_XML1).'</value></field>';
        }
        $xml .= '</fields></xfdf>';
        file_put_contents($dir.'/data.xfdf', $xml);
        $out = $dir.'/filled.pdf';
        $run = Process::timeout(60)->run(['pdftk', $source, 'fill_form', $dir.'/data.xfdf', 'output', $out, 'flatten', 'need_appearances']);
        if (! $run->successful() || ! is_file($out)) {
            if (! copy($source, $out)) { // a PDF without form fields: used as it is
                throw new RuntimeException('The PDF could not be filled.');
            }
        }

        return $this->placeValues($out, $fields, $value, $dir);
    }

    /**
     * SF-2: values of fields placed on a flat PDF's page are written at their place (points from the page's top-left),
     * on a see-through layer laid over each page.
     *
     * @param  Collection<int, DocumentTemplateField>  $fields
     */
    private function placeValues(string $pdf, Collection $fields, callable $value, string $dir): string
    {
        $placed = $fields->filter(fn (DocumentTemplateField $f) => ($f->anchor['type'] ?? '') === 'pos' && $f->kind !== 'signature'
            && ($f->kind === 'tick' ? Tick::on($value($f), $f->anchor['match'] ?? null) : trim($value($f)) !== ''));
        $grids = $fields->filter(fn (DocumentTemplateField $f) => ($f->anchor['type'] ?? '') === 'grid' && ($this->gridRows[$f->id] ?? []) !== []);
        if ($placed->isEmpty() && $grids->isEmpty()) {
            return $pdf;
        }
        $info = Process::timeout(30)->run(['pdfinfo', $pdf]);
        preg_match('/^Pages:\s+(\d+)/m', $info->output(), $pages);
        preg_match('/^Page size:\s+([\d.]+) x ([\d.]+)/m', $info->output(), $size);
        $count = max(1, (int) ($pages[1] ?? 1));
        [$w, $h] = [(float) ($size[1] ?? 595.28), (float) ($size[2] ?? 841.89)];
        $esc = fn (string $t) => htmlspecialchars($t, ENT_QUOTES);
        $html = '<html><head><style>@page{margin:0}body{margin:0;font-family:DejaVu Sans,sans-serif;color:#0b2a6b}'
            .'.p{position:relative;width:'.$w.'pt;height:'.$h.'pt;page-break-after:always;overflow:hidden}.p:last-child{page-break-after:auto}'
            .'.v{position:absolute;white-space:nowrap;overflow:hidden;line-height:1}</style></head><body>';
        for ($page = 1; $page <= $count; $page++) {
            $html .= '<div class="p">';
            foreach ($placed->filter(fn (DocumentTemplateField $f) => (int) $f->anchor['page'] === $page) as $f) {
                $a = $f->anchor;
                $font = max(7.0, min(10.0, (float) $a['h'] * 0.85));
                $html .= $f->kind === 'tick' // SF-3d: a tick in the box
                    ? '<div class="v" style="left:'.(float) $a['x'].'pt;top:'.((float) $a['y'] - 1).'pt;font-size:'.max(9.0, min(14.0, (float) $a['h'])).'pt;font-weight:bold">✓</div>'
                    : '<div class="v" style="left:'.(float) $a['x'].'pt;top:'.(float) $a['y'].'pt;width:'.(float) $a['w'].'pt;font-size:'.$font.'pt">'.$esc($value($f)).'</div>';
            }
            foreach ($grids->filter(fn (DocumentTemplateField $f) => (int) $f->anchor['page'] === $page) as $g) { // SF-3d: a register, row by row
                foreach ($this->gridRows[$g->id] as $r => $cells) {
                    $row = $g->anchor['rows'][$r];
                    $font = max(6.5, min(9.0, (float) $row['h'] * 0.7));
                    foreach ($g->anchor['cols'] as $c => $col) {
                        if (($cells[$c] ?? '') !== '') {
                            $fit = min($font, max(5.0, ((float) $col['w'] - 2) / max(1, mb_strlen($cells[$c]) * 0.55))); // shrink to fit a narrow column
                            $html .= '<div class="v" style="left:'.((float) $col['x'] + 1).'pt;top:'.((float) $row['y'] + 1).'pt;width:'.max(10.0, (float) $col['w'] - 2).'pt;font-size:'.round($fit, 1).'pt">'.$esc($cells[$c]).'</div>';
                        }
                    }
                }
            }
            $html .= '</div>';
        }
        $options = new Options;
        $options->set('isRemoteEnabled', false);
        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html.'</body></html>');
        $dompdf->setPaper([0, 0, $w, $h]);
        $dompdf->render();
        file_put_contents($dir.'/values.pdf', (string) $dompdf->output());
        $out = $dir.'/placed.pdf';
        $run = Process::timeout(60)->run(['pdftk', $pdf, 'multistamp', $dir.'/values.pdf', 'output', $out]);
        if (! $run->successful() || ! is_file($out)) {
            throw new RuntimeException('The values could not be written on the form.');
        }

        return $out;
    }

    /**
     * U7-5a: append tables as extra pages. Official forms hold a fixed number of rows; the annex holds the rest
     * and still carries the document number and the locked footer (stamped afterwards like every page).
     *
     * @param  list<array{title: string, columns: list<string>, rows: list<list<string|int|null>>}>  $annex
     */
    private function withAnnex(string $pdf, array $annex, string $dir, bool $letterhead = false): string
    {
        $esc = fn (mixed $s) => htmlspecialchars((string) $s, ENT_QUOTES);
        // OB-3: room for the letterhead at the top and the footer (with "Page n of N") at the bottom.
        $html = '<html><head><style>@page{margin:'.($letterhead ? '42mm' : '14mm').' 18mm 24mm}body{font-family:DejaVu Sans,sans-serif;font-size:9px;color:#111}'
            .'h2{font-size:12px;margin:0 0 6px}table{width:100%;border-collapse:collapse;margin-bottom:14px}'
            .'th,td{border:0.5px solid #888;padding:3px 4px;text-align:left;vertical-align:top}th{background:#eee}</style></head><body>';
        foreach ($annex as $i => $table) {
            $html .= '<h2>Annex '.($i + 1).': '.$esc($table['title']).'</h2><table><thead><tr>'
                .implode('', array_map(fn ($c) => '<th>'.$esc($c).'</th>', $table['columns'])).'</tr></thead><tbody>';
            foreach ($table['rows'] as $row) {
                $html .= '<tr>'.implode('', array_map(fn ($c) => '<td>'.$esc($c ?? '').'</td>', $row)).'</tr>';
            }
            $html .= $table['rows'] === [] ? '<tr><td colspan="'.count($table['columns']).'">None.</td></tr>' : '';
            $html .= '</tbody></table>';
        }
        $options = new Options;
        $options->set('isRemoteEnabled', false);
        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html.'</body></html>');
        $dompdf->setPaper('A4', max(array_map(fn (array $t) => count($t['columns']), $annex)) > 6 ? 'landscape' : 'portrait');
        $dompdf->render();
        file_put_contents($dir.'/annex.pdf', (string) $dompdf->output());
        $out = $dir.'/with-annex.pdf';
        $run = Process::timeout(60)->run(['pdftk', $pdf, $dir.'/annex.pdf', 'cat', 'output', $out]);
        if (! $run->successful() || ! is_file($out)) {
            throw new RuntimeException('The annex could not be added.');
        }

        return $out;
    }

    /**
     * The footer on every page (what the document is, "Page n of N", the locked Mayura line), the watermark on a
     * draft or sample, and (OB-3) the academy's letterhead at the top of each page of a starter.
     *
     * @param  array<string, mixed>|null  $letterhead
     */
    private function stamp(string $pdf, string $stamp, ?string $watermark, string $dir, ?array $letterhead = null): string
    {
        $info = Process::timeout(30)->run(['pdfinfo', $pdf]);
        preg_match('/^Pages:\s+(\d+)/m', $info->output(), $m);
        $pages = max(1, (int) ($m[1] ?? 1));
        $html = view('documents.stamp', ['pages' => $pages, 'stamp' => $stamp, 'watermark' => $watermark, 'lh' => $letterhead, 'footer' => self::FOOTER])->render();
        $options = new Options;
        $options->set('isRemoteEnabled', false);
        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4');
        $dompdf->render();
        file_put_contents($dir.'/stamp.pdf', (string) $dompdf->output());
        $out = $dir.'/stamped.pdf';
        $run = Process::timeout(60)->run(['pdftk', $pdf, 'multistamp', $dir.'/stamp.pdf', 'output', $out]);
        if (! $run->successful() || ! is_file($out)) {
            throw new RuntimeException('The document could not be stamped.');
        }

        return (string) file_get_contents($out);
    }
}
