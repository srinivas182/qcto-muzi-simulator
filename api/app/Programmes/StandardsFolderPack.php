<?php

declare(strict_types=1);

namespace App\Programmes;

use App\Models\Programme;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use Throwable;

/**
 * U2-3 (Srini, 15 Dec 2026): a legacy SAQA qualification sent as one folder per unit standard (Technical Support,
 * FETC: IT Technical Support, SAQA 78964): "SAQA - 14917/…Learner Guide.docx", facilitator guide, assessment guide,
 * workbook, summative assessment and memo, plus the provider's own formative and summative assessments named by the
 * unit standard ("14917 Formative Assessment.docx"). The curriculum outline lists the skills programmes in teaching
 * order, each with its unit standards (ID, title, fundamental/core/elective, credits).
 *
 * Each unit standard becomes a topic (duty area), in the outline's order; each SESSION of its learner guide (one per
 * specific outcome) becomes an outcome, with the session's learning outcomes as its criteria. Word for word, no AI.
 */
final class StandardsFolderPack
{
    private const ID = '\d{4,6}';

    /** The unit standard a document belongs to: its folder ("SAQA - 14917") or its own name ("14917 Formative…"). */
    public static function module(string $path): ?string
    {
        $parts = array_reverse(explode('/', $path));
        foreach ($parts as $i => $part) {
            if (preg_match('/^SAQA\s*-?\s*('.self::ID.')\b/i', trim($part), $m) === 1) {
                return 'US'.$m[1];
            }
            if ($i === 0 && preg_match('/^('.self::ID.')(?=[\s_\-–]|$)/', trim($part), $m) === 1) {
                return 'US'.$m[1];
            }
        }

        return null;
    }

    public static function kind(string $path): string
    {
        $n = strtolower(basename($path));

        return match (true) {
            str_contains($n, 'curriculum') => 'curriculum',
            str_contains($n, 'logbook') || str_contains($n, 'log book') => 'logbook',
            (bool) preg_match('/memo|memorandum|memoranda|memorundum/', $n) => 'memo',
            str_contains($n, 'formative') => 'formative',
            (bool) preg_match('/summative|assignment/', $n) => 'assessment',
            (bool) preg_match('/facilitator/', $n) => 'facilitator_guide',
            (bool) preg_match('/assess?e?ment guide|assesement guide/', $n) => 'assessor_guide',
            str_contains($n, 'workbook') || str_contains($n, 'work book') => 'workbook',
            (bool) preg_match('/(learner|leaner|lerner)\s*guide/', $n) => 'learner_guide',
            default => 'other',
        };
    }

    /**
     * This layout: a curriculum outline of skills programmes, and learner guides filed by unit standard.
     *
     * @param  list<array{name: string, text: string}>  $files
     */
    public static function detect(array $files): bool
    {
        $outline = false;
        $guides = 0;
        foreach ($files as $f) {
            $kind = self::kind($f['name']);
            if ($kind === 'curriculum' && preg_match('/SKILLS\s+PROGRAM/i', $f['text']) === 1) {
                $outline = true;
            }
            if ($kind === 'learner_guide' && self::module($f['name']) !== null) {
                $guides++;
            }
        }

        return $outline && $guides >= 3;
    }

