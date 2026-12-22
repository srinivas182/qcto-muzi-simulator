<?php

declare(strict_types=1);

namespace App\Programmes;

use App\Ai\AiUsage;
use App\Ai\Claude;
use App\Assessment\AssessmentPlans;
use App\Assessment\QuestionBank;
use App\Audit\AuditLogger;
use App\Avatar\AvatarVideos;
use App\Jobs\MakeAvatarVideo;
use App\Jobs\RunProgrammeBuild;
use App\Learning\ActivityCatalogue;
use App\Learning\LessonStudio;
use App\Learning\PlainWords;
use App\Learning\ScenarioStudio;
use App\Models\Activity;
use App\Models\AssessmentTask;
use App\Models\Programme;
use App\Models\ProgrammeVersion;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * B1 "Build a programme in one go": for every outcome of the published curriculum, the three things a learner needs,
 * in this order: an avatar video lesson, a hands-on simulator, and an assessment that tests the situations a worker
 * meets. HQ sees the plan, starts it once, watches it fill in, then reviews and publishes everything on one page.
 *
 * Nothing that exists is replaced. Every draft is an AI draft that a subject expert must review before it can be
 * published; "Publish reviewed" publishes only what an expert has signed off.
 */
final class ProgrammeBuild
{
    public const KINDS = ['lesson', 'simulator', 'assessment'];

    /** The longest one item may take (the runner's job timeout). */
    public const ITEM_SECONDS = 600;

    /** A running build that has not moved for this long lost its runner. */
    public const QUIET_MINUTES = 3;

    /** Questions in each outcome's assessment. */
    /** 19 Dec 2026: enough questions for the draw, even when the AI drops some that name no page of the material. */
    public const QUESTIONS = 12;

    /** Nothing missing (board): the kinds, plus the sizes of the bank and pool top-ups. */
    public const NONE = ['lesson' => 0, 'simulator' => 0, 'assessment' => 0, 'repair' => 0, 'quiz' => 0, 'quiz_questions' => 0, 'quiz_calls' => 0, 'pool' => 0, 'pool_jobs' => 0];

    /** 19 Dec 2026: questions one AI call adds to a topic's bank (its quiz and the assessments draw from it). */
    public const BANK_BATCH = 12;

    /** Questions each test draws (the test default), lowered to the bank's size when the bank is smaller. */
    public const DRAW = 10;

    public function __construct(
        private readonly ActivityCatalogue $catalogue,
        private readonly LessonStudio $lessons,
        private readonly ScenarioStudio $scenarios,
        private readonly AssessmentPlans $plans,
        private readonly AvatarVideos $avatar,
        private readonly AuditLogger $audit,
        private readonly TenantContext $context,
        private readonly AiUsage $usage,
        private readonly Claude $ai,
        private readonly ClassTasks $classTasks,
    ) {}

    /**
     * U4-1: what "Generate missing" would draft, its cost estimate in rand, and this month's AI spend and budget.
     *
     * @param  list<string>  $kinds
     * @param  list<string>|null  $outcomes  U4-2: only these outcomes (one topic)
     * @return array{counts: array<string, int>, make: array{lessons: int, simulators: int, jobs: int, questions: int, tests: int, repairs: int, quizzes: int, quiz_questions: int, pools: int, pool_jobs: int}, estimate: array{items: int, zar: float}, month: array{spent: float, budget: float|null, left: float|null, calls: int}, ai: bool}
     */
    public function estimate(Programme $programme, array $kinds, ?array $outcomes = null): array
    {
        $counts = array_fill_keys($kinds, 0);
        $extra = ['quiz' => 0, 'quiz_questions' => 0, 'quiz_calls' => 0, 'pool' => 0, 'pool_jobs' => 0];
        foreach ($this->board($programme)['outcomes'] as $o) {
            if ($outcomes !== null && ! in_array($o['code'], $outcomes, true)) {
                continue;
            }
            foreach ($kinds as $k) {
                $o[$k] === null && $counts[$k]++;
            }
            if (isset($o['quiz'])) { // questions already written and only waiting to go live cost nothing
                $extra['quiz']++;
                $extra['quiz_questions'] += Readiness::BANK_PER_TOPIC - (int) $o['quiz']['checks'];
                $extra['quiz_calls'] += (int) ceil((int) $o['quiz']['need'] / self::BANK_BATCH);
            }
            if (isset($o['pool'])) {
                $extra['pool']++;
                $extra['pool_jobs'] += (int) $o['pool']['need'];
            }
        }
        $ai = $counts;
        if (in_array('assessment', $kinds, true)) { // "Quizzes and question banks": also held tests and short topic banks
            $counts['repair'] = $ai['repair'] = count($this->heldTests($programme, $outcomes));
            $counts = [...$counts, 'quiz' => $extra['quiz'], 'quiz_questions' => $extra['quiz_questions']];
            $ai['quiz'] = $extra['quiz_calls'];
        }
        if (in_array('simulator', $kinds, true)) { // "Simulators": also pools short of six scenarios
            $counts = [...$counts, 'pool' => $extra['pool'], 'pool_jobs' => $extra['pool_jobs']];
            $ai['pool'] = $extra['pool_jobs'];
        }

        return ['counts' => $counts, 'make' => ProgrammePlan::make($counts, ClassTasks::hasMaterial($programme->id)), 'estimate' => AiUsage::estimate($ai), 'month' => $this->usage->month(), 'ai' => $this->ai->configured()];
    }

    public static function key(string $programmeId): string
    {
        return "programme-build:{$programmeId}";
    }

