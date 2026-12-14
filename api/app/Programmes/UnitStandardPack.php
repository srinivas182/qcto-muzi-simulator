<?php

declare(strict_types=1);

namespace App\Programmes;

use App\Models\Programme;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use Throwable;

/**
 * SS-1 (Srini, 14 Dec 2026): a module pack for a legacy SAQA qualification built on unit standards (Systems Support,
 * SAQA 48573: "build with this, as it's the current material"). Each module folder holds a learner guide (LG), a
 * moderation guide (MG), an assessor guide (AG), the learner's portfolio of evidence (POE) and the integrated
 * summative assessment. Modules become duty areas, each unit standard's learning outcomes become outcomes
 * (SS-M05-114075-LO2), and every document is kept as source material. Read word for word, no AI.
 */
final class UnitStandardPack
{
    public function __construct(private readonly UnitStandardParser $parser) {}

    /** "SS_LG Module 5 …" or a "Module 5" folder: M05. The file's own name wins over its folder (misfiled copies). */
    public static function module(string $path): ?string
    {
        $parts = array_reverse(explode('/', $path));
        foreach ($parts as $part) {
            if (preg_match('/(?:^|[^a-z])Module\s*(\d{1,2})\b/i', $part, $m) === 1) {
                return 'M'.str_pad($m[1], 2, '0', STR_PAD_LEFT);
            }
        }

        return null;
    }

    public static function kind(string $path): string
    {
        $n = strtolower(basename($path));

        return match (true) {
            preg_match('/(^|[_ ])lg[_ ]/', $n) === 1 || str_contains($n, 'learner guide') => 'learner_guide',
            preg_match('/(^|[_ ])mg[_ ]/', $n) === 1 || str_contains($n, 'moderation guide') => 'moderation_guide',
            preg_match('/(^|[_ ])ag[_ ]/', $n) === 1 || str_contains($n, 'assessor guide') => 'assessor_guide',
            preg_match('/(^|[_ ])poe[_ ]/', $n) === 1 => 'poe',
            str_contains($n, 'observation checklist') => 'practical_assessment',
            str_contains($n, 'summative') || str_contains($n, 'assesment templates') || str_contains($n, 'assessment templates') => 'assessment',
            str_contains($n, 'curriculum') => 'curriculum',
            default => 'other',
        };
    }

    /**
     * A unit-standard pack: its learner guides open with a "Unit Standards" table and an "Alignment Matrix".
     *
     * @param  list<array{name: string, text: string}>  $files
     */
    public static function detect(array $files): bool
    {
        foreach ($files as $f) {
            if (self::kind($f['name']) === 'learner_guide' && preg_match('/^\s*Unit Standards\s*$/m', $f['text']) === 1 && str_contains($f['text'], 'Total Credits')) {
                return true;
            }
        }

        return false;
    }

