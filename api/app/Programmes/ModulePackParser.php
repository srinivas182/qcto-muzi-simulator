<?php

declare(strict_types=1);

namespace App\Programmes;

/**
 * Reads the structure of a QCTO skills programme word for word, without AI (P1b, 14 Dec 2026).
 *
 * QCTO curricula use regular codes: knowledge modules (KM-03) hold topics (KM-03-KT01, weighted in %), each with topic
 * elements (KT0101) and internal assessment criteria (IAC0101); practical modules (PM-02) hold practical skills
 * (PM-02-PS01) with practical activities (PA0101, the first two digits name the skill) and their criteria. Workplace
 * modules (WM) are read like practical modules when present.
 *
 * The curriculum is read first. Module documents (learner guides, practicals) are read only for modules the curriculum
 * does not detail, which is how the Spatial Intelligence pack is laid out.
 */
final class ModulePackParser
{
    /** @var array<string, array<string, mixed>> */
    private array $modules = [];

    private ?string $module = null;

    /** @var array{0: string, 1: string, 2: string, 3?: array{0: string, 1: string}}|null [module, topic|skill, key, [field, code]] of the last item, for wrapped lines */
    private ?array $last = null;

    /**
     * @param  string  $curriculum  curriculum text (may be empty)
     * @param  array<string, list<string>>  $moduleTexts  module code (KM-01, PM-02) => texts of its documents
     * @return array{modules: list<array<string, mixed>>, purpose: string, occupations: list<string>, nqf_level: int|null, credits: int|null}
     */
    public function parse(string $curriculum, array $moduleTexts = []): array
    {
        $this->modules = [];
        $lines = self::lines($curriculum);
        $this->headers($lines);
        $this->walk($lines, null);
        foreach ($moduleTexts as $code => $texts) {
            $this->ensure($code);
            if ($this->detailed($code)) {
                continue;
            }
            foreach ($texts as $text) {
                $doc = self::lines($text);
                $this->headers($doc, $code);
                $this->title($code, $doc);
                $this->walk($doc, $code, only: $code);
            }
        }

        $out = [];
        uksort($this->modules, fn (string $a, string $b) => [self::rank($a), $a] <=> [self::rank($b), $b]);
        foreach ($this->modules as $m) {
            $m['topics'] = array_values($m['topics']);
            foreach ($m['skills'] as &$s) {
                ksort($s['activities']);
                $s['activities'] = array_values($s['activities']);
                $s['criteria'] = array_values($s['criteria']);
            }
            unset($s);
            foreach ($m['topics'] as &$t) {
                $t['elements'] = array_values($t['elements']);
                $t['criteria'] = array_values($t['criteria']);
            }
            unset($t);
            ksort($m['skills']);
            $m['skills'] = array_values($m['skills']);
            // U2-3: a code split across lines leaves its tail on the title (") 00Compliance with …").
            $m['title'] = trim((string) preg_replace('/^[^\pL]*?(?:\d{2})?(?=\pL)/u', '', $m['title']));
            $out[] = $m;
        }

        $level = self::level($lines);
        $credits = array_map(fn (array $m) => $m['credits'], $out);
        if ($out !== [] && ! in_array(null, $credits, true)) {
            $level['credits'] = array_sum($credits);
        }

        return ['modules' => $out, 'purpose' => self::purpose($lines), 'occupations' => self::occupations($lines)] + $level;
    }

    /** @return list<string> */
    public static function lines(string $text): array
    {
        $text = str_replace(["\u{00A0}", "\t", "\r", "\u{2022}", "\u{F0B7}", "\u{25CF}", '…'], [' ', ' ', '', ' ', ' ', ' ', '...'], $text);
        $raw = explode("\n", $text);
        // Running headers and footers repeat on every page; drop any line seen five times or more, and page numbers.
        $counts = array_count_values(array_map('trim', $raw));
        $out = [];
        foreach ($raw as $l) {
            $t = trim((string) preg_replace('/\s+/', ' ', $l));
            if ($t === '' || ($counts[trim($l)] ?? 0) >= 5 || preg_match('/^Page \d+ of \d+$|Page \d+ of \d+\s*$/', $t) === 1) {
                $out[] = '';

                continue;
            }
            $out[] = $t;
        }

        return $out;
    }

