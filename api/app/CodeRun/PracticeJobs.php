<?php

declare(strict_types=1);

namespace App\CodeRun;

use App\Ai\Claude;
use App\Jobs\TopUpPracticeJobs;
use App\Learning\ScenarioContent;
use App\Models\Activity;
use App\Models\Attempt;
use App\Models\Enrolment;
use App\Models\PracticeJob;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

/**
 * P2d: AI fresh practice for coding jobs. The AI writes a new job like a published one, aimed at the mistakes a
 * learner keeps making; the code runner then proves it (it works out every expected value from the solution, the
 * solution passes every check and the starting code fails one). Only proven jobs are kept and served.
 *
 * POPIA: the AI gets the published job's own text, its language and outcome, and mistake *types*. Never a name, a
 * learner's code, or anything about the provider.
 */
final class PracticeJobs
{
    /** Jobs kept per source job; past this, learners are served from the pool only. */
    public const POOL_MAX = 40;

    /** Below this many live jobs, a top-up is queued after serving. */
    public const POOL_MIN = 6;

    /** The coach's mistake types, in plain words for the AI (web/src/sim/workbench/coach.ts). */
    public const TAGS = [
        'javascript' => [
            'syntax' => 'syntax errors (missing brackets or quotes)', 'endless-loop' => 'loops that never end',
            'not-defined' => 'using a name that was never declared', 'not-a-function' => 'calling something that is not a function',
            'no-return' => 'forgetting to return the result', 'text-not-number' => 'returning text where a number is needed',
            'joined-text' => '"+" joining text instead of adding numbers', 'nan' => 'NaN from maths on text or undefined',
            'assign-in-if' => '"=" instead of "===" in a condition', 'loose-equals' => '"==" instead of "==="',
            'off-by-one' => 'off-by-one loop bounds', 'wrong-value' => 'right shape, wrong value (logic)',
        ],
        'python' => [
            'py-syntax' => 'syntax errors (missing colons or brackets)', 'py-indent' => 'indentation errors',
            'py-assign-in-if' => '"=" instead of "==" in a condition', 'endless-loop' => 'loops that never end',
            'py-not-defined' => 'using a name that was never defined', 'py-no-return' => 'forgetting to return (None comes back)',
            'py-str-int' => 'adding text and numbers', 'py-text-not-number' => 'returning text where a number is needed',
            'py-range' => 'off-by-one with range()', 'py-int-div' => '"//" where "/" is needed, or the reverse',
            'py-mutate-loop' => 'changing a list while looping over it', 'py-key' => 'a missing dictionary key',
            'wrong-value' => 'right shape, wrong value (logic)',
        ],
        'cpp' => [
            'cpp-semicolon' => 'missing semicolons', 'cpp-undeclared' => 'using a name that was never declared',
            'cpp-types' => 'mixing types (string and int)', 'cpp-compile' => 'other compile errors',
            'cpp-check-name' => 'a function name or signature that does not match the task', 'endless-loop' => 'loops that never end',
            'cpp-crash' => 'crashes (out-of-range index)', 'cpp-int-div' => 'integer division where a decimal is needed',
            'cpp-assign-in-if' => '"=" instead of "==" in a condition', 'cpp-off-by-one' => 'off-by-one loop bounds',
            'cpp-divide-zero' => 'dividing by zero', 'wrong-value' => 'right shape, wrong value (logic)',
        ],
    ];

    public function __construct(private readonly Claude $ai, private readonly CodeRunner $runner) {}

    /** AI practice needs the AI key and the code runner. */
    public function available(): bool
    {
        return $this->ai->configured() && $this->runner->configured();
    }

    /** Build and fix jobs in a runner language (not notebooks or reviews). */
    public static function eligible(Activity $a): bool
    {
        $wb = (array) (($a->content ?? [])['workbench'] ?? []);

        return in_array($wb['language'] ?? null, CodeRunner::LANGUAGES, true) && in_array($wb['mode'] ?? null, ['build', 'fix'], true) && ! isset($wb['notebook']);
    }