    /**
     * The programme's next version from the pack, and what the import report shows.
     *
     * @param  list<array{name: string, module: string|null, kind: string, ext: string, tmp: string, text: string, sha: string, words: int}>  $files  re-labelled with this pack's modules and kinds
     * @param  list<string>  $unreadable
     * @return array{structure: array<string, mixed>, tree: array<string, mixed>}
     */
    public function build(Programme $programme, array $files, array $unreadable, string $zipName): array
    {
        $guides = [];
        foreach ($files as $f) {
            if ($f['kind'] === 'learner_guide' && $f['module'] !== null) {
                $guides[(int) substr($f['module'], 1)] = ['text' => $f['text'], 'bbox' => $f['ext'] === 'pdf' ? self::bbox($f['tmp']) : null];
            }
        }
        $tree = $this->parser->parse($guides);
        $areas = [];
        $confirm = [];
        $seen = [];
        foreach ($tree['modules'] as $m) {
            $mod = 'M'.str_pad((string) $m['number'], 2, '0', STR_PAD_LEFT);
            $outcomes = [];
            $evidence = [];
            foreach ($m['standards'] as $s) {
                $us = explode('/', $s['id'])[0];
                $about = "US {$s['id']}: {$s['title']}, NQF {$s['nqf_level']}, {$s['credits']} credits";
                foreach ($s['outcomes'] as $i => $o) {
                    $outcomes[] = ['code' => "{$programme->prefix}-{$mod}-{$us}-LO".($i + 1), 'statement' => Str::limit("{$o} ({$about})", 2000, ''), 'plain_words' => Str::limit($o, 250, '')];
                }
                if ($s['outcomes'] === []) {
                    $outcomes[] = ['code' => "{$programme->prefix}-{$mod}-{$us}", 'statement' => $about, 'plain_words' => Str::limit($s['title'], 250, '')];
                    $confirm[] = "{$mod} US {$s['id']}: no learning outcomes could be read from the alignment matrix.";
                }
                $evidence[] = ['description' => "US {$s['id']} {$s['title']}: the module's integrated summative assessment, marked against the assessor guide, with the learner's POE", 'type' => 'record'];
                $key = implode('|', $s['outcomes']);
                if ($s['outcomes'] !== [] && isset($seen[$key])) {
                    $confirm[] = "US {$s['id']}'s learning outcomes in the learner guide repeat US {$seen[$key]}'s word for word: please confirm them.";
                }
                $seen[$key] ??= $s['id'];
            }
            $has = array_filter($files, fn ($f) => $f['module'] === $mod && $f['kind'] === 'practical_assessment');
            $has !== [] && $evidence[] = ['description' => "{$mod} integrated summative assessment observation checklist", 'type' => 'observation'];
            $areas[] = ['title' => Str::limit("{$mod} {$m['title']}", 200, ''), 'credits' => $m['credits'], 'outcomes' => $outcomes, 'evidence' => $evidence];
            foreach (['learner_guide', 'assessor_guide', 'poe'] as $kind) {
                if (array_filter($files, fn ($f) => $f['module'] === $mod && $f['kind'] === $kind) === []) {
                    $confirm[] = "{$mod} {$m['title']}: no ".str_replace('_', ' ', $kind === 'poe' ? 'portfolio of evidence (POE)' : $kind).' in the pack.';
                }
            }
        }
        foreach ($unreadable as $name) {
            $confirm[] = 'Could not read '.basename($name).(str_ends_with(strtolower($name), '.doc') ? ' (old Word format: please send it as .docx).' : '.');
        }
        if ($tree['saqa_id'] !== null) {
            $confirm[] = "Confirm the enrolment and achievement dates for SAQA {$tree['saqa_id']} with the SETA: it is a legacy qualification.";
        }
        $title = preg_replace('/^NC\s+/', 'National Certificate: ', (string) preg_replace('/\s*NQF\s*Level\s*\d+\s*$/i', '', $tree['title'])) ?: $programme->title;
        $summary = "{$title} (SAQA {$tree['saqa_id']}, NQF {$tree['nqf_level']}, {$tree['credits']} credits): ".count($tree['modules']).' modules and '
            .array_sum(array_map(fn ($m) => count($m['standards']), $tree['modules'])).' unit standards.';

        return ['tree' => $tree, 'structure' => [
            'summary' => Str::limit($summary, 1000, ''),
            'purpose' => '',
            'occupations' => [],
            'qualifications' => [['kind' => 'national certificate', 'title' => Str::limit($title, 200, ''), 'saqa_id' => $tree['saqa_id'],
                'nqf_level' => $tree['nqf_level'], 'credits' => $tree['credits'] ?: null, 'source_text' => 'From the module pack '.Str::limit($zipName, 120, '')]],
            'duty_areas' => $areas,
            'to_confirm' => array_slice(array_values(array_unique($confirm)), 0, 50),
            'file' => Str::limit($zipName, 200, ''),
            'pack' => ['kind' => 'unit_standards'] + $tree,
        ]];
    }

    /** The first pages' word positions, where the unit standards and the alignment matrix are. */
    private static function bbox(string $tmp): ?string
    {
        try {
            $r = Process::timeout(60)->run(['pdftotext', '-bbox-layout', '-enc', 'UTF-8', '-l', '8', $tmp, '-']);

            return $r->successful() ? $r->output() : null;
        } catch (Throwable) {
            return null;
        }
    }
}
