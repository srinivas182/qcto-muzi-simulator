<?php

declare(strict_types=1);

namespace App\Documents;

use Illuminate\Support\Facades\Process;

/**
 * SF-2: a flat PDF (a scanned or printed SETA form with no form fields). Each line of the form's own text is read with
 * its position; a line that reads like a field label ("ID NUMBER", "CELL NUMBER:", "Name of learner") gets a field
 * placed just to its right, with the value the field dictionary suggests. HQ checks and moves them on the page.
 *
 * Positions are in PDF points from the top-left of the page.
 */
final class FlatPdfFields
{
    /** The widest box a suggested value gets, in points. */
    private const MAX_WIDTH = 260;

    /**
     * @return list<array{label: string, kind: string, source: string|null, anchor: array{type: string, page: int, x: float, y: float, w: float, h: float}}>
     */
    public static function detect(string $path): array
    {
        $run = Process::timeout(30)->run(['pdftotext', '-bbox-layout', '-l', '20', $path, '-']);
        if (! $run->successful()) {
            return [];
        }
        $lines = self::lines($run->output());
        [$out, $used] = self::grids($lines, $path);
        $seen = [];
        foreach ($lines as $line) {
            if (isset($used[self::key($line)])) {
                continue; // SF-3d: a register's column headings are not single fields
            }
            $label = trim(rtrim(trim($line['text']), ':*'));
            if (mb_strlen($label) < 2 || mb_strlen($label) > 60 || preg_match('/^\d+\.?$/', $label)) {
                continue; // numbering, empty lines and sentences are not labels
            }
            $s = FieldDictionary::suggest($label);
            if ($s['source'] === null && $s['kind'] !== 'signature') {
                continue;
            }
            $key = $s['source'].'|'.$line['page'];
            if (isset($seen[$key])) {
                continue; // the same value once per page
            }
            $seen[$key] = true;
            $x = $line['x2'] + 6;
            $out[] = ['label' => $label, 'kind' => $s['kind'], 'source' => $s['source'], 'anchor' => [
                'type' => 'pos', 'page' => $line['page'], 'x' => round($x, 1), 'y' => round($line['y1'], 1),
                'w' => round(max(60, min(self::MAX_WIDTH, $line['page_w'] - 24 - $x)), 1), 'h' => round(max(9, $line['y2'] - $line['y1']), 1),
            ]];
        }

        return $out;
    }

    /**
     * SF-3d: registers, such as an attendance register: numbered empty rows ("1.", "2.", …) down the left with column
     * headings just above the first row. A page that only continues the numbering (no headings) keeps the columns of
     * the register before it. Each row keeps its own height, as printed.
     *
     * @param  list<array{page: int, page_w: float, text: string, x1: float, y1: float, x2: float, y2: float}>  $lines
     * @return array{0: list<array{label: string, kind: string, source: string|null, anchor: array<string, mixed>}>, 1: array<string, true>}
     */
    private static function grids(array $lines, ?string $path = null): array
    {
        $out = [];
        $used = [];
        /** @var list<array{label: string, x: float, w: float, source: string|null}>|null $cols the register's columns, kept for pages that continue it */
        $cols = null;
        foreach (collect($lines)->groupBy('page') as $page => $onPage) {
            $width = (float) $onPage->first()['page_w'];
            $numbers = $onPage->filter(fn (array $l) => preg_match('/^\d{1,3}\.?$/', trim($l['text'])) === 1 && $l['x1'] < $width * 0.15)->sortBy('y1')->values();
            $run = [];
            foreach ($numbers as $n) { // the longest run of numbers counting up by one
                $last = end($run);
                $run = $last !== false && (int) $n['text'] === (int) $last['text'] + 1 ? [...$run, $n] : ($run !== [] && count($run) >= 3 ? $run : [$n]);
            }
            if ($run === [] || (count($run) < 3 && $cols === null)) {
                continue; // a new register needs three rows; a page that continues one may hold fewer
            }
            $first = $run[0];
            $heads = $onPage->filter(fn (array $l) => $l['y2'] <= $first['y1'] + 2 && $l['y1'] >= $first['y1'] - 30 && $l['x1'] > $first['x2'] && mb_strlen(trim($l['text'])) <= 40)->sortBy('x1')->values();
            if ($heads->count() >= 2) {
                $cols = [];
                $borders = $path !== null ? self::borders($path, (int) $page, ($first['y1'] + $first['y2']) / 2) : [];
                foreach ($heads as $i => $h) { // headings sit centred in their cells: a column runs from halfway to the heading before to halfway to the next
                    $prev = $heads[$i - 1] ?? null;
                    $next = $heads[$i + 1] ?? null;
                    $start = $prev !== null ? ($prev['x2'] + $h['x1']) / 2 : min($h['x1'], $first['x2'] + 4);
                    $end = $next !== null ? ($h['x2'] + $next['x1']) / 2 : min($width - 24, $h['x2'] + ($h['x1'] - $start));
                    $mid = ($h['x1'] + $h['x2']) / 2; // the printed cell borders around the heading, when the page has them
                    $left = array_filter($borders, fn (float $b) => $b <= $mid);
                    $right = array_filter($borders, fn (float $b) => $b > $mid);
                    if ($left !== [] && $right !== []) {
                        [$start, $end] = [max($left), min($right)];
                    }
                    $label = trim(rtrim($h['text'], ':'));
                    $cols[] = ['label' => $label, 'x' => round($start + 2, 1), 'w' => round(max(16, $end - $start - 4), 1), 'source' => FieldDictionary::suggestRow($label)];
                    $used[self::key($h)] = true;
                }
            }
            if ($cols === null) {
                continue;
            }
            $out[] = ['label' => 'Register (page '.$page.'): '.implode(', ', array_column($cols, 'label')), 'kind' => 'grid', 'source' => null, 'anchor' => [
                'type' => 'grid', 'page' => (int) $page, 'cols' => $cols,
                'rows' => array_map(fn (array $n) => ['y' => round($n['y1'], 1), 'h' => round(max(9, $n['y2'] - $n['y1']), 1)], $run),
            ]];
        }

        return [$out, $used];
    }