    /**
     * Every outcome with its lesson, simulator and assessment (what exists, its state), in curriculum order.
     *
     * @return array{version: int|null, outcomes: list<array<string, mixed>>, missing: array<string, int>, progress: array<string, mixed>|null, avatar: bool}
     */
    public function board(Programme $programme): array
    {
        return $this->context->runAs(null, function () use ($programme): array {
            $version = $programme->published()->first();
            if (! $version instanceof ProgrammeVersion) {
                return ['version' => null, 'outcomes' => [], 'missing' => self::NONE, 'progress' => null, 'avatar' => $this->avatar->configured()];
            }
            $outcomes = DB::table('outcomes')->join('duty_areas', 'duty_areas.id', '=', 'outcomes.duty_area_id')->where('outcomes.programme_version_id', $version->id)
                ->orderBy('duty_areas.number')->orderBy('outcomes.position')->get(['outcomes.code', 'outcomes.statement', 'outcomes.plain_words', 'duty_areas.number as area', 'duty_areas.title as area_title']);
            $links = DB::table('activity_outcomes')->join('activities', 'activities.id', '=', 'activity_outcomes.activity_id')->where('activities.programme_version_id', $version->id)
                ->orderBy('activities.code')->get(['activity_outcomes.outcome_code', 'activities.id', 'activities.code', 'activities.title', 'activities.kind', 'activities.status', 'activities.draft', 'activities.content']);
            $tests = AssessmentTask::query()->where('programme_version_id', $version->id)->where('kind', 'test')->orderBy('code')->get();
            $missing = self::NONE;
            // 19 Dec 2026: a test that cannot go live says why, and the build repairs it ("repair").
            $held = [];
            foreach ($tests as $t) {
                if (! in_array($t->status, ['published', 'retired'], true) && ($p = AssessmentPlans::problems($t)) !== []) {
                    $held[$t->id] = $p;
                }
            }
            $missing['repair'] = count($held);
            $rows = [];
            foreach ($outcomes as $o) {
                $lesson = $links->first(fn ($l) => $l->outcome_code === $o->code && $l->kind === Activity::LESSON);
                $sim = $links->first(fn ($l) => $l->outcome_code === $o->code && $l->kind === Activity::SCENARIO);
                $test = $tests->first(fn (AssessmentTask $t) => in_array($o->code, $t->outcomeCodes(), true));
                foreach (['lesson' => $lesson, 'simulator' => $sim, 'assessment' => $test] as $k => $v) {
                    $v === null && $missing[$k]++;
                }
                $rows[] = [
                    'code' => $o->code, 'statement' => $o->statement, 'plain_words' => $o->plain_words, 'area' => (int) $o->area, 'area_title' => $o->area_title,
                    'lesson' => $lesson ? self::item($lesson->id, $lesson->code, $lesson->title, $lesson->status, $lesson->draft, $lesson->content) : null,
                    'simulator' => $sim ? self::item($sim->id, $sim->code, $sim->title, $sim->status, $sim->draft, $sim->content) : null,
                    'assessment' => $test ? self::item($test->id, $test->code, $test->title, $test->status, $test->draft, null) + ['problems' => $held[$test->id] ?? []] : null,
                ];
            }

            // 19 Dec 2026: each topic's live lessons should hold 30 questions (its quiz needs 5, the readiness grid's bank
            // target is 30); the build adds the rest to the topic's first lesson ("quiz"), 12 per AI call, reusing questions
            // already written and waiting to go live.
            // A topic with 1–5 scenarios gets more practice and real jobs ("pool") until it has 6; a topic with none gets
            // its first from the simulator item.
            $scenarios = $links->where('kind', Activity::SCENARIO)->where('status', '<>', 'retired');
            foreach (collect($rows)->groupBy('area') as $area) {
                $codes = collect($area)->pluck('code')->all();
                $have = $scenarios->whereIn('outcome_code', $codes)->unique('id')->count();
                $withSim = collect($area)->first(fn ($r) => $r['simulator'] !== null);
                if ($have > 0 && $have < Readiness::POOL && $withSim !== null) {
                    foreach ($rows as $i => $r) {
                        if ($r['code'] === $withSim['code']) {
                            $rows[$i]['pool'] = ['have' => $have, 'need' => Readiness::POOL - $have];
                        }
                    }
                    $missing['pool']++;
                    $missing['pool_jobs'] += Readiness::POOL - $have;
                }
                $lessons = collect($area)->pluck('lesson')->filter(fn ($l) => is_array($l) && $l['status'] === Activity::PUBLISHED)->unique('id');
                if ($lessons->isEmpty()) {
                    continue;
                }
                $checks = (int) $lessons->sum(fn ($l) => (int) ($l['checks'] ?? 0));
                $waiting = (int) $lessons->sum(fn ($l) => (int) ($l['waiting'] ?? 0)); // written, not live yet
                if ($checks < Readiness::BANK_PER_TOPIC) {
                    $need = max(0, Readiness::BANK_PER_TOPIC - $checks - $waiting); // still to write
                    $first = collect($area)->first(fn ($r) => is_array($r['lesson']) && $r['lesson']['status'] === Activity::PUBLISHED);
                    foreach ($rows as $i => $r) {
                        if ($r['code'] === $first['code']) {
                            $rows[$i]['quiz'] = ['checks' => $checks, 'waiting' => $waiting, 'need' => $need];
                        }
                    }
                    $missing['quiz']++;
                    $missing['quiz_questions'] += Readiness::BANK_PER_TOPIC - $checks;
                    $missing['quiz_calls'] += (int) ceil($need / self::BANK_BATCH);
                }
            }

            /** @var array<string, mixed>|null $progress */
            $progress = Cache::get(self::key($programme->id));

            return ['version' => $version->number, 'outcomes' => $rows, 'missing' => $missing, 'progress' => $progress, 'avatar' => $this->avatar->configured()];
        }, platform: true);
    }

