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

    /**
     * @param  Collection<int, DocumentTemplateField>  $fields
     * @param  array<string, string|null>  $values  dictionary key => value, or "field:<id>" => typed value
     * @param  list<array{title: string, columns: list<string>, rows: list<list<string|int|null>>}>  $annex  U7-5a: tables after the form (repeating rows)
     * @return string the PDF's bytes
     */
    public function fill(DocumentTemplateVersion $version, Collection $fields, array $values, string $stamp, ?string $watermark = null, array $annex = []): string
    {
        $dir = storage_path('app/tmp/fill-'.Str::uuid()->toString());
        File::ensureDirectoryExists($dir);
        try {
            $source = Storage::disk('local')->path($version->file_path);
            $value = fn (DocumentTemplateField $f): string => (string) ($f->source !== null ? ($values[$f->source] ?? '') : ($values['field:'.$f->id] ?? ''));
            $filled = $version->file_type === 'pdf'
                ? $this->fillPdf($source, $fields, $value, $dir)
                : $this->convert($this->fillDocx($source, $fields, $value, $dir), $dir);

            if ($annex !== []) {
                $filled = $this->withAnnex($filled, $annex, $dir);
            }

            return $this->stamp($filled, $stamp, $watermark, $dir);
        } finally {
            File::deleteDirectory($dir);
        }
    }

    /** @param  Collection<int, DocumentTemplateField>  $fields */
    private function fillDocx(string $source, Collection $fields, callable $value, string $dir): string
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

        return $out;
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
        if ($placed->isEmpty()) {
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
    private function withAnnex(string $pdf, array $annex, string $dir): string
    {
        $esc = fn (mixed $s) => htmlspecialchars((string) $s, ENT_QUOTES);
        $html = '<html><head><style>@page{margin:36px 28px 40px}body{font-family:DejaVu Sans,sans-serif;font-size:9px;color:#111}'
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

    private function stamp(string $pdf, string $stamp, ?string $watermark, string $dir): string
    {
        $esc = fn (string $s) => htmlspecialchars($s, ENT_QUOTES);
        $html = '<html><head><style>@page{margin:0}body{margin:0;font-family:DejaVu Sans,sans-serif}'
            .'.f{position:fixed;left:28px;right:28px;bottom:10px;font-size:7px;color:#555;border-top:0.5px solid #999;padding-top:2px}'
            .'.w{position:fixed;top:45%;left:0;right:0;text-align:center;font-size:90px;color:rgba(200,30,30,0.13);transform:rotate(-30deg)}</style></head><body>'
            .($watermark !== null ? '<div class="w">'.$esc($watermark).'</div>' : '')
            .'<div class="f">'.$esc($stamp).' · '.$esc(self::FOOTER).'</div></body></html>';
        $options = new Options;
        $options->set('isRemoteEnabled', false);
        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4');
        $dompdf->render();
        file_put_contents($dir.'/stamp.pdf', (string) $dompdf->output());
        $out = $dir.'/stamped.pdf';
        $run = Process::timeout(60)->run(['pdftk', $pdf, 'stamp', $dir.'/stamp.pdf', 'output', $out]);
        if (! $run->successful() || ! is_file($out)) {
            throw new RuntimeException('The document could not be stamped.');
        }

        return (string) file_get_contents($out);
    }
}