    /**
     * The skills programmes and their unit standards, in teaching order. Reads antiword's table text ("|a|b|") and
     * plain paragraphs (one cell per line) alike.
     *
     * @return array{title: string, saqa_id: string|null, nqf_level: int|null, credits: int, programmes: list<array{number: int, title: string, standards: list<array{id: string, title: string, type: string, credits: int}>}>}
     */
    public function outline(string $text): array
    {
        $text = str_replace(["\r", "\f"], ['', "\n"], $text);
        $head = mb_substr($text, 0, 3000);
        $saqa = preg_match('/\bID\s*(\d{5,6})\b/', $head, $m) === 1 ? $m[1] : null;
        $level = preg_match('/LEVEL\s*(\d{1,2})/i', $head, $m) === 1 ? (int) $m[1] : null;
        $title = '';
        foreach (explode("\n", $head) as $line) {
            $line = trim(trim($line), '| ');
            if (preg_match('/CERTIFICATE/i', $line) === 1) {
                $title = Str::title(mb_strtolower((string) preg_replace('/\s+/', ' ', $line)));
                break;
            }
        }

        // catdoc keeps each table row on one line, cells split by tabs: "title<TAB>14917<TAB>C<TAB>7".
        if (preg_match('/\t'.self::ID.'\t[FCE]\t\d{1,2}/', $text) === 1) {
            return ['title' => $title, 'saqa_id' => $saqa, 'nqf_level' => $level] + self::tabbed($text);
        }

        $rows = [];
        foreach (explode("\n", $text) as $line) {
            $t = trim($line);
            if ($t === '') {
                continue;
            }
            $rows[] = str_starts_with($t, '|') ? array_map('trim', explode('|', trim($t, '|'))) : [$t];
        }

        $programmes = [];
        $cur = null;
        $nameNext = false;
        $last = null; // [programme index, standard index, title column] for wrapped titles
        $pending = []; // plain layout: lines since the last unit standard
        foreach ($rows as $cells) {
            $joined = implode(' ', array_filter($cells, fn ($c) => $c !== ''));
            if (preg_match('/^SKILLS\s+PROGRAM\s*(\d{1,2})\b/i', $joined, $m) === 1) {
                $programmes[] = ['number' => (int) $m[1], 'title' => '', 'standards' => []];
                $cur = count($programmes) - 1;
                $nameNext = true;
                $last = null;
                $pending = [];

                continue;
            }
            if ($cur === null) {
                continue;
            }
            if ($nameNext) {
                $programmes[$cur]['title'] = Str::title(mb_strtolower(trim($joined)));
                $nameNext = false;

                continue;
            }
            if (preg_match('/^(FINAL\s+INTE|DESIGN STRATEGY|POE BUI)/i', $joined) === 1) {
                $cur = null;

                continue;
            }
            if (count($cells) > 1) {
                $idAt = null;
                foreach ($cells as $i => $c) {
                    if (preg_match('/^'.self::ID.'$/', $c) === 1 && $i > 0) {
                        $idAt = $i;
                        break;
                    }
                }
                if ($idAt !== null) {
                    $type = strtoupper($cells[$idAt + 1] ?? '');
                    $credits = (int) ($cells[$idAt + 2] ?? 0);
                    $programmes[$cur]['standards'][] = ['id' => $cells[$idAt], 'title' => $cells[$idAt - 1], 'type' => in_array($type, ['F', 'C', 'E'], true) ? $type : 'C', 'credits' => $credits];
                    $last = [$cur, count($programmes[$cur]['standards']) - 1, $idAt - 1, $idAt];
                } elseif ($last !== null && $last[0] === $cur && ($cells[$last[3]] ?? '') === '' && ($cells[$last[2]] ?? '') !== '' && preg_match('/^(Practical|Work Place|Assessments)/i', $cells[0]) !== 1) {
                    $programmes[$cur]['standards'][$last[1]]['title'] .= ' '.$cells[$last[2]];
                } else {
                    $last = null;
                }

                continue;
            }
            // One cell per line: title, ID, F/C/E, credits.
            $line = $cells[0];
            if (preg_match('/^'.self::ID.'$/', $line) === 1 && $pending !== []) {
                $titleLine = (string) array_pop($pending);
                $programmes[$cur]['standards'][] = ['id' => $line, 'title' => $titleLine, 'type' => 'C', 'credits' => 0];
                $last = [$cur, count($programmes[$cur]['standards']) - 1, -1, -1];
                $pending = [];
            } elseif ($last !== null && $last[2] === -1 && preg_match('/^[FCE]$/', $line) === 1) {
                $programmes[$cur]['standards'][$last[1]]['type'] = $line;
            } elseif ($last !== null && $last[2] === -1 && preg_match('/^\d{1,2}$/', $line) === 1 && $programmes[$cur]['standards'][$last[1]]['credits'] === 0) {
                $programmes[$cur]['standards'][$last[1]]['credits'] = (int) $line;
            } else {
                $pending[] = $line;
                if (preg_match('/^\d{1,3}$/', $line) !== 1) {
                    $last = null;
                }
            }
        }
        foreach ($programmes as &$p) {
            foreach ($p['standards'] as &$s) {
                $s['title'] = UnitStandardParser::clean((string) preg_replace('/\s+/', ' ', $s['title']));
            }
        }
        unset($p, $s);
        $programmes = array_values(array_filter($programmes, fn ($p) => $p['standards'] !== []));
        $credits = array_sum(array_map(fn ($p) => array_sum(array_column($p['standards'], 'credits')), $programmes));

        return ['title' => $title, 'saqa_id' => $saqa, 'nqf_level' => $level, 'credits' => $credits, 'programmes' => $programmes];
    }

