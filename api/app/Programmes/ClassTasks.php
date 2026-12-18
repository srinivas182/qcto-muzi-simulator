<?php

declare(strict_types=1);

namespace App\Programmes;

use App\Ai\Claude;
use App\Models\ClassTask;
use App\Models\Programme;
use App\Models\ProgrammeSource;
use App\Models\ProgrammeVersion;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * U6-1 (Srini, 18 Dec 2026): "the simulator should have what they learnt in class". For one outcome, the tasks the
 * learners actually do in class, read from the programme's practicals, workbooks and guides (SourceExcerpts finds the
 * pages): what they do, the steps as taught, where it is in the material ("Workbook 3, activity 2"), what kind of
 * job it is (a bench or desk job, a conversation, network troubleshooting, building a network, fixing a Windows PC,
 * code) and how a real workplace makes it tougher. Simulators, workbench tasks and quizzes are built from these.
 *
 * Kept per programme and outcome, so it is read once and reused. HQ content only: the AI sees the provider's
 * material and the outcome, never learner data.
 */
final class ClassTasks
{
    public const KINDS = ['bench', 'desk', 'talk', 'network', 'network-build', 'windows', 'code', 'other'];

    /** The material a class task comes from: what is practised, and the guide that teaches it. */
    public const SOURCE_KINDS = ['practical', 'workbook', 'learner_guide', 'facilitator_guide', 'practical_assessment'];

    public const MAX_TASKS = 4;

    public function __construct(private readonly Claude $ai, private readonly SourceExcerpts $excerpts) {}

    /** Whether the programme has any material of its own (a module pack); without it, jobs are made from the outcome. */
    public static function hasMaterial(string $programmeId): bool
    {
        return ProgrammeSource::query()->where('programme_id', $programmeId)->whereIn('kind', self::SOURCE_KINDS)->exists();
    }

    /**
     * The outcome's class tasks, read once and kept.
     *
     * @return array{tasks: list<array{title: string, what: string, steps: list<string>, source: array{file: string, where: string}, kind: string, tough: string}>, reason: string|null, excerpts: list<array{filename: string, kind: string, module: string|null, text: string}>}
     */
    public function for(Programme $programme, string $outcome, bool $fresh = false): array
    {
        $version = $programme->published()->first();
        $o = $version instanceof ProgrammeVersion
            ? DB::table('outcomes')->where('programme_version_id', $version->id)->where('code', $outcome)->first(['code', 'statement', 'plain_words'])
            : null;
        if ($o === null) {
            throw ValidationException::withMessages(['outcome' => "{$outcome} is not in the published curriculum."]);
        }
        $excerpts = $this->excerpts->for($programme->id, [['code' => $o->code, 'statement' => $o->statement]], self::SOURCE_KINDS, 2500);
        $kept = ClassTask::query()->where('programme_id', $programme->id)->where('outcome_code', $outcome)->first();
        if ($kept instanceof ClassTask && ! $fresh) {
            return ['tasks' => self::clean($kept->tasks, $kept->sources), 'reason' => $kept->reason, 'excerpts' => $excerpts];
        }
        $files = array_values(array_unique(array_column($excerpts, 'filename')));
        if ($excerpts === []) {
            $reason = 'No practical, workbook or guide pages were found for this outcome. Add the material (Pack check), or make the job by hand.';
            $this->keep($programme, $outcome, [], [], $reason);

            return ['tasks' => [], 'reason' => $reason, 'excerpts' => []];
        }
        try {
            $data = $this->ai->json(
                'You read South African QCTO training material and list what learners actually DO in class. Only tasks the material describes; never invent '
                .'tasks, laws or standards. Plain words.',
                "Programme: {$programme->title}\nOutcome {$o->code}: {$o->statement}".($o->plain_words ? " (in plain words: {$o->plain_words})" : '')
                ."\n\nThe training provider's material for this outcome:\n"
                .implode("\n", array_map(fn ($e) => "--- From {$e['filename']} ---\n{$e['text']}", $excerpts))
                ."\n\nList up to ".self::MAX_TASKS.' hands-on tasks or activities from this material that practise the outcome: practicals and workbook activities '
                .'first, then procedures the guide teaches step by step. For each: "title" (short), "what" (what the learner does, one or two sentences), '
                .'"steps" (the steps as the material teaches them, 3 to 8 short lines, in order), "source" {"file": one of the file names above exactly, '
                .'"where": the activity, section or page as the material names it, e.g. "Activity 2.3" or "Practical 4"}, "kind" (one of: '
                .implode(', ', self::KINDS).'; bench = hands-on with tools and parts, desk = at a computer or paperwork, talk = with a customer or colleague, '
                .'network = troubleshooting a PC\'s connection at the command prompt, network-build = setting up switches, cables and IP addresses for an office, '
                .'windows = fixing a Windows PC, code = writing or fixing a program), and "tough" (one sentence: how a real workplace makes this harder, e.g. a '
                .'second fault, an impatient customer, a safety hazard, a deadline). '
                .'Return {"tasks":[...]}. Return {"tasks":[]} if the material has no hands-on task for this outcome.',
                3000,
            );
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['ai' => $e->getMessage()]);
        }
        $tasks = self::clean((array) ($data['tasks'] ?? []), $files);
        $reason = $tasks === [] ? 'The material for this outcome has no hands-on task the AI could find. Check the practicals in the Pack check, or make the job by hand.' : null;
        $this->keep($programme, $outcome, $tasks, $files, $reason);