    /**
     * Up to two mistake types to practise: the ones the learner just met, then the ones most often kept with their
     * recent attempts in this programme. Only the coach's own tags are ever used.
     *
     * @param  list<string>  $asked
     * @return list<string>
     */
    public function targets(Enrolment $e, Activity $a, array $asked): array
    {
        $known = self::TAGS[(string) ($a->content['workbench']['language'] ?? '')] ?? [];
        $count = [];
        foreach ($asked as $tag) {
            isset($known[$tag]) && $count[$tag] = ($count[$tag] ?? 0) + 3;
        }
        $attempts = Attempt::query()->where('enrolment_id', $e->id)->whereNotNull('finished_at')->latest('finished_at')->limit(30)->get(['result']);
        foreach ($attempts as $attempt) {
            foreach ((array) ($attempt->result['events'] ?? []) as $ev) {
                // The workbench reports "code=fail:tag,tag" (see Workbench.tsx).
                if (! is_array($ev) || ($ev['action'] ?? '') !== 'type' || ! str_starts_with((string) ($ev['value'] ?? ''), 'code=') || ! str_contains((string) $ev['value'], ':')) {
                    continue;
                }
                foreach (explode(',', explode(':', (string) $ev['value'], 2)[1]) as $tag) {
                    isset($known[$tag]) && $count[$tag] = ($count[$tag] ?? 0) + 1;
                }
            }
        }
        unset($count['wrong-value']); // too general to aim a job at
        arsort($count);

        return array_slice(array_keys($count), 0, 2);
    }

    /**
     * P2d-2 "Practise my weak spots": the mistake types a learner meets most across their coding jobs (last 60
     * attempts), each with the job in their programme where it happened most, to practise with AI.
     *
     * @return list<array{tag: string, language: string, count: int, activity_id: string, code: string, title: string}>
     */
    public function weakSpots(Enrolment $e): array
    {
        $attempts = Attempt::query()->where('enrolment_id', $e->id)->whereNotNull('finished_at')->latest('finished_at')->limit(60)->get(['activity_id', 'result']);
        $jobs = Activity::query()->whereIn('id', $attempts->pluck('activity_id')->unique()->all())->where('programme_version_id', $e->programme_version_id)
            ->where('status', Activity::PUBLISHED)->get()->filter(fn (Activity $a) => self::eligible($a))->keyBy('id');
        $count = [];
        $where = [];
        foreach ($attempts as $attempt) {
            $job = $jobs->get($attempt->activity_id);
            if ($job === null) {
                continue;
            }
            $language = (string) $job->content['workbench']['language'];
            foreach ((array) ($attempt->result['events'] ?? []) as $ev) {
                if (! is_array($ev) || ($ev['action'] ?? '') !== 'type' || ! str_starts_with((string) ($ev['value'] ?? ''), 'code=') || ! str_contains((string) $ev['value'], ':')) {
                    continue;
                }
                foreach (explode(',', explode(':', (string) $ev['value'], 2)[1]) as $tag) {
                    if (isset(self::TAGS[$language][$tag]) && $tag !== 'wrong-value') {
                        $count["{$language}|{$tag}"] = ($count["{$language}|{$tag}"] ?? 0) + 1;
                        $where["{$language}|{$tag}"][$job->id] = ($where["{$language}|{$tag}"][$job->id] ?? 0) + 1;
                    }
                }
            }
        }
        arsort($count);
        $out = [];
        foreach (array_slice($count, 0, 3, true) as $key => $n) {
            [$language, $tag] = explode('|', $key);
            arsort($where[$key]);
            $job = $jobs->get((string) array_key_first($where[$key]));
            $job !== null && $out[] = ['tag' => $tag, 'language' => $language, 'count' => $n, 'activity_id' => $job->id, 'code' => $job->code, 'title' => $job->title];
        }

        return $out;
    }