    /**
     * Queues the missing items, one at a time (so the AI isn't overloaded), simulator before lesson so the lesson can
     * end with a "Try it" link to it.
     *
     * @param  list<string>  $kinds
     * @param  list<string>|null  $outcomes  U4-2: only these outcomes (one topic, from the topic editor)
     * @return array<string, mixed>
     */
    public function start(Programme $programme, array $kinds, User $actor, bool $videos = true, ?array $outcomes = null): array
    {
        $running = Cache::get(self::key($programme->id));
        if (is_array($running) && in_array($running['status'] ?? '', ['running', 'paused'], true)) {
            throw ValidationException::withMessages(['build' => ($running['status'] === 'paused')
                ? 'A build of this programme is paused. Resume it, or stop it to start a new one.'
                : 'A build is already running for this programme. Pause or stop it first.']);
        }
        // U4-1: the AI key first, and the cost within this month's budget (when HQ set one).
        $plan = $this->estimate($programme, $kinds, $outcomes);
        if (! $plan['ai']) {
            throw ValidationException::withMessages(['build' => 'Add the AI key in HQ → Integrations first.']);
        }
        if ($plan['month']['left'] !== null && $plan['estimate']['zar'] > $plan['month']['left']) {
            throw ValidationException::withMessages(['build' => sprintf('Not enough AI budget left this month: this needs about R%.2f and R%.2f is left. Raise the monthly budget, or generate fewer kinds.', $plan['estimate']['zar'], $plan['month']['left'])]);
        }
        $board = $this->board($programme);
        $order = ['simulator', 'lesson', 'assessment'];
        $items = [];
        foreach ($board['outcomes'] as $o) {
            if ($outcomes !== null && ! in_array($o['code'], $outcomes, true)) {
                continue;
            }
            foreach ($order as $k) {
                if (in_array($k, $kinds, true) && $o[$k] === null) {
                    $items[] = ['outcome' => $o['code'], 'kind' => $k, 'status' => 'queued', 'code' => null, 'attempts' => 0, 'reason' => null];
                }
            }
        }
        if (in_array('simulator', $kinds, true)) {
            foreach ($board['outcomes'] as $o) { // a topic with fewer than six scenarios gets more
                if (isset($o['pool']) && ($outcomes === null || in_array($o['code'], $outcomes, true))) {
                    $items[] = ['outcome' => $o['code'], 'kind' => 'pool', 'status' => 'queued', 'code' => null, 'attempts' => 0, 'reason' => null];
                }
            }
        }
        if (in_array('assessment', $kinds, true)) {
            foreach ($board['outcomes'] as $o) { // a topic quiz with too few questions gets some added
                if (isset($o['quiz']) && ($outcomes === null || in_array($o['code'], $outcomes, true))) {
                    $items[] = ['outcome' => $o['code'], 'kind' => 'quiz', 'status' => 'queued', 'code' => null, 'attempts' => 0, 'reason' => null];
                }
            }
            foreach ($this->heldTests($programme, $outcomes) as $testCode => $outcomeCode) {
                // The item names the test, so each held test is repaired once, even when one outcome has several.
                $items[] = ['outcome' => $testCode, 'kind' => 'repair', 'status' => 'queued', 'code' => $testCode, 'attempts' => 0, 'reason' => null];
            }
        }
        if ($items === []) {
            throw ValidationException::withMessages(['build' => 'Everything you chose already exists for every outcome.']);
        }
        $state = ['status' => 'running', 'total' => count($items), 'done' => 0, 'failed' => 0, 'items' => $items, 'at' => now()->toIso8601String(),
            'touched' => now()->toIso8601String(), 'by' => $actor->name, 'actor' => $actor->id, 'videos' => $videos,
            'estimate' => $plan['estimate']['zar'], 'spent_start' => $plan['month']['spent'], 'spent' => 0.0, 'reason' => null];
        $this->save($programme->id, $state);
        $this->context->runAs(null, fn () => $this->audit->record('programmes.build_started', $programme, null, ['items' => count($items), 'kinds' => $kinds], $actor), platform: true);
        // U6-0: one runner works through the list one item at a time and queues itself again, so a build can be
        // paused, resumed or stopped, and the watchdog restarts it after a deploy.
        RunProgrammeBuild::dispatch($programme->id);

        return $state;
    }

