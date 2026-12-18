<?php

declare(strict_types=1);

namespace App\Programmes;

use App\Models\ProgrammeSource;
use Illuminate\Support\Str;

/**
 * SS-2 (14 Dec 2026): the passages of a programme's own material (its module pack, kept by P1b and SS-1) that teach
 * the given outcomes, so AI drafts of lessons and questions follow the provider's guides, and HQ sees where each
 * outcome is taught. Read word for word: paragraphs of the outcome's module, ranked by the outcome's own words, with
 * extra weight where the unit standard's ID or the QCTO topic code is named. HQ content only: no learner data.
 */
final class SourceExcerpts
{
    public const LESSON_KINDS = ['learner_guide', 'workbook', 'facilitator_guide', 'practical'];

    public const QUESTION_KINDS = ['learner_guide', 'assessor_guide', 'memo', 'assessment', 'workbook'];

    private const STOP = ['that', 'this', 'with', 'from', 'they', 'their', 'there', 'which', 'when', 'what', 'will', 'into', 'about', 'have', 'been',
        'each', 'such', 'other', 'than', 'then', 'them', 'these', 'those', 'also', 'must', 'should', 'using', 'used', 'able', 'given', 'according',
        'demonstrate', 'understanding', 'explain', 'describe', 'identify', 'credits', 'level', 'learner', 'learners'];

    /**
     * Where an outcome code points in a pack: its module, and the IDs or codes the guides name it by.
     *
     * @return array{module: string|null, anchors: list<string>}
     */
    public static function locate(string $code): array
    {
        if (preg_match('/^[A-Z]+-M(\d{2})-(\d{4,6})(?:-LO\d+)?$/', $code, $m) === 1) {
            return ['module' => "M{$m[1]}", 'anchors' => [$m[2]]];
        }
        if (preg_match('/^[A-Z]+-(KM|PM|WM)(\d{2})-([A-Z]{2}\d{2,4})/', $code, $m) === 1) {
            return ['module' => "{$m[1]}-{$m[2]}", 'anchors' => [$m[3]]];
        }
        // 18 Dec 2026: a pack with one folder per unit standard (StandardsFolderPack): TS-US119472-SO1, its documents
        // filed under the module US119472.
        if (preg_match('/^[A-Z]+-US(\d{4,6})(?:-SO\d+)?$/', $code, $m) === 1) {
            return ['module' => "US{$m[1]}", 'anchors' => [$m[1]]];
        }

        return ['module' => null, 'anchors' => []];
    }

    /**
     * The best passages for these outcomes, in the order they appear in each document, within a word budget.
     *
     * @param  iterable<object{code: string, statement: string}|array{code: string, statement: string}>  $outcomes
     * @param  list<string>  $kinds
     * @return list<array{filename: string, kind: string, module: string|null, text: string}>
     */
    public function for(string $programmeId, iterable $outcomes, array $kinds, int $budget = 1800): array
    {
        $modules = [];
        $anchors = [];
        $words = [];
        foreach ($outcomes as $o) {
            $o = (array) $o;
            $where = self::locate((string) $o['code']);
            $where['module'] !== null && $modules[] = $where['module'];
            $anchors = [...$anchors, ...$where['anchors']];
            // The outcome's own words count double; its unit standard's title (in brackets) once.
            $statement = (string) $o['statement'];
            $own = explode(' (US ', $statement, 2)[0];
            $words = [...$words, ...self::tokens($own), ...self::tokens($own), ...self::tokens($statement)];
        }
        if ($words === []) {
            return [];
        }
        $words = array_map(fn ($n) => min(3, $n), array_count_values($words));
        $sources = ProgrammeSource::query()->where('programme_id', $programmeId)->whereIn('kind', $kinds)
            ->when($modules !== [], fn ($q) => $q->whereIn('module', array_unique($modules)))->get(['id', 'filename', 'kind', 'module', 'text']);
        $scored = [];
        foreach ($sources as $s) {
            $section = null;
            foreach (self::paragraphs((string) $s->text) as $i => $p) {
                // Tables of unit standards or codes (the alignment matrix, the contents) teach nothing on their own.
                preg_match_all('/\b(?:\d{4,6}|[A-Z]{2}\d{2,4})\b/', $p, $ids);
                if (count(array_unique($ids[0])) >= 3 || preg_match('/Alignment Matrix|Learning Outcome (?:Chapter|Section)|ID Title NQF/', $p) === 1) {
                    continue;
                }
                // "Chapter 1 – Unit Standard 114075" or "KT01 …": the paragraphs after it are that section.
                if (preg_match('/\b(?:Unit Standard|US)\s*(\d{4,6})\b/', $p, $h) === 1 || preg_match('/^((?:KT|PA|SA|WA)\d{2,4})\b/', $p, $h) === 1) {
                    $section = $h[1];
                }
                $hits = 0;
                foreach (array_unique(self::tokens($p)) as $t) {
                    $hits += $words[$t] ?? 0;
                }
                $hits += $section !== null && in_array($section, $anchors, true) ? 4 : 0;
                // Guides teach; assessor guides and memos hold the answers: both count, the guide a little more.
                $hits > 3 && $scored[] = ['source' => $s, 'i' => $i, 'text' => $p, 'score' => $hits + ($s->kind === 'learner_guide' ? 1 : 0)];
            }
        }
        usort($scored, fn ($a, $b) => $b['score'] <=> $a['score']);
        $picked = [];
        $used = 0;
        foreach ($scored as $p) {
            $n = str_word_count($p['text']);
            if ($used + $n > $budget) {
                continue;
            }
            $picked[] = $p;
            $used += $n;
        }
        usort($picked, fn ($a, $b) => [$a['source']->filename, $a['i']] <=> [$b['source']->filename, $b['i']]);
        $out = [];
        foreach ($picked as $p) {
            $last = array_key_last($out);
            if ($last !== null && $out[$last]['filename'] === $p['source']->filename) {
                $out[$last]['text'] .= "\n\n".$p['text'];
            } else {
                $out[] = ['filename' => (string) $p['source']->filename, 'kind' => (string) $p['source']->kind, 'module' => $p['source']->module, 'text' => $p['text']];
            }
        }

        return $out;
    }