    /**
     * P2d-2 "Suggest new data with AI" for the coding job form: the AI suggests new calls; the runner keeps only
     * the ones the solution answers, and works out their expected values. The author still checks the job.
     *
     * @param  list<string>  $calls  the visible checks' calls, as examples
     * @return list<list<array{name: string, call: string, expect: mixed}>>
     */
    public function suggestData(string $language, string $task, string $solution, array $calls, int $sets): array
    {
        $name = ['javascript' => 'JavaScript', 'python' => 'Python 3', 'cpp' => 'C++17'][$language] ?? $language;
        $draft = $this->ai->json($this->system(),
            "A {$name} coding job: {$task}
Its solution:
{$solution}
Its checks call it like this: ".implode(' | ', $calls).'
'
            ."Suggest {$sets} new sets of 5 calls with different, realistic South African data (amounts in rands, names, places), each set with one edge case. "
            .'Calls must use the same function. Do not give expected values. Answer as JSON: {"sets": [[{"name": "short", "call": "..."}]]}', 3000);
        $out = [];
        foreach (array_slice((array) ($draft['sets'] ?? []), 0, $sets) as $set) {
            $tests = array_values(array_filter(array_map(fn ($t) => is_array($t) && trim((string) ($t['call'] ?? '')) !== ''
                ? ['name' => mb_substr(trim((string) ($t['name'] ?? '')), 0, 120), 'call' => mb_substr(trim((string) $t['call']), 0, 400), 'expect' => null] : null, array_slice((array) $set, 0, 6))));
            if ($tests === []) {
                continue;
            }
            $ran = $this->runner->run($language, $solution, $tests);
            if ($ran['error'] !== null || $ran['timedOut']) {
                continue;
            }
            $kept = [];
            foreach ($ran['results'] as $i => $r) {
                $value = json_decode($r['got'], true);
                if (isset($tests[$i]) && json_last_error() === JSON_ERROR_NONE && $value !== null) {
                    $kept[] = ['name' => $tests[$i]['name'] !== '' ? $tests[$i]['name'] : $tests[$i]['call'], 'call' => $tests[$i]['call'], 'expect' => $value];
                }
            }
            count($kept) >= 4 && $out[] = $kept;
        }

        return $out;
    }

    /**
     * A proven job for this learner: one they haven't seen from the pool (matching their mistakes first), else a
     * new one. The pool is topped up in the background.
     *
     * @param  list<string>  $targets
     * @param  list<string>  $seen  ids of AI jobs the learner already had
     */
    public function serve(Activity $a, array $targets, array $seen): PracticeJob
    {
        $pool = PracticeJob::query()->where('activity_id', $a->id)->whereNull('retired_at')->where('content_version', $a->content_version)->get();
        $fresh = $pool->reject(fn (PracticeJob $j) => in_array($j->id, $seen, true));
        $matching = $fresh->filter(fn (PracticeJob $j) => array_intersect($targets, $j->targets) !== []);
        $job = ($targets !== [] ? $matching : $fresh)->sortBy('served')->first() ?? $fresh->sortBy('served')->first();
        if ($job === null) {
            $job = $pool->count() < self::POOL_MAX ? $this->generate($a, $targets) : $pool->sortBy('served')->firstOrFail();
        } elseif ($pool->count() < self::POOL_MIN) {
            $this->topUpLater($a, $targets);
        }
        $job->increment('served');

        return $job;
    }

    /**
     * Queues one more job for the pool, at most once per source job and mistake types every ten minutes.
     *
     * @param  list<string>  $targets
     */
    public function topUpLater(Activity $a, array $targets): void
    {
        if (Cache::add('practice-topup:'.$a->id.':'.implode(',', $targets), 1, now()->addMinutes(10))) {
            TopUpPracticeJobs::dispatch($a->id, $targets);
        }
    }

    /**
     * Asks the AI for a new job and keeps it once proven. Two tries; a job that fails the proof is thrown away.
     *
     * @param  list<string>  $targets
     */
    public function generate(Activity $a, array $targets): PracticeJob
    {
        $last = 'The AI could not make a job that passed our checks. Try again.';
        for ($try = 0; $try < 2; $try++) {
            $draft = $this->ai->json($this->system(), $this->prompt($a, $targets), 6000);
            try {
                $content = $this->prove($a, $draft);
            } catch (RuntimeException $e) {
                $last = $e->getMessage();

                continue;
            }
            $hit = array_values(array_intersect((array) ($draft['targets'] ?? $targets), $targets));

            return PracticeJob::query()->create([
                'activity_id' => $a->id, 'language' => $content['workbench']['language'], 'targets' => $hit !== [] ? $hit : $targets,
                'content' => $content, 'content_version' => $a->content_version,
            ]);
        }
        throw new RuntimeException($last);
    }