    /**
     * U6-0: one step of the runner. Takes the next item (an item a deploy interrupted is taken again), checks the
     * budget, makes it, and says whether to carry on. The lock means only one runner works on a programme at a time;
     * if the worker dies mid-item, the lock expires and the watchdog starts the runner again.
     */
    public function step(string $programmeId): bool
    {
        $lock = Cache::lock(self::key($programmeId).':runner', self::ITEM_SECONDS + 60);
        if (! $lock->get()) {
            return false;
        }
        try {
            $state = Cache::get(self::key($programmeId));
            if (! is_array($state) || ($state['status'] ?? '') !== 'running') {
                return false;
            }
            $index = null;
            foreach ($state['items'] as $n => $i) {
                if (in_array($i['status'], ['queued', 'working'], true)) {
                    $index = $n;
                    break;
                }
            }
            if ($index === null) {
                $state['status'] = $state['failed'] === 0 ? 'done' : 'partial';
                $this->save($programmeId, $state);

                return false;
            }
            $item = $state['items'][$index];
            [$programme, $actor] = $this->context->runAs(null, fn () => [Programme::query()->find($programmeId), User::query()->find($state['actor'] ?? null)], platform: true);
            if (! $programme instanceof Programme || ! $actor instanceof User) {
                $state['status'] = 'stopped';
                $state['reason'] = 'The programme or the person who started the build no longer exists.';
                $this->save($programmeId, $state);

                return false;
            }
            // The budget, before every item: a build stops cleanly when the month's AI budget is used up.
            $month = $this->usage->month();
            $need = AiUsage::estimate([$item['kind'] => 1])['zar'];
            if ($month['left'] !== null && $month['left'] < $need) {
                $state['status'] = 'paused';
                $state['reason'] = sprintf('Paused: this month\'s AI budget is used up (R%.2f left, the next item needs about R%.2f). Raise the budget in Programmes, then Resume.', $month['left'], $need);
                $this->save($programmeId, $state);

                return false;
            }
            $state['items'][$index]['status'] = 'working';
            $state['items'][$index]['attempts'] = (int) ($item['attempts'] ?? 0) + 1;
            $this->save($programmeId, $state);
            $this->make($programme, $item['outcome'], $item['kind'], $actor, (bool) ($state['videos'] ?? false));
            $after = Cache::get(self::key($programmeId));

            return is_array($after) && ($after['status'] ?? '') === 'running';
        } finally {
            $lock->release();
        }
    }

    /** One item of the plan. A failure is retried once (at the end of the list), then recorded with its reason. */
    public function make(Programme $programme, string $outcome, string $kind, User $actor, bool $videos = true): void
    {
        $code = null;
        $reason = null;
        try {
            $code = $this->context->runAs(null, fn () => match ($kind) {
                'simulator' => $this->simulator($programme, $outcome, $actor),
                'lesson' => $this->lesson($programme, $outcome, $actor, $videos),
                'repair' => $this->repair($programme, $outcome, $actor),
                'quiz' => $this->quiz($programme, $outcome, $actor),
                'pool' => $this->pool($programme, $outcome, $actor),
                default => $this->assessment($programme, $outcome, $actor),
            }, platform: true);
        } catch (Throwable $e) {
            report($e);
            $reason = self::reason($e);
        }
        $ok = $reason === null;
        // Pilot go-live (launch): what was just drafted goes live now; the experts review it afterwards.
        if ($ok && $programme->refresh()->pilot_live) {
            app(PilotLive::class)->publishAll($programme);
        }
        $state = Cache::get(self::key($programme->id));
        if (! is_array($state)) {
            return;
        }
        foreach ($state['items'] as $n => $i) {
            if ($i['outcome'] !== $outcome || $i['kind'] !== $kind || ! in_array($i['status'], ['queued', 'working'], true)) {
                continue;
            }
            $i['code'] = $code;
            $i['reason'] = $reason;
            if (! $ok && (int) ($i['attempts'] ?? 1) < 2 && in_array($state['status'], ['running', 'paused'], true)) {
                // Once more, after the others (the AI may just have been busy).
                $i['status'] = 'queued';
                unset($state['items'][$n]);
                $state['items'][] = $i;
                $state['items'] = array_values($state['items']);
            } else {
                $i['status'] = $ok ? 'done' : 'failed';
                $state['items'][$n] = $i;
                $state['done'] += $ok ? 1 : 0;
                $state['failed'] += $ok ? 0 : 1;
            }
            break;
        }
        $state['spent'] = round(max(0, $this->usage->month()['spent'] - (float) ($state['spent_start'] ?? 0)), 2);
        if ($state['status'] === 'running' && $state['total'] <= $state['done'] + $state['failed']) {
            $state['status'] = $state['failed'] === 0 ? 'done' : 'partial';
        }
        $this->save($programme->id, $state);
    }

    /**
     * U6-0: Pause (the item being made finishes, then the build waits), Resume, and Stop (what is not made yet is
     * dropped; everything made stays).
     *
     * @return array<string, mixed>
     */
    public function control(Programme $programme, string $action, User $actor): array
    {
        $state = Cache::get(self::key($programme->id));
        if (! is_array($state)) {
            throw ValidationException::withMessages(['build' => 'There is no build for this programme.']);
        }
        $status = (string) ($state['status'] ?? '');
        if ($action === 'pause' && $status === 'running') {
            $state['status'] = 'paused';
            $state['reason'] = "Paused by {$actor->name}.";
        } elseif ($action === 'resume' && $status === 'paused') {
            $state['status'] = 'running';
            $state['reason'] = null;
            $state['actor'] = $actor->id;
        } elseif ($action === 'stop' && in_array($status, ['running', 'paused'], true)) {
            $state['status'] = 'stopped';
            $state['reason'] = "Stopped by {$actor->name}.";
            foreach ($state['items'] as $n => $i) {
                if ($i['status'] === 'queued') {
                    $state['items'][$n]['status'] = 'skipped';
                }
            }
        } else {
            throw ValidationException::withMessages(['build' => "This build is {$status}: it cannot be {$action}d now."]);
        }
        $this->save($programme->id, $state);
        $this->context->runAs(null, fn () => $this->audit->record("programmes.build_{$action}", $programme, null, ['done' => $state['done'], 'total' => $state['total']], $actor), platform: true);
        $action === 'resume' && RunProgrammeBuild::dispatch($programme->id);

        return $state;
    }

