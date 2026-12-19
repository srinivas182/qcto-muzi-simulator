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
        $out = [];
        $seen = [];
        foreach (self::lines($run->output()) as $line) {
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