    /**
     * U6-1c (Srini, 18 Dec 2026): a coding practical from the learners' own material becomes a workbench job, in the
     * language of the programme's published job ($source), proven by the runner like any fresh practice job.
     *
     * @param  array<string, mixed>  $task  a class task (App\Programmes\ClassTasks)
     * @param  string  $material  the class pages, as a prompt section
     * @return array<string, mixed> the proven content
     */
    public function fromClassTask(Activity $source, array $task, string $material): array
    {
        $wb = (array) (($source->content ?? [])['workbench'] ?? []);
        $language = (string) $wb['language'];
        $name = ['javascript' => 'JavaScript', 'python' => 'Python 3', 'cpp' => 'C++17'][$language];
        $cpp = $language === 'cpp' ? ' For C++: write only functions (no main); calls are C++ expressions that return int, double, bool, std::string or std::vector; include the headers you need.' : '';
        $prompt = "Write ONE {$name} coding job that practises exactly what the learners did in class.\nClass task: {$task['title']}. ".($task['what'] ?? '')
            ."\nSteps as taught:\n".implode("\n", array_map(fn ($x) => "- {$x}", (array) ($task['steps'] ?? [])))
            ."\nHow a real workplace makes it tougher (use it in one hidden check): ".($task['tough'] ?? '').$material."\n"
            ."Mode: \"build\" (starter is a stub the learner completes) or \"fix\" (starter is the full code with one or two realistic bugs). Prefer \"{$wb['mode']}\".{$cpp}\n"
            .'Each check is a call expression of the function; its expected value will be worked out by running your solution, so do not give one. '
            .'Calls must return a number, text, boolean or list (never nothing), and must not print. Give 3 visible and 2 hidden checks, each a different call, including an edge case.'."\n"
            .'Answer as JSON: {"title": "short job title", "mode": "build|fix", "task": {"title": "one sentence", "detail": "short", "lines": "e.g. 3-8"}, '
            .'"ticket": {"from": "first name", "role": "role, workplace, town", "text": "what they need, 1-2 sentences"}, '
            .'"requirements": ["..."], "example": "call gives value", "starter": "code", "solution": "code", '
            .'"tests": [{"name": "short", "call": "..."}], "hidden": [{"name": "short", "call": "..."}], "hints": ["three hints, gentle to specific, never the full answer"]}';
        $last = 'The AI could not make a coding job that passed our checks. Try again.';
        for ($try = 0; $try < 2; $try++) {
            $draft = $this->ai->json($this->system(), $prompt, 6000);
            try {
                return $this->prove($source, $draft) + ['title' => mb_substr(trim((string) ($draft['title'] ?? $task['title'])), 0, 200)];
            } catch (RuntimeException $e) {
                $last = $e->getMessage();
            }
        }
        throw new RuntimeException($last);
    }

    /**
     * Turns the AI's draft into a scenario and proves it with the runner. The AI's own expected values are ignored:
     * the runner works them out from the solution.
     *
     * @param  array<string, mixed>  $draft
     * @return array<string, mixed>
     */
    public function prove(Activity $source, array $draft): array
    {
        $src = (array) ($source->content ?? []);
        $wb = (array) ($src['workbench'] ?? []);
        $language = (string) $wb['language'];
        $mode = in_array($draft['mode'] ?? null, ['build', 'fix'], true) ? (string) $draft['mode'] : (string) $wb['mode'];
        $calls = fn (mixed $list) => array_values(array_filter(array_map(
            fn ($t) => is_array($t) ? ['name' => (string) ($t['name'] ?? ''), 'call' => trim((string) ($t['call'] ?? '')), 'expect' => null] : null,
            array_slice(is_array($list) ? array_values($list) : [], 0, 6),
        ), fn ($t) => $t !== null && $t['call'] !== ''));
        $visible = $calls($draft['tests'] ?? []);
        $hidden = $calls($draft['hidden'] ?? []);
        $all = [...$visible, ...$hidden];
        if (count($visible) < 3 || count($hidden) < 2) {
            throw new RuntimeException('The job needs three visible and two hidden checks.');
        }
        if (count(array_unique(array_column($all, 'call'))) !== count($all)) {
            throw new RuntimeException('Two checks make the same call.');
        }
        $solution = str_replace("\r", '', (string) ($draft['solution'] ?? ''));
        $starter = str_replace("\r", '', (string) ($draft['starter'] ?? ''));

        // 1. The solution runs every call cleanly; its answers become the expected values.
        $ran = $this->runner->run($language, $solution, $all);
        if ($ran['error'] !== null || $ran['timedOut'] || count($ran['results']) !== count($all)) {
            throw new RuntimeException('The solution does not run.');
        }
        foreach ($ran['results'] as $i => $r) {
            $value = json_decode($r['got'], true);
            if (json_last_error() !== JSON_ERROR_NONE || $value === null) {
                throw new RuntimeException('The solution fails on a check.');
            }
            $all[$i]['expect'] = $value;
        }
        [$visible, $hidden] = [array_slice($all, 0, count($visible)), array_slice($all, count($visible))];

        // 2. The same form rules as an author's job.
        $ticket = is_array($draft['ticket'] ?? null) ? $draft['ticket'] : null;
        [$content, $problems] = ScenarioContent::clean([
            'scene' => (string) ($src['scene'] ?? 'code-workbench'), 'pass_mark' => 70, 'job' => null, 'outcome' => $src['outcome'] ?? null,
            'workbench' => [
                'language' => $language, 'mode' => $mode, 'file' => $wb['file'] ?? null,
                'task' => is_array($draft['task'] ?? null) ? $draft['task'] : [], 'ticket' => $ticket,
                'requirements' => (array) ($draft['requirements'] ?? []), 'example' => (string) ($draft['example'] ?? ''),
                'topic' => (string) ($wb['topic'] ?? ''), 'starter' => $starter, 'solution' => $solution,
                'tests' => $visible, 'hidden' => $hidden, 'hints' => (array) ($draft['hints'] ?? []),
            ],
        ]);
        if ($problems !== []) {
            throw new RuntimeException($problems[0]);
        }

        // 3. The solution passes everything; the starting code fails at least one check.
        $proof = $this->runner->run($language, $solution, $all);
        if (count(array_filter($proof['results'], fn ($r) => $r['ok'])) !== count($all)) {
            throw new RuntimeException('The solution does not pass its own checks.');
        }
        $start = $this->runner->run($language, $starter, $all);
        if (! $start['timedOut'] && count(array_filter($start['results'], fn ($r) => $r['ok'])) === count($all)) {
            throw new RuntimeException('The starting code already passes every check.');
        }
        $content['ai'] = true;

        return $content;
    }