    /**
     * U6-0 watchdog (every minute): a build that is running but has not moved for a while lost its runner (a deploy
     * restarted the worker). Start the runner again; it carries on with what is missing.
     *
     * @return list<string> the programmes restarted
     */
    public function revive(): array
    {
        $restarted = [];
        $ids = $this->context->runAs(null, fn () => Programme::query()->pluck('id')->all(), platform: true);
        foreach ($ids as $id) {
            $state = Cache::get(self::key((string) $id));
            if (! is_array($state) || ($state['status'] ?? '') !== 'running') {
                continue;
            }
            $touched = Carbon::parse($state['touched'] ?? $state['at'] ?? now());
            if ($touched->diffInMinutes(now()) < self::QUIET_MINUTES) {
                continue;
            }
            $lock = Cache::lock(self::key((string) $id).':runner', self::ITEM_SECONDS + 60);
            if (! $lock->get()) {
                continue; // an item is still being made
            }
            $lock->release();
            RunProgrammeBuild::dispatch((string) $id);
            $restarted[] = (string) $id;
        }

        return $restarted;
    }

    /** A short reason HQ can act on (never the AI's text, never learner data). */
    public static function reason(Throwable $e): string
    {
        if ($e instanceof ValidationException) {
            return Str::limit((string) collect($e->errors())->flatten()->first(), 200);
        }
        $m = strtolower($e->getMessage());

        return match (true) {
            str_contains($m, 'overloaded') || str_contains($m, '529') || str_contains($m, '429') || str_contains($m, 'rate') => 'The AI service was busy.',
            str_contains($m, 'timed out') || str_contains($m, 'timeout') || str_contains($m, 'connect') => 'The AI service did not answer in time.',
            str_contains($m, 'credit') || str_contains($m, 'billing') => 'The AI account is out of credit.',
            str_contains($m, 'json') || str_contains($m, 'syntax') => 'The AI\'s draft could not be read.',
            default => 'Something went wrong making this item.',
        };
    }

    /** @param  array<string, mixed>  $state */
    private function save(string $programmeId, array $state): void
    {
        $state['touched'] = now()->toIso8601String();
        Cache::put(self::key($programmeId), $state, now()->addDays(7));
    }

    private function outcome(ProgrammeVersion $version, string $code): object
    {
        $o = DB::table('outcomes')->where('programme_version_id', $version->id)->where('code', $code)->first(['code', 'statement', 'plain_words']);
        if ($o === null) {
            throw ValidationException::withMessages(['outcome' => "{$code} is not in the published curriculum."]);
        }

        return $o;
    }

    /** U6-1: simulators per outcome, at most this many class tasks each. */
    public const SIMS_PER_OUTCOME = 3;

    /**
     * U6-1 (Srini, 18 Dec 2026): the outcome's simulators come from what learners do in class. Each class task in the
     * programme's practicals and workbooks becomes its own job, with variants from the set-up taught in class to the
     * toughest, and names the page it came from. A programme with no material of its own (no module pack) gets one
     * job made from the outcome; a programme with material but nothing for this outcome gets none, with the reason.
     */
    private function simulator(Programme $programme, string $code, User $actor): string
    {
        $o = $this->outcome($programme->published()->firstOrFail(), $code);
        $plain = $o->plain_words ? " (In plain words: {$o->plain_words})" : '';
        $class = ClassTasks::hasMaterial($programme->id) ? $this->classTasks->for($programme, $code) : null;
        // 19 Dec 2026: no material, or material with no practical for this outcome (communication, maths and other
        // fundamentals): make a realistic workplace job for the outcome instead of stopping.
        if ($class === null || $class['tasks'] === []) {
            $a = $this->scenarios->fromDescription($programme, "A realistic job that practises this outcome hands-on: {$o->statement}{$plain}"
                .'. A real South African customer or workplace, a clear fault or task, safe working steps, and a check at the end.', $actor, $code);

            return $a->code;
        }
        $codes = [];
        foreach (array_slice($class['tasks'], 0, self::SIMS_PER_OUTCOME) as $task) {
            // U6-1b: network, Windows and network-building practicals run in their engines, with fresh seeds.
            if (isset(ScenarioStudio::ENGINES[$task['kind']])) {
                $codes[] = $this->scenarios->fromEngine($programme, $task, $code, $actor, $class['excerpts'])->code;

                continue;
            }
            // U6-1c: a coding practical becomes a workbench job, proven by the code runner.
            if ($task['kind'] === 'code' && ($job = $this->scenarios->fromCode($programme, $task, $code, $actor, $class['excerpts'])) !== null) {
                $codes[] = $job->code;

                continue;
            }
            $a = $this->scenarios->fromDescription($programme, "Practise, in a real South African workplace, what the learners did in class: {$task['title']}. {$task['what']} "
                ."It practises the outcome: {$o->statement}{$plain}.", $actor, $code, ['task' => $task, 'excerpts' => $class['excerpts']]);
            $codes[] = $a->code;
        }

        return implode(', ', $codes);
    }