    /**
     * SF-3d: the x of each vertical line crossing a row of the page (the table's cell borders), from a 72 dpi picture of it.
     *
     * @return list<float>
     */
    private static function borders(string $path, int $page, float $y): array
    {
        $base = sys_get_temp_dir().'/borders-'.bin2hex(random_bytes(6));
        $run = Process::timeout(30)->run(['pdftoppm', '-r', '72', '-gray', '-png', '-singlefile', '-f', (string) $page, '-l', (string) $page, $path, $base]);
        $file = $base.'.png';
        if (! $run->successful() || ! is_file($file) || ($img = @imagecreatefrompng($file)) === false) {
            return [];
        }
        try {
            $w = imagesx($img);
            $row = (int) round($y);
            if ($row < 1 || $row >= imagesy($img) - 1) {
                return [];
            }
            $xs = [];
            $inLine = false;
            for ($x = 0; $x < $w; $x++) {
                $dark = true;
                foreach ([$row - 1, $row, $row + 1] as $yy) { // dark on three stacked pixels: a vertical line, not a letter
                    if ((imagecolorat($img, $x, $yy) & 0xFF) > 110) {
                        $dark = false;
                    }
                }
                if ($dark && ! $inLine) {
                    $xs[] = (float) $x;
                }
                $inLine = $dark;
            }

            return $xs;
        } finally {
            imagedestroy($img);
            @unlink($file);
        }
    }

    /** @param array{page: int, x1: float, y1: float} $l */
    private static function key(array $l): string
    {
        return $l['page'].'|'.$l['x1'].'|'.$l['y1'];
    }

    /**
     * The lines of pdftotext's bbox-layout output.
     *
     * @return list<array{page: int, page_w: float, text: string, x1: float, y1: float, x2: float, y2: float}>
     */
    public static function lines(string $html): array
    {
        $lines = [];
        if (! preg_match_all('/<page width="([\d.]+)" height="([\d.]+)">(.*?)<\/page>/s', $html, $pages, PREG_SET_ORDER)) {
            return [];
        }
        foreach ($pages as $i => $p) {
            preg_match_all('/<line xMin="([\d.]+)" yMin="([\d.]+)" xMax="([\d.]+)" yMax="([\d.]+)">(.*?)<\/line>/s', $p[3], $ls, PREG_SET_ORDER);
            foreach ($ls as $l) {
                preg_match_all('/<word[^>]*>(.*?)<\/word>/s', $l[5], $words);
                $text = html_entity_decode(implode(' ', $words[1]), ENT_QUOTES | ENT_XML1);
                $lines[] = ['page' => $i + 1, 'page_w' => (float) $p[1], 'text' => $text, 'x1' => (float) $l[1], 'y1' => (float) $l[2], 'x2' => (float) $l[3], 'y2' => (float) $l[4]];
            }
        }

        return $lines;
    }
}