    private function system(): string
    {
        return 'You write short coding practice jobs for South African learners on QCTO occupational programmes. '
            .'Each job is set in a real South African workplace (a spaza shop, a taxi rank, a clinic, a municipality, a small business). '
            .'Use plain English a learner with English as a second language can follow. Keep each job small: one function, 5 to 25 lines. '
            .'No real people, brands or personal data.';
    }

    /** @param  list<string>  $targets */
    private function prompt(Activity $a, array $targets): string
    {
        $wb = (array) (($a->content ?? [])['workbench'] ?? []);
        $language = (string) $wb['language'];
        $words = array_map(fn ($t) => self::TAGS[$language][$t] ?? $t, $targets);
        $example = [
            'title' => $a->title, 'mode' => $wb['mode'], 'task' => $wb['task'] ?? [], 'topic' => $wb['topic'] ?? '',
            'requirements' => $wb['requirements'] ?? [], 'example' => $wb['example'] ?? '', 'starter' => $wb['starter'] ?? '',
            'tests' => array_map(fn ($t) => ['name' => $t['name'], 'call' => $t['call']], (array) ($wb['tests'] ?? [])),
        ];
        $name = ['javascript' => 'JavaScript', 'python' => 'Python 3', 'cpp' => 'C++17'][$language];
        $cpp = $language === 'cpp' ? ' For C++: write only functions (no main); calls are C++ expressions that return int, double, bool, std::string or std::vector; include the headers you need.' : '';

        return "Write ONE new {$name} practice job like this published one, practising the same outcome ({$a->code}, outcome "
            .(string) (($a->content ?? [])['outcome'] ?? '')."), but with a different workplace story, function and data.\n"
            .'Published job: '.json_encode($example, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n"
            .($words !== [] ? 'The learner keeps making these mistakes, so the job should give practice in avoiding them: '.implode('; ', $words).".\n" : '')
            ."Mode: \"build\" (starter is a stub the learner completes) or \"fix\" (starter is the full code with one or two realistic bugs of the kinds above). Prefer \"{$wb['mode']}\".{$cpp}\n"
            .'Each check is a call expression of the function; its expected value will be worked out by running your solution, so do not give one. '
            .'Calls must return a number, text, boolean or list (never nothing), and must not print. Give 3 visible and 2 hidden checks, each a different call, including an edge case.'."\n"
            .'Answer as JSON: {"mode": "build|fix", "task": {"title": "one sentence", "detail": "short", "lines": "e.g. 3-8"}, '
            .'"ticket": {"from": "first name", "role": "role, workplace, town", "text": "what they need, 1-2 sentences"}, '
            .'"requirements": ["..."], "example": "call gives value", "starter": "code", "solution": "code", '
            .'"tests": [{"name": "short", "call": "..."}], "hidden": [{"name": "short", "call": "..."}], '
            .'"hints": ["three hints, gentle to specific, never the full answer"], "targets": ['.implode(', ', array_map(fn ($t) => '"'.$t.'"', $targets)).']}';
    }
}