    private function lesson(Programme $programme, string $code, User $actor, bool $videos = true): string
    {
        $version = $programme->published()->firstOrFail();
        $o = $this->outcome($version, $code);
        $a = $this->catalogue->create($version, ['kind' => Activity::LESSON, 'code' => $this->nextCode($version, $programme), 'title' => Str::limit((string) ($o->plain_words ?: $o->statement), 140, ''), 'summary' => Str::limit((string) $o->statement, 480, '…'), 'weight' => 1], [$code], $actor);
        $a = $this->lessons->aiDraft($a, $actor);
        // The presenter video, made in the background when the avatar service is set up and HQ asked for videos now
        // (B2: or later, per lesson in Studio, once the expert has reviewed the script).
        if ($videos && $this->avatar->configured()) {
            $block = collect(LessonStudio::draftOf($a)['blocks'])->firstWhere('type', 'avatar');
            if (is_array($block)) {
                // Marked as being made at once, so "with presenter videos" on Launch does not start a second one.
                Cache::put(MakeAvatarVideo::statusKey($a->id, (string) $block['id']), ['status' => 'making', 'at' => now()->toIso8601String()], now()->addDays(7));
                MakeAvatarVideo::dispatch($a->id, (string) $block['id'], $actor->id);
            }
        }

        return $a->code;
    }

    /**
     * 19 Dec 2026: a topic quiz with fewer than 5 questions: 8 more from the programme's own material, each naming its
     * page, added to the topic's first live lesson as question-bank questions (learners' quizzes draw from them).
     */
    private function quiz(Programme $programme, string $code, User $actor): string
    {
        $version = $programme->published()->firstOrFail();
        $o = $this->outcome($version, $code);
        $areaId = DB::table('outcomes')->where('programme_version_id', $version->id)->where('code', $code)->value('duty_area_id');
        $codes = DB::table('outcomes')->where('duty_area_id', $areaId)->orderBy('position')->pluck('code')->all();
        /** @var Activity $lesson */
        $lesson = Activity::query()->where('programme_version_id', $version->id)->where('kind', Activity::LESSON)->where('status', Activity::PUBLISHED)
            ->whereIn('id', DB::table('activity_outcomes')->whereIn('outcome_code', $codes)->select('activity_id'))->orderBy('code')->firstOrFail();
        // The topic's other live lessons count too (the board adds them up).
        $others = Activity::query()->where('programme_version_id', $version->id)->where('kind', Activity::LESSON)->where('status', Activity::PUBLISHED)->whereKeyNot($lesson->id)
            ->whereIn('id', DB::table('activity_outcomes')->whereIn('outcome_code', $codes)->select('activity_id'))->get()->sum(fn (Activity $a) => self::checks((array) $a->content));
        $draft = LessonStudio::draftOf($lesson);
        $need = Readiness::BANK_PER_TOPIC - $others - self::checks($draft);
        if ($need <= 0) { // written by an earlier build, waiting: put them live, no AI call
            return $this->quizLive($programme, $lesson, $actor)->code;
        }
        $outcomes = DB::table('outcomes')->where('programme_version_id', $version->id)->whereIn('code', $codes)->orderBy('position')->get(['code', 'statement', 'plain_words']);
        $excerpts = app(SourceExcerpts::class)->for($programme->id, $outcomes, [...SourceExcerpts::LESSON_KINDS, 'assessment', 'memo'], 2600);
        $files = array_values(array_unique(array_column($excerpts, 'filename')));
        $asked = array_values(array_filter(array_map(fn ($b) => ($b['type'] ?? '') === 'check' ? (string) ($b['prompt'] ?? '') : null, $draft['blocks'])));
        $add = [];
        for ($call = 0; $call < 3 && $need > 0; $call++) { // up to three calls of 12 per item; Build all again tops up the rest
            $n = min(self::BANK_BATCH, $need);
            $data = $this->ai->json(
                PlainWords::AI_RULES.'You write multiple-choice check questions for South African learners on QCTO occupational programmes. Plain words, short sentences, real South African workplace examples. Never invent facts about laws or standards.',
                "Programme: {$programme->title}\nLesson: {$lesson->title}\nOutcomes:\n".$outcomes->map(fn ($x) => "- {$x->code}: {$x->statement}")->implode("\n")
                ."\n\nReturn {\"questions\": [...]}: {$n} questions spread across the outcomes and across easy, medium and hard, each about a different point. "
                .($asked !== [] ? "Do not repeat or reword these questions already asked:\n- ".implode("\n- ", array_map(fn (string $q) => Str::limit($q, 120, ''), array_slice($asked, -40)))."\n" : '')
                .'Shape: {"prompt":"...","options":["...","...","...","..."],"answer":0,"explain":"why","outcome":"code","source":"file and page"}.'
                .SourceExcerpts::prompt($excerpts).($excerpts === [] ? '' : "\nFor each question:".SourceExcerpts::CITE),
                (int) min(16000, 1200 + 420 * $n),
            );
            $got = 0;
            foreach ((array) ($data['questions'] ?? []) as $q) {
                if (! is_array($q) || trim((string) ($q['prompt'] ?? '')) === '' || count((array) ($q['options'] ?? [])) < 2 || $got >= $n) {
                    continue;
                }
                $source = $files !== [] ? SourceExcerpts::ref($q['source'] ?? null, $files) : null;
                if ($files !== [] && $source === null) {
                    continue; // a question that names no page of the material is left out
                }
                $add[] = ['type' => 'check', 'prompt' => (string) $q['prompt'], 'options' => array_values(array_map('strval', (array) $q['options'])), 'answer' => (int) ($q['answer'] ?? 0),
                    'explain' => (string) ($q['explain'] ?? ''), 'outcome' => in_array($q['outcome'] ?? null, $codes, true) ? $q['outcome'] : null, 'bank' => true, 'source' => $source];
                $asked[] = (string) $q['prompt'];
                $got++;
            }
            $need -= $got;
            if ($got === 0) {
                break;
            }
        }
        if (count($add) < 3) {
            throw ValidationException::withMessages(['quiz' => 'Too few of the questions named a page of the programme\'s material for this topic. Try again, or add the guide or memo in the Pack check.']);
        }
        $saved = $this->lessons->save($lesson, ['blocks' => [...$draft['blocks'], ...$add]], $actor);
        $d = LessonStudio::draftOf($saved);
        $d['review']['en'] = ['ai' => true];
        $saved->update(['draft' => $d]);
        $this->audit->record('activities.quiz_topped_up', $saved, null, ['questions' => count($add), 'outcome' => $o->code], $actor);

        return $this->quizLive($programme, $saved, $actor)->code;
    }