    /**
     * The outline as catdoc reads it: "SKILLS PROGRAM 4", its name on the next line, then rows of tab-separated cells.
     *
     * @return array{credits: int, programmes: list<array{number: int, title: string, standards: list<array{id: string, title: string, type: string, credits: int}>}>}
     */
    private static function tabbed(string $text): array
    {
        $lines = array_values(array_filter(array_map('trim', explode("\n", $text)), fn ($l) => $l !== ''));
        $programmes = [];
        $cur = null;
        foreach ($lines as $i => $line) {
            if (preg_match('/^SKILLS\s+PROGRAM\s*(\d{1,2})\s*$/i', $line, $m) === 1) {
                $programmes[] = ['number' => (int) $m[1], 'title' => Str::title(mb_strtolower(trim(explode("\t", $lines[$i + 1] ?? '')[0]))), 'standards' => []];
                $cur = count($programmes) - 1;

                continue;
            }
            if ($cur !== null && preg_match('/^FINAL\s+INTE/i', $line) === 1) {
                $cur = null;
            }
            if ($cur === null || preg_match('/(?:^|\t)([^\t]{6,})\t('.self::ID.')(?:\t([FCE]))?(?:\t(\d{1,2}))?(?:\t|$)/', $line, $m) !== 1) {
                continue;
            }
            // A row cut short ("…\t12154", then "5" on its own line): the credits follow.
            $credits = (int) ($m[4] ?? 0) ?: (preg_match('/^(\d{1,2})$/', $lines[$i + 1] ?? '', $c) === 1 ? (int) $c[1] : 0);
            $programmes[$cur]['standards'][] = ['id' => $m[2], 'title' => UnitStandardParser::clean((string) preg_replace('/\s+/', ' ', $m[1])), 'type' => ($m[3] ?? '') !== '' ? $m[3] : 'C', 'credits' => $credits];
        }
        $programmes = array_values(array_filter($programmes, fn ($p) => $p['standards'] !== []));

        return ['credits' => array_sum(array_map(fn ($p) => array_sum(array_column($p['standards'], 'credits')), $programmes)), 'programmes' => $programmes];
    }

    /** catdoc reads Word 97 tables row by row (antiword drops merged cells); antiword stays the fallback. */
    public static function docText(string $tmp): string
    {
        try {
            $r = Process::timeout(60)->run(['catdoc', '-w', '-d', 'utf-8', $tmp]);

            return $r->successful() ? ModulePack::utf8($r->output()) : '';
        } catch (Throwable) {
            return '';
        }
    }