        return ['tasks' => $tasks, 'reason' => $reason, 'excerpts' => $excerpts];
    }

    /**
     * Only tasks that name a document they were read from; everything trimmed to size.
     *
     * @param  array<mixed>  $raw
     * @param  list<string>  $files
     * @return list<array{title: string, what: string, steps: list<string>, source: array{file: string, where: string}, kind: string, tough: string}>
     */
    public static function clean(array $raw, array $files): array
    {
        $out = [];
        foreach (array_slice(array_values($raw), 0, self::MAX_TASKS) as $t) {
            if (! is_array($t)) {
                continue;
            }
            $s = fn (mixed $v, int $max) => mb_substr(trim((string) (is_scalar($v) ? $v : '')), 0, $max);
            $file = $s($t['source']['file'] ?? null, 255);
            $title = $s($t['title'] ?? null, 120);
            $steps = array_values(array_filter(array_map(fn ($x) => $s($x, 200), array_slice((array) ($t['steps'] ?? []), 0, 8)), fn ($x) => $x !== ''));
            // No named source page, no task: everything learners practise must come from their own material.
            if ($title === '' || ! in_array($file, $files, true) || count($steps) < 2) {
                continue;
            }
            $out[] = [
                'title' => $title, 'what' => $s($t['what'] ?? null, 600), 'steps' => $steps,
                'source' => ['file' => $file, 'where' => $s($t['source']['where'] ?? null, 80)],
                'kind' => in_array($t['kind'] ?? null, self::KINDS, true) ? (string) $t['kind'] : 'other',
                'tough' => $s($t['tough'] ?? null, 300),
            ];
        }

        return $out;
    }

    /**
     * "Workbook 3 · Activity 2.3": how a job names where it came from.
     *
     * @param  array<string, mixed>  $source
     */
    public static function label(array $source): string
    {
        $file = preg_replace('/\.(docx?|pdf|txt|md)$/i', '', (string) ($source['file'] ?? '')) ?? '';

        return trim($file.(($source['where'] ?? '') !== '' ? ' · '.$source['where'] : ''));
    }

    /**
     * @param  list<array<string, mixed>>  $tasks
     * @param  list<string>  $files
     */
    private function keep(Programme $programme, string $outcome, array $tasks, array $files, ?string $reason): void
    {
        ClassTask::query()->updateOrCreate(['programme_id' => $programme->id, 'outcome_code' => $outcome], ['tasks' => $tasks, 'sources' => $files, 'reason' => $reason]);
    }
}