    /** @param list<string> $lines */
    private function headers(array $lines, ?string $only = null): void
    {
        foreach ($lines as $i => $l) {
            if (preg_match('/(\d{6}(?:-\d{3}-\d{2})?)-(KM|PM|WM)-(\d{2})\b/', $l) !== 1) {
                continue;
            }
            $joined = preg_match('/NQF\s+Level/i', $l) === 1 && preg_match('/Credits\s*\d/i', $l) === 1 ? $l : $l.' '.($lines[$i + 1] ?? '');
            $joined = (string) preg_replace('/\s*\.{4,}.*$/', '', $joined);
            if (preg_match('/(\d{6}(?:-\d{3}-\d{2})?)-(KM|PM|WM)-(\d{2}),?\s*(.+?),?\s*NQF\s+Level\s*(\d+)(?:,?\s*Credits\s*(\d+))?/i', $joined, $m) !== 1) {
                continue;
            }
            $code = "{$m[2]}-{$m[3]}";
            if ($only !== null && $code !== $only) {
                continue;
            }
            $this->ensure($code);
            $title = trim($m[4], ' ,.-');
            if (mb_strlen($title) > mb_strlen((string) $this->modules[$code]['title'])) {
                $this->modules[$code]['title'] = $title;
            }
            $this->modules[$code]['qcto_code'] ??= "{$m[1]}-{$code}";
            $this->modules[$code]['nqf_level'] ??= (int) $m[5];
            if (($m[6] ?? '') !== '') {
                $this->modules[$code]['credits'] ??= (int) $m[6];
            }
        }
    }