    /**
     * A learner guide's sessions: one per specific outcome, each with its learning outcomes (the assessment criteria).
     *
     * @return list<array{title: string, criteria: list<string>}>
     */
    public function sessions(string $text): array
    {
        $lines = array_values(array_filter(array_map(fn ($l) => trim(trim((string) $l), "|-•o\t ·"), explode("\n", str_replace("\r", '', $text))), fn ($l) => $l !== ''));
        $out = [];
        $n = count($lines);
        for ($i = 0; $i < $n; $i++) {
            if (preg_match('/^SESSION\s*(\d{1,2})\s*[.:]?\s*(.*)$/i', $lines[$i], $m) !== 1) {
                continue;
            }
            $title = trim($m[2]);
            $j = $i + 1;
            if ($title === '' && $j < $n) {
                $title = $lines[$j];
                $j++;
            }
            $criteria = [];
            if ($j < $n && preg_match('/^Learning Outcomes?$/i', $lines[$j]) === 1) {
                for ($k = $j + 1; $k < $n && count($criteria) < 10; $k++) {
                    $c = (string) preg_replace('/^\d{1,2}[.)]\s*/', '', $lines[$k]);
                    // Criteria read as full sentences ("The explanation identifies …"); the teaching text starts after them.
                    if (mb_strlen($c) < 25 || preg_match('/^SESSION\b/i', $c) === 1) {
                        break;
                    }
                    // Criteria share their opening ("The explanation …", "Contribution(s) …"); the teaching text does not.
                    $stem = mb_strtolower(mb_substr($c, 0, 6));
                    if ($criteria !== [] && $stem !== mb_strtolower(mb_substr($criteria[0], 0, 6))) {
                        break;
                    }
                    $c = UnitStandardParser::clean(rtrim($c, ' .;:'));
                    if (! in_array($c, $criteria, true)) {
                        $criteria[] = $c;
                    }
                }
            }
            $title = UnitStandardParser::clean(rtrim($title, '. '));
            if ($title !== '' && mb_strlen($title) <= 300 && ! in_array($title, array_column($out, 'title'), true)) {
                $out[] = ['title' => Str::ucfirst(mb_strtolower($title) === $title || mb_strtoupper($title) !== $title ? $title : mb_strtolower($title)), 'criteria' => $criteria];
            }
        }

        return $out;
    }