    /**
     * 19 Dec 2026: more scenarios for a topic with fewer than six, each a different job from the ones it has (another
     * customer, fault and setting), alternating practice-level and real-job-level, so the pools give variety.
     */
    private function pool(Programme $programme, string $code, User $actor): string
    {
        $version = $programme->published()->firstOrFail();
        $areaId = DB::table('outcomes')->where('programme_version_id', $version->id)->where('code', $code)->value('duty_area_id');
        $outcomes = DB::table('outcomes')->where('duty_area_id', $areaId)->orderBy('position')->get(['code', 'statement', 'plain_words']);
        $existing = Activity::query()->where('programme_version_id', $version->id)->where('kind', Activity::SCENARIO)->where('status', '<>', 'retired')
            ->whereIn('id', DB::table('activity_outcomes')->whereIn('outcome_code', $outcomes->pluck('code'))->select('activity_id'))->get(['id', 'title', 'difficulty', 'content']);
        $titles = $existing->pluck('title')->all();
        $levels = $existing->map(fn (Activity $a) => $a->level())->countBy()->all();
        $made = [];
        for ($i = $existing->count(); $i < Readiness::POOL; $i++) {
            $o = $outcomes[($i) % max(1, $outcomes->count())];
            // practice counts easy and medium; real jobs count medium and tough: fill whichever side is thinner
            $practice = ($levels['easy'] ?? 0) + ($levels['medium'] ?? 0);
            $job = ($levels['medium'] ?? 0) + ($levels['tough'] ?? 0) + ($levels['expert'] ?? 0);
            $level = $practice <= $job ? 'easy' : 'tough';
            $plain = $o->plain_words ? " (In plain words: {$o->plain_words})" : '';
            $a = $this->scenarios->fromDescription($programme, 'A '.($level === 'easy' ? 'short practice job with a single clear task and hints' : 'demanding real job with a tricky fault, time pressure and an unhappy customer')
                ." that practises this outcome hands-on: {$o->statement}{$plain}. A real South African customer or workplace, safe working steps, and a check at the end. "
                .($titles !== [] ? 'It must be a different job from these (another customer, fault and setting): '.implode('; ', $titles).'.' : ''), $actor, $o->code);
            $a->forceFill(['difficulty' => $level])->save();
            $titles[] = $a->title;
            $levels[$level] = ($levels[$level] ?? 0) + 1;
            $made[] = $a->code;
        }

        return implode(', ', $made);
    }

    /**
     * The topped-up quiz goes live at once in a programme that is live for testing (pilot); otherwise it waits in the
     * lesson's draft for an expert's review and HQ's publish, like any other change to a live lesson.
     */
    private function quizLive(Programme $programme, Activity $lesson, User $actor): Activity
    {
        if (! $programme->refresh()->pilot_live) {
            return $lesson;
        }

        return $this->lessons->publish($lesson->refresh(), $actor);
    }

    private function assessment(Programme $programme, string $code, User $actor): string
    {
        $version = $programme->published()->firstOrFail();
        $o = $this->outcome($version, $code);
        $task = $this->plans->create($version, ['title' => Str::limit("Check {$code}: ".($o->plain_words ?: $o->statement), 190, ''), 'component' => 'knowledge', 'kind' => 'test'], [$code], $actor);

        return $this->fitDraw($this->plans->aiDraft($task, self::QUESTIONS, $actor), $actor)->code;
    }

    /**
     * 19 Dec 2026: a held test (its bank too small for the draw, or questions that can't be used) is made ready:
     * unusable questions are dropped (or linked to the test's only outcome), the bank is topped up with AI from the
     * programme's own material, and the draw is matched to the bank. It goes live with the rest (pilot go-live).
     */
    private function repair(Programme $programme, string $outcome, User $actor): string
    {
        $version = $programme->published()->firstOrFail();
        // The item names the test (builds queued before 19 Dec 2026 name an outcome instead).
        $open = AssessmentTask::query()->where('programme_version_id', $version->id)->where('kind', 'test')->whereNotIn('status', ['published', 'retired'])->get();
        $test = $open->firstWhere('code', $outcome) ?? $open->first(fn (AssessmentTask $t) => in_array($outcome, $t->outcomeCodes(), true));
        if (! $test instanceof AssessmentTask) {
            return $outcome; // already repaired or published
        }
        $outcomes = $test->outcomeCodes();
        $keep = [];
        foreach (AssessmentPlans::draftOf($test)['questions'] as $q) {
            if (($q['outcome'] ?? null) === null && count($outcomes) === 1) {
                $q['outcome'] = $outcomes[0];
            }
            if (QuestionBank::clean([$q], $outcomes)[1] === []) {
                $keep[] = $q;
            }
        }
        $test = $this->plans->save($test, ['questions' => $keep], $actor);
        $have = count(AssessmentPlans::draftOf($test)['questions']);
        if ($have < self::DRAW) {
            $test = $this->plans->aiDraft($test, self::DRAW - $have + 4, $actor);
        }
        $test = $this->fitDraw($test, $actor);
        if (($problems = AssessmentPlans::problems($test)) !== []) {
            throw ValidationException::withMessages(['repair' => $problems]);
        }

        return $test->code;
    }