    /** @param list<string> $lines */
    private function walk(array $lines, ?string $start, ?string $only = null): void
    {
        $this->module = $start;
        $this->last = null;
        foreach ($lines as $l) {
            if ($l === '') {
                $this->last = null;

                continue;
            }
            // Topic: KM-03-KT01 : Making decisions in Python 30%  (or "(30%)")
            if (preg_match('/\b(KM-\d{2})-KT(\d{2})\s*:?\s*(.*?)\s*(?:\(?(\d{1,3})\s*%\)?)?\s*$/', $l, $m) === 1 && ($only === null || $only === $m[1])) {
                $this->module = $m[1];
                $this->ensure($m[1]);
                $title = trim((string) preg_replace('/\s*\.{4,}.*$/', '', $m[3]), ' :-');
                $topic = &$this->modules[$m[1]]['topics'][$m[2]];
                $topic ??= ['code' => "KT{$m[2]}", 'title' => '', 'weight' => null, 'elements' => [], 'criteria' => []];
                if (mb_strlen($title) > mb_strlen($topic['title'])) {
                    $topic['title'] = $title;
                }
                if (($m[4] ?? '') !== '' && $topic['weight'] === null) {
                    $topic['weight'] = (int) $m[4];
                }
                unset($topic);
                $this->last = [$m[1], 'topic', $m[2]];

                continue;
            }
            // Practical skill: PM-02-PS01 : Use strings
            if (preg_match('/\b((?:PM|WM)-\d{2})-PS(\d{2})\s*:?\s*(.+)$/', $l, $m) === 1 && ($only === null || $only === $m[1])) {
                $this->module = $m[1];
                $this->ensure($m[1]);
                $title = trim((string) preg_replace('/\s*\.{4,}.*$/', '', $m[3]), ' :-');
                $skill = &$this->modules[$m[1]]['skills'][$m[2]];
                $skill ??= ['code' => "PS{$m[2]}", 'title' => '', 'activities' => [], 'criteria' => []];
                if (mb_strlen($title) > mb_strlen($skill['title'])) {
                    $skill['title'] = $title;
                }
                unset($skill);
                $this->last = [$m[1], 'skill', $m[2]];

                continue;
            }
            // A module heading in a section: "1. 900221-000-00-PM-01, ..." moves the context.
            if (preg_match('/\d{6}-\d{3}-\d{2}-((?:KM|PM|WM)-\d{2})\b/', $l, $m) === 1 && ($only === null || $only === $m[1])) {
                $this->module = $m[1];
                $this->last = null;

                continue;
            }
            if ($this->module === null) {
                continue;
            }
            $mod = $this->module;
            $practical = ! str_starts_with($mod, 'KM');
            if (! $practical && preg_match('/^(?:\W|\d+[.)])*KT(\d{2})(\d{2})\b\s*[:.\-]?\s*(.+)$/', $l, $m) === 1) {
                $this->topicItem($mod, $m[1], 'elements', "KT{$m[1]}{$m[2]}", $m[3]);

                continue;
            }
            if ($practical && preg_match('/^(?:\W|\d+[.)])*(PA|PM)(\d{2})(\d{2})\b\s*[:.\-]?\s*(.+)$/', $l, $m) === 1) {
                // JavaScript PM-04 numbers its activities PM0101; the code is kept as written.
                $this->skillItem($mod, $m[2], 'activities', "{$m[1]}{$m[2]}{$m[3]}", $m[4]);

                continue;
            }
            if (preg_match('/^(?:\W|\d+[.)])*IAC(\d{2})(\d{2})\b\s*[:.\-]?\s*(.+)$/', $l, $m) === 1) {
                $practical
                    ? $this->skillItem($mod, $m[1], 'criteria', "IAC{$m[1]}{$m[2]}", $m[3])
                    : $this->topicItem($mod, $m[1], 'criteria', "IAC{$m[1]}{$m[2]}", $m[3]);

                continue;
            }
            // A wrapped line continues the item above it.
            if ($this->last !== null && ! isset($this->last[3]) && preg_match('/^[a-z(]/', $l) === 1) {
                [$lm, $kind, $key] = $this->last;
                $bucket = $kind === 'topic' ? 'topics' : 'skills';
                if (mb_strlen($this->modules[$lm][$bucket][$key]['title']) < 300) {
                    $this->modules[$lm][$bucket][$key]['title'] = trim($this->modules[$lm][$bucket][$key]['title'].' '.$l);
                }
            } elseif ($this->last !== null && isset($this->last[3]) && preg_match('/^[a-z(]/', $l) === 1) {
                [$lm, $kind, $key] = $this->last;
                $field = $this->last[3];
                $bucket = $kind === 'topic' ? 'topics' : 'skills';
                $item = &$this->modules[$lm][$bucket][$key][$field[0]][$field[1]];
                if (is_array($item) && mb_strlen($item['text']) < 600) {
                    $item['text'] = trim($item['text'].' '.$l);
                }
                unset($item);
            } elseif (preg_match('/^\d+(\.\d+)*\.?\s+[A-Z]/', $l) === 1) {
                $this->last = null; // a new numbered heading ends the wrap
            }
        }
    }

    private function topicItem(string $mod, string $topic, string $field, string $code, string $text): void
    {
        $t = &$this->modules[$mod]['topics'][$topic];
        $t ??= ['code' => "KT{$topic}", 'title' => '', 'weight' => null, 'elements' => [], 'criteria' => []];
        $this->put($t[$field], $code, $text);
        unset($t);
        $this->last = [$mod, 'topic', $topic, [$field, $code]];
    }

    private function skillItem(string $mod, string $skill, string $field, string $code, string $text): void
    {
        $s = &$this->modules[$mod]['skills'][$skill];
        $s ??= ['code' => "PS{$skill}", 'title' => '', 'activities' => [], 'criteria' => []];
        $this->put($s[$field], $code, $text);
        unset($s);
        $this->last = [$mod, 'skill', $skill, [$field, $code]];
    }

