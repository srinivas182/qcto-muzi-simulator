<?php

declare(strict_types=1);

namespace App\Programmes;

/**
 * SS-1 (Srini, 14 Dec 2026): reads a legacy SAQA qualification's module pack built on unit standards (Systems Support,
 * SAQA 48573), word for word and without AI. Each module's learner guide opens with its unit standards (ID, title, NQF
 * level, credits) and an alignment matrix of each unit standard's learning outcomes. The text comes from
 * `pdftotext -layout`, so table cells that wrap onto several lines are put back together here.
 */
final class UnitStandardParser
{
    public const ID = '\d{4,6}(?:\/\d{4,6})?';

    /**
     * @param  array<int, array{text: string, bbox: string|null}>  $guides  module number → the learner guide's text, and
     *                                                                      its first pages' word positions (PDF only)
     * @return array{saqa_id: string|null, title: string, nqf_level: int|null, credits: int, modules: list<array{number: int, title: string, credits: int, standards: list<array{id: string, title: string, nqf_level: int, credits: int, outcomes: list<string>}>}>}
     */
    public function parse(array $guides): array
    {
        ksort($guides);
        $modules = [];
        $saqa = null;
        $title = '';
        $level = null;
        foreach ($guides as $number => $guide) {
            $text = str_replace(["\r", "\f"], ['', "\n"], $guide['text']);
            $standards = $this->standards($text);
            if ($standards === []) {
                continue;
            }
            $outcomes = $guide['bbox'] !== null ? $this->outcomes($guide['bbox'], array_column($standards, 'id')) : [];
            foreach ($standards as $i => $s) {
                $standards[$i]['outcomes'] = $outcomes[$s['id']] ?? [];
            }
            $modules[] = ['number' => (int) $number, 'title' => $this->moduleTitle($text, (int) $number), 'credits' => array_sum(array_column($standards, 'credits')), 'standards' => $standards];
            if ($saqa === null && preg_match('/^\s*(\d{5,6})\s*$/m', mb_substr($text, 0, 400), $m) === 1) {
                $saqa = $m[1];
            }
            if ($title === '' && preg_match('/Qualification:\s*([^|]+?)\s*\|/', $text, $m) === 1) {
                $title = trim($m[1]);
                $level = preg_match('/NQF\s*Level\s*(\d{1,2})/i', $title, $l) === 1 ? (int) $l[1] : null;
            }
        }

        return ['saqa_id' => $saqa, 'title' => $title, 'nqf_level' => $level, 'credits' => array_sum(array_column($modules, 'credits')), 'modules' => $modules];
    }

    /**
     * The unit standards table: rows end with the NQF level and credits; a title that wraps is split above and below
     * its ID line, so each piece belongs to the nearest ID line (a tie goes to the row above unless that row's title
     * already ended with a full stop).
     *
     * @return list<array{id: string, title: string, nqf_level: int, credits: int}>
     */
    public function standards(string $text): array
    {
        if (preg_match('/^\s*Unit Standards\s*$(.*?)^\s*Total Credits/ms', $text, $m) !== 1) {
            return [];
        }
        $lines = array_values(array_filter(array_map('rtrim', explode("\n", $m[1])), fn ($l) => trim($l) !== '' && ! preg_match('/^\s*ID\s+Title\b/', $l) && ! str_contains($l, '|')));
        $rows = [];
        $pieces = [];
        foreach ($lines as $i => $line) {
            if (preg_match('/^\s*('.self::ID.')\s*(.*?)\s+(\d{1,2})\s+(\d{1,3})\s*$/', $line, $r) === 1) {
                $rows[$i] = ['id' => $r[1], 'own' => trim($r[2]), 'nqf_level' => (int) $r[3], 'credits' => (int) $r[4], 'above' => [], 'below' => []];
            } else {
                $pieces[$i] = trim($line);
            }
        }
        foreach ($pieces as $i => $piece) {
            $above = null;
            $below = null;
            foreach (array_keys($rows) as $j) {
                $j < $i && $above = $j;
                if ($j > $i && $below === null) {
                    $below = $j;
                }
            }
            $up = $above !== null && ($below === null || $i - $above < $below - $i
                || ($i - $above === $below - $i && ! str_ends_with($rows[$above]['own'], '.')));
            $up ? $rows[$above]['below'][] = $piece : ($below !== null && $rows[$below]['above'][] = $piece);
        }

        return array_values(array_map(fn (array $r) => [
            'id' => $r['id'], 'title' => self::clean(implode(' ', [...$r['above'], $r['own'], ...$r['below']])), 'nqf_level' => $r['nqf_level'], 'credits' => $r['credits'],
        ], $rows));
    }