    /** The draw is the test default (10), or the bank's size when the bank is smaller. */
    private function fitDraw(AssessmentTask $test, User $actor): AssessmentTask
    {
        $d = AssessmentPlans::draftOf($test);
        $count = count($d['questions']);
        if ($count === 0) {
            throw ValidationException::withMessages(['repair' => 'The AI made no usable questions for this test. Add the guide or memo in the Pack check, then build again.']);
        }
        $settings = $d['settings'];
        $pick = (int) ($settings['pick'] ?? self::DRAW);

        return $pick > $count || ! isset($settings['pick']) ? $this->plans->save($test, ['settings' => ['pick' => min(self::DRAW, $count)] + $settings], $actor) : $test;
    }

    /**
     * Tests that cannot go live (held), keyed by one of their outcomes (the build's items are per outcome).
     *
     * @param  list<string>|null  $outcomes
     * @return array<string, string> outcome code => test code
     */
    /**
     * Every test that cannot go live (19 Dec 2026: all of them, the same list the plan counts, not only each outcome's
     * first test), keyed by test code, with the outcome it is shown under.
     *
     * @param  list<string>|null  $outcomes
     * @return array<string, string>
     */
    private function heldTests(Programme $programme, ?array $outcomes = null): array
    {
        return $this->context->runAs(null, function () use ($programme, $outcomes): array {
            $version = $programme->published()->first();
            if (! $version instanceof ProgrammeVersion) {
                return [];
            }
            $out = [];
            foreach (AssessmentTask::query()->where('programme_version_id', $version->id)->where('kind', 'test')->whereNotIn('status', ['published', 'retired'])->orderBy('code')->get() as $t) {
                $codes = $t->outcomeCodes();
                if (AssessmentPlans::problems($t) === [] || ($outcomes !== null && array_intersect($codes, $outcomes) === [])) {
                    continue;
                }
                $out[$t->code] = $codes[0] ?? $t->code;
            }

            return $out;
        }, platform: true);
    }

    private function nextCode(ProgrammeVersion $version, Programme $programme): string
    {
        $n = Activity::query()->where('programme_version_id', $version->id)->where('kind', Activity::LESSON)->count() + 1;
        do {
            $code = sprintf('%s-L%02d', $programme->prefix, $n++);
        } while (Activity::query()->where('programme_version_id', $version->id)->where('code', $code)->exists());

        return $code;
    }

    /**
     * Publishes every item of the programme that a subject expert has reviewed in English and is not live yet.
     *
     * @return array{published: list<string>, waiting: int}
     */
    public function publishReviewed(Programme $programme, User $actor): array
    {
        $board = $this->board($programme);
        $published = [];
        $waiting = 0;
        $seen = [];
        foreach ($board['outcomes'] as $o) {
            foreach (self::KINDS as $k) {
                $item = $o[$k];
                if ($item === null || isset($seen[$item['id']]) || $item['status'] === 'published' && ! $item['changed']) {
                    continue;
                }
                $seen[$item['id']] = true;
                if (! $item['reviewed']) {
                    $waiting++;

                    continue;
                }
                try {
                    $this->context->runAs(null, function () use ($k, $item, $actor): void {
                        if ($k === 'assessment') {
                            $this->plans->publish(AssessmentTask::query()->findOrFail($item['id']), $actor);
                        } elseif ($k === 'lesson') {
                            $this->lessons->publish(Activity::query()->findOrFail($item['id']), $actor);
                        } else {
                            $this->scenarios->publish(Activity::query()->findOrFail($item['id']), $actor);
                        }
                    }, platform: true);
                    $published[] = $item['code'];
                } catch (Throwable $e) {
                    report($e);
                    $waiting++;
                }
            }
        }

        return ['published' => $published, 'waiting' => $waiting];
    }

    /**
     * @return array{id: string, code: string, title: string, status: string, ai: bool, reviewed: bool, changed: bool}
     */
    private static function item(string $id, string $code, string $title, string $status, mixed $draft, mixed $content): array
    {
        $d = is_string($draft) ? json_decode($draft, true) : (array) ($draft ?? []);
        $c = is_string($content) ? json_decode($content, true) : (array) ($content ?? []);
        $review = (array) (($d ?: $c)['review']['en'] ?? []);

        return [
            'id' => $id, 'code' => $code, 'title' => $title, 'status' => $status, 'changed' => ! empty($d) && empty($d['live']), // a pilot's "live" review copy is not a change
            'ai' => ($review['ai'] ?? false) === true, 'reviewed' => isset($review['by']),
            'checks' => self::checks($c), // live questions
            'waiting' => $d !== [] ? max(0, self::checks($d) - self::checks($c)) : 0, // questions written into the draft, not live yet
        ];
    }

    /** @param array<string, mixed> $content */
    private static function checks(array $content): int
    {
        return count(array_filter((array) ($content['blocks'] ?? []), fn ($b) => is_array($b) && ($b['type'] ?? '') === 'check'));
    }
}