    /** @param array<string, array{code: string, text: string}> $bucket */
    private function put(array &$bucket, string $code, string $text): void
    {
        $text = trim((string) preg_replace(['/\s*\.{4,}.*$/', '/\s*\|.*$/', '/\)?:?$/'], '', $text));
        if ($text === '' || mb_strlen($text) < 3) {
            return;
        }
        if (! isset($bucket[$code]) || mb_strlen($text) > mb_strlen($bucket[$code]['text'])) {
            $bucket[$code] = ['code' => $code, 'text' => mb_substr($text, 0, 600)];
        }
    }

    private function ensure(string $code): void
    {
        $this->modules[$code] ??= ['code' => $code, 'qcto_code' => null, 'kind' => substr($code, 0, 2), 'title' => '', 'nqf_level' => null, 'credits' => null, 'topics' => [], 'skills' => []];
    }

    private function detailed(string $code): bool
    {
        $m = $this->modules[$code];

        return $m['topics'] !== [] || $m['skills'] !== [];
    }

    /**
     * A module document's own title, for modules the curriculum does not name: the first line after the module
     * code that reads like a title.
     *
     * @param  list<string>  $doc
     */
    private function title(string $code, array $doc): void
    {
        if ($this->modules[$code]['title'] !== '') {
            return;
        }
        foreach (array_slice($doc, 0, 120) as $i => $l) {
            if (preg_match('/\b'.preg_quote($code, '/').'\b[\s,:\-]*(.*)$/', $l, $m) === 1) {
                $candidate = trim($m[1], ' ,:-') ?: trim((string) ($doc[$i + 1] ?? ''));
                $candidate = trim((string) preg_replace('/,?\s*NQF.*$/i', '', $candidate));
                if (mb_strlen($candidate) >= 5 && mb_strlen($candidate) <= 140 && preg_match('/(KT|PS|PA|IAC)\d/', $candidate) !== 1) {
                    $this->modules[$code]['title'] = $candidate;

                    return;
                }
            }
        }
    }

    /** @param list<string> $lines */
    private static function purpose(array $lines): string
    {
        foreach ($lines as $i => $l) {
            if (preg_match('/^\d*\.?\s*(Skills Programme|Qualification|Programme) Purpose$/i', $l) !== 1) {
                continue;
            }
            $text = [];
            foreach (array_slice($lines, $i + 1, 15) as $next) {
                if ($next === '' && $text !== []) {
                    break;
                }
                if ($next !== '') {
                    $text[] = $next;
                }
            }
            if ($text !== []) {
                return mb_substr(implode(' ', $text), 0, 1500);
            }
        }

        return '';
    }

    /**
     * @param  list<string>  $lines
     * @return list<string>
     */
    private static function occupations(array $lines): array
    {
        foreach ($lines as $i => $l) {
            if (preg_match('/^\d*\.?\d*\s*Associated Occupations?$/i', $l) !== 1) {
                continue;
            }
            $out = [];
            foreach (array_slice($lines, $i + 1, 10) as $next) {
                if ($next === '' && $out !== []) {
                    break;
                }
                if ($next !== '' && preg_match('/^\d+(\.\d+)*\s/', $next) !== 1) {
                    $out[] = mb_substr(trim($next, ' -'), 0, 150);
                }
            }

            return array_slice($out, 0, 8);
        }

        return [];
    }

    /**
     * @param  list<string>  $lines
     * @return array{nqf_level: int|null, credits: int|null}
     */
    private static function level(array $lines): array
    {
        $head = implode(' ', array_slice(array_filter($lines), 0, 60));
        $nqf = preg_match('/NQF\s+Level\s*(\d+)/i', $head, $m) === 1 ? (int) $m[1] : null;
        $credits = preg_match('/Credits\s*:?\s*(\d{2,3})\b/i', $head, $c) === 1 ? (int) $c[1] : null;

        return ['nqf_level' => $nqf, 'credits' => $credits];
    }

    private static function rank(string $code): int
    {
        return ['KM' => 0, 'PM' => 1, 'WM' => 2][substr($code, 0, 2)] ?? 3;
    }
}