    /**
     * The material as a prompt section for the AI, or '' when the programme has none for these outcomes.
     *
     * @param  list<array{filename: string, kind: string, module: string|null, text: string}>  $excerpts
     */
    public static function prompt(array $excerpts): string
    {
        if ($excerpts === []) {
            return '';
        }

        return "\n\nThe training provider's own material for these outcomes follows. Base facts, terms, steps and examples on it, never contradict it, "
            ."and write in your own words (no long copied passages):\n"
            .implode("\n", array_map(fn ($e) => "--- From {$e['filename']}".(in_array($e['kind'], ['memo', 'assessment'], true) ? ' (the summative assessment and its answers)' : '')." ---\n{$e['text']}", $excerpts));
    }

    /** U6-3: what the AI must add to every question, so it names the page it tests. */
    public const CITE = ' Every question names where it comes from: "source":{"file":"one of the file names above, exactly","where":"the section, activity, '
        .'question number or page, as the material names it"}. Start with the questions of the summative assessment and its memo for these outcomes '
        .'(the same question, with the memo\'s answer), then add questions on what the guide and workbook teach. Never ask about something the material does not cover.';

    /**
     * U6-3: a question's or block's "where it comes from", kept only when it names one of the documents given to the AI.
     *
     * @param  list<string>|null  $files  the documents the AI was given; null keeps any well-formed reference (editing)
     * @return array{file: string, where: string}|null
     */
    public static function ref(mixed $ref, ?array $files = null): ?array
    {
        if (! is_array($ref)) {
            return null;
        }
        $file = mb_substr(trim((string) (is_scalar($ref['file'] ?? null) ? $ref['file'] : '')), 0, 255);
        if ($file === '' || ($files !== null && ! in_array($file, $files, true))) {
            return null;
        }

        return ['file' => $file, 'where' => mb_substr(trim((string) (is_scalar($ref['where'] ?? null) ? $ref['where'] : '')), 0, 80)];
    }

    /**
     * A document's paragraphs, without page headers and footers, contents lines or very short lines.
     *
     * @return list<string>
     */
    public static function paragraphs(string $text): array
    {
        $out = [];
        foreach (preg_split('/\n\s*\n/', str_replace(["\r", "\f"], ['', "\n"], $text)) ?: [] as $block) {
            $lines = array_filter(array_map('trim', explode("\n", $block)), fn ($l) => $l !== '' && ! str_contains($l, '|') && preg_match('/\.{5,}/', $l) !== 1);
            $p = trim((string) preg_replace('/\s+/u', ' ', implode(' ', $lines)));
            str_word_count($p) >= 12 && $out[] = Str::limit($p, 1500, '…');
        }

        return $out;
    }

    /** @return list<string> */
    private static function tokens(string $s): array
    {
        $words = preg_split('/[^a-z0-9]+/', mb_strtolower($s)) ?: [];

        return array_values(array_filter($words, fn ($w) => mb_strlen($w) >= 4 && ! in_array($w, self::STOP, true) && ! ctype_digit($w)));
    }
}