    /**
     * The programme's next version from the pack, and what the import report shows.
     *
     * @param  list<array{name: string, module: string|null, kind: string, ext: string, tmp: string, text: string, sha: string, words: int}>  $files  labelled with this pack's modules and kinds
     * @param  list<string>  $unreadable
     * @return array{structure: array<string, mixed>, tree: array<string, mixed>}
     */
    public function build(Programme $programme, array $files, array $unreadable, string $zipName): array
    {
        $outlineText = '';
        foreach ($files as $f) {
            if ($f['kind'] === 'curriculum' && preg_match('/SKILLS\s+PROGRAM/i', $f['text']) === 1 && mb_strlen($f['text']) > mb_strlen($outlineText)) {
                $outlineText = $f['ext'] === 'doc' ? (self::docText($f['tmp']) ?: $f['text']) : $f['text'];
            }
        }
        $outline = $this->outline($outlineText);
        // The longest learner guide per unit standard (copies in other folders are shorter or the same).
        $guides = [];
        foreach ($files as $f) {
            if ($f['kind'] === 'learner_guide' && $f['module'] !== null && mb_strlen($f['text']) > mb_strlen($guides[$f['module']] ?? '')) {
                $guides[$f['module']] = $f['text'];
            }
        }

        $listed = [];
        foreach ($outline['programmes'] as $p) {
            foreach ($p['standards'] as $s) {
                $listed['US'.$s['id']] = true;
            }
        }
        // Unit standards with a learner guide but not in the outline (extra electives) come last.
        $extra = array_values(array_diff(array_keys($guides), array_keys($listed)));
        sort($extra);
        if ($extra !== []) {
            $outline['programmes'][] = ['number' => count($outline['programmes']) + 1, 'title' => 'More unit standards',
                'standards' => array_map(fn ($m) => ['id' => substr($m, 2), 'title' => self::guideTitle($guides[$m]) ?? 'Unit standard '.substr($m, 2), 'type' => 'E', 'credits' => 0], $extra)];
        }

        $areas = [];
        $confirm = [];
        $modules = [];
        $types = ['F' => 'fundamental', 'C' => 'core', 'E' => 'elective'];
        foreach ($outline['programmes'] as $p) {
            foreach ($p['standards'] as $s) {
                $mod = 'US'.$s['id'];
                $sessions = isset($guides[$mod]) ? $this->sessions($guides[$mod]) : [];
                $about = "US {$s['id']}: {$s['title']}, ".$types[$s['type']].($s['credits'] > 0 ? ", {$s['credits']} credits" : '');
                $outcomes = [];
                foreach ($sessions as $i => $session) {
                    $criteria = $session['criteria'] === [] ? '' : ' Criteria: '.implode('; ', $session['criteria']).'.';
                    $outcomes[] = ['code' => "{$programme->prefix}-{$mod}-SO".($i + 1), 'statement' => Str::limit("{$session['title']}.{$criteria} ({$about})", 2000, ''),
                        'plain_words' => Str::limit($session['title'], 250, '')];
                }
                if ($outcomes === []) {
                    $outcomes[] = ['code' => "{$programme->prefix}-{$mod}", 'statement' => Str::limit($about, 2000, ''), 'plain_words' => Str::limit($s['title'], 250, '')];
                    $confirm[] = isset($guides[$mod]) ? "US {$s['id']}: no sessions could be read from the learner guide; one outcome for the whole unit standard."
                        : "US {$s['id']} {$s['title']}: no learner guide in the pack.";
                }
                $has = fn (string $kind) => array_filter($files, fn ($f) => $f['module'] === $mod && $f['kind'] === $kind) !== [];
                $evidence = [['description' => "US {$s['id']} {$s['title']}: summative assessment, marked against the memorandum", 'type' => 'record']];
                if ($has('formative')) {
                    $evidence[] = ['description' => "US {$s['id']}: formative assessment", 'type' => 'record'];
                }
                $areas[] = ['title' => Str::limit("US {$s['id']} {$s['title']}", 200, ''), 'credits' => $s['credits'] ?: null, 'outcomes' => $outcomes, 'evidence' => $evidence];
                $modules[] = ['code' => $mod, 'title' => $s['title'], 'credits' => $s['credits'], 'programme' => $p['title'], 'type' => $s['type'], 'sessions' => count($sessions)];
            }
        }
        foreach ($unreadable as $name) {
            $confirm[] = 'Could not read '.basename($name).'.';
        }
        if ($outline['saqa_id'] !== null) {
            $confirm[] = "Confirm the enrolment and achievement dates for SAQA {$outline['saqa_id']} with the SETA: it is a legacy qualification.";
        }
        $title = $outline['title'] !== '' ? $outline['title'] : $programme->title;
        $summary = "{$title} (SAQA {$outline['saqa_id']}, NQF {$outline['nqf_level']}, {$outline['credits']} credits): "
            .count($outline['programmes']).' skills programmes and '.count($modules).' unit standards.';

        return ['tree' => ['saqa_id' => $outline['saqa_id'], 'credits' => $outline['credits'], 'modules' => $modules, 'programmes' => $outline['programmes']], 'structure' => [
            'summary' => Str::limit($summary, 1000, ''),
            'purpose' => '',
            'occupations' => [],
            'qualifications' => [['kind' => 'FETC', 'title' => Str::limit($title, 200, ''), 'saqa_id' => $outline['saqa_id'],
                'nqf_level' => $outline['nqf_level'], 'credits' => $outline['credits'] ?: null, 'source_text' => 'From the module pack '.Str::limit($zipName, 120, '')]],
            'duty_areas' => $areas,
            'to_confirm' => array_slice(array_values(array_unique($confirm)), 0, 50),
            'file' => Str::limit($zipName, 200, ''),
            'pack' => ['kind' => 'unit_standard_folders', 'saqa_id' => $outline['saqa_id'], 'programmes' => $outline['programmes']],
        ]];
    }

    /** "Unit Standard Title: …" near the top of a learner guide, when the outline doesn't list the unit standard. */
    private static function guideTitle(string $text): ?string
    {
        $head = mb_substr($text, 0, 4000);
        if (preg_match('/SAQA\s*:\s*\d{4,6}[ \t]*\n\s*([^\n]{8,160})/i', $head, $m) === 1 || preg_match('/Unit\s*Standard\s*Title\s*[:\-]\s*(.{8,160})/i', $head, $m) === 1) {
            $t = UnitStandardParser::clean(trim($m[1]));

            return mb_strtoupper($t) === $t ? Str::ucfirst(mb_strtolower($t)) : $t;
        }

        return null;
    }
}