    /**
     * The alignment matrix, read from the guide's word positions (`pdftotext -bbox-layout`): the table's header puts
     * the learning outcome column and the section column, so each word is placed in its column exactly, however the
     * cells wrap. A unit standard's ID in the left column starts its rows; outcomes are numbered ("1. …"). The matrix
     * ends at the first text in the left column that is not one of the module's IDs (the contents page, or chapter 1).
     *
     * @param  list<string>  $ids
     * @return array<string, list<string>>
     */
    public function outcomes(string $bbox, array $ids): array
    {
        $out = [];
        $lo = null;
        $right = null;
        $current = null;
        $item = -1;
        foreach (self::lines($bbox) as $words) {
            $text = implode(' ', array_column($words, 'text'));
            if (str_contains($text, '|')) {
                continue;
            }
            if (str_contains($text, 'Unit Standard') && preg_match('/\bLearning Outcomes?\b.*\b(Section|Chapter)\b/', $text, $h) === 1) {
                foreach ($words as $w) {
                    // The left column ends halfway between "Unit Standard" and "Learning Outcome".
                    $w['text'] === 'Learning' && $lo = ($words[0]['x'] + $w['x']) / 2;
                    $w['text'] === $h[1] && $lo !== null && $w['x'] > $lo && $right = $w['x'];
                }

                continue;
            }
            // A table header split over lines (a new page's header), or the matrix's title.
            if ($lo === null || $right === null || preg_match('/^(Unit Standard|Learning Outcomes?|Section|Chapter|Alignment Matrix)\b/', $text) === 1) {
                continue;
            }
            $left = array_values(array_filter($words, fn ($w) => $w['x'] < $lo));
            if ($left !== []) {
                if (! in_array($left[0]['text'], $ids, true)) {
                    break;
                }
                $current = $left[0]['text'];
                $item = -1;
            }
            $mid = array_values(array_filter($words, fn ($w) => $w['x'] >= $lo && $w['x'] < $right - 3));
            if ($current === null || $mid === []) {
                continue;
            }
            if (preg_match('/^\d{1,2}\.$/', $mid[0]['text']) === 1) {
                array_shift($mid);
                $out[$current][] = '';
                $item = count($out[$current]) - 1;
            }
            if ($item >= 0) {
                $out[$current][$item] .= ' '.implode(' ', array_column($mid, 'text'));
            }
        }

        return array_map(fn (array $list) => array_values(array_filter(array_map([self::class, 'clean'], $list), fn ($o) => $o !== '')), $out);
    }

    /**
     * The words of `pdftotext -bbox-layout` output, grouped into lines (same page, same height within 2.5 points).
     *
     * @return list<list<array{x: float, text: string}>>
     */
    public static function lines(string $bbox): array
    {
        $lines = [];
        foreach (preg_split('/<page\b/', $bbox) ?: [] as $chunk) {
            preg_match_all('/<word xMin="([\d.]+)" yMin="([\d.]+)"[^>]*>([^<]*)<\/word>/', $chunk, $m, PREG_SET_ORDER);
            $words = array_map(fn ($w) => ['x' => (float) $w[1], 'y' => (float) $w[2], 'text' => html_entity_decode($w[3], ENT_QUOTES | ENT_XML1, 'UTF-8')], $m);
            usort($words, fn ($a, $b) => [$a['y'], $a['x']] <=> [$b['y'], $b['x']]);
            $line = [];
            $y = null;
            foreach ($words as $w) {
                if ($y !== null && abs($w['y'] - $y) > 2.5) {
                    usort($line, fn ($a, $b) => $a['x'] <=> $b['x']);
                    $lines[] = $line;
                    $line = [];
                    $y = null;
                }
                $y ??= $w['y'];
                $line[] = ['x' => $w['x'], 'text' => $w['text']];
            }
            if ($line !== []) {
                usort($line, fn ($a, $b) => $a['x'] <=> $b['x']);
                $lines[] = $line;
            }
        }

        return $lines;
    }

    /** "Module 5 – Network Design, Installation and Administration", from the guide's cover. */
    private function moduleTitle(string $text, int $number): string
    {
        $cover = mb_substr($text, 0, 800);
        if (preg_match('/Module\s*'.$number.'\s*[-–—:]?\s*(.+?)\n\s*(Learner Guide|Moderation Guide|Assess)/su', $cover, $m) === 1) {
            return self::clean($m[1]);
        }

        return "Module {$number}";
    }

    public static function clean(string $s): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $s), " \t\n.?");
    }
}
