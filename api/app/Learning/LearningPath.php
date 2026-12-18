<?php

declare(strict_types=1);

namespace App\Learning;

use App\Models\Activity;
use App\Models\Attempt;
use App\Models\Cohort;
use App\Models\DutyArea;
use App\Models\Enrolment;
use App\Models\PracticeRun;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Sprint J1, the learning path: a learner's programme as units (the curriculum's modules, e.g. one per unit
 * standard), each in the same rhythm: watch the lessons, practise in the simulators, check with an unlimited
 * practice test, then the unit is done. After every RECAP_EVERY units comes a recap checkpoint that mixes the
 * earlier units and asks the learner's own mistakes first. The order is suggested, never locked.
 *
 * Practice tests are built from the unit's lesson check questions, graded on the server from the English answer
 * key, and never count towards competence or the portfolio of evidence.
 */
final class LearningPath
{
    public const PASS_PRACTICE = 70;

    public const PASS_RECAP = 60;

    public const RECAP_EVERY = 3;

    public const QUESTIONS = 10;

    /** P3-3: the mock summative, drawn from every unit's questions (the question banks included). */
    public const MOCK_QUESTIONS = 30;

    public const PASS_MOCK = 70;

    /** The mock is offered once the programme has at least this many questions. */
    public const MOCK_MIN = 15;

    public const MOCK_MINUTES = 45;

    /** A unit needs at least this many lesson questions before it gets a practice test. */
    public const MIN_POOL = 3;

    /**
     * @return array{progress: int, credits: array{earned: int, total: int}, stops: list<array<string, mixed>>, next: array<string, mixed>|null, units_done: int, units: int}
     */
    public static function for(Enrolment $e): array
    {
        $board = collect(Progress::board($e))->keyBy('id');
        $activities = Progress::activities($e);
        [$areas, $unitOf] = self::units($e);
        $runs = PracticeRun::query()->where('enrolment_id', $e->id)->get();
        $best = fn (string $kind, int $n) => $runs->where('kind', $kind)->where('unit', $n)->max('score');

        $byUnit = $activities->groupBy(fn (Activity $a) => self::unitFor($a, $unitOf));
        $stops = [];
        $creditsTotal = 0;
        $creditsEarned = 0;
        $unitsDone = 0;
        $next = null;
        $numbers = $areas->pluck('number')->all();
        if ($byUnit->has(0)) {
            $numbers[] = 0; // "More practice": activities not linked to a unit's outcome
        }
        foreach ($numbers as $i => $n) {
            $area = $areas->firstWhere('number', $n);
            /** @var Collection<int, Activity> $mine */
            $mine = $byUnit->get($n, collect());
            $row = fn (Activity $a) => $board->get($a->id, []) + ['id' => $a->id];
            $lessons = $mine->where('kind', Activity::LESSON)->values()->map($row)->all();
            $sims = $mine->where('kind', Activity::SCENARIO)->values()->map($row)->all();
            $pool = self::pool($mine->where('kind', Activity::LESSON), 'en')->count();
            $check = $n > 0 && $pool >= self::MIN_POOL
                ? ['questions' => min($pool, self::QUESTIONS), 'best' => $best('practice', $n), 'done' => ($best('practice', $n) ?? 0) >= self::PASS_PRACTICE]
                : null;
            $required = collect([...$lessons, ...$sims])->where('required', true);
            $doneActs = $required->where('status', 'done')->count();
            $steps = $required->count() + ($check ? 1 : 0);
            $doneSteps = $doneActs + ($check && $check['done'] ? 1 : 0);
            $done = $steps > 0 && $doneSteps === $steps;
            $started = $doneSteps > 0 || collect([...$lessons, ...$sims])->contains(fn ($x) => ($x['status'] ?? 'new') !== 'new') || $best('practice', $n) !== null;
            $credits = $area?->credits !== null ? (int) $area->credits : null;
            $creditsTotal += $credits ?? 0;
            if ($done) {
                $creditsEarned += $credits ?? 0;
                $unitsDone += $n > 0 ? 1 : 0;
            }
            $stops[] = [
                'type' => 'unit', 'number' => $n, 'title' => $area?->title, 'credits' => $credits,
                'outcomes' => $area?->outcomes->count() ?? 0, 'lessons' => $lessons, 'simulators' => $sims, 'check' => $check,
                'minutes' => (int) $mine->sum('minutes') + ($check ? 5 : 0),
                'done' => $done, 'started' => $started, 'percent' => $steps > 0 ? (int) floor($doneSteps * 100 / $steps) : 0,
            ];
            $next ??= self::nextIn($n, $lessons, $sims, $check);
            // A recap checkpoint after every few units (not after "More practice", nor after the last unit).
            if ($n > 0 && ($i + 1) % self::RECAP_EVERY === 0 && isset($numbers[$i + 1]) && $numbers[$i + 1] !== 0) {
                $k = intdiv($i + 1, self::RECAP_EVERY);
                $covers = array_slice($numbers, $i + 1 - self::RECAP_EVERY, self::RECAP_EVERY);
                $recapPool = self::pool($activities->filter(fn (Activity $a) => $a->kind === Activity::LESSON && in_array(self::unitFor($a, $unitOf), $covers, true)), 'en')->count();
                if ($recapPool >= self::MIN_POOL) {
                    $b = $best('recap', $k);
                    $recap = ['type' => 'recap', 'number' => $k, 'covers' => $covers, 'questions' => min($recapPool, self::QUESTIONS), 'best' => $b, 'done' => ($b ?? 0) >= self::PASS_RECAP];
                    $stops[] = $recap;
                    if ($next === null && ! $recap['done']) {
                        $next = ['kind' => 'recap', 'checkpoint' => $k, 'title' => null, 'minutes' => 6];
                    }
                }
            }
        }

        // P3-3: the mock summative at the end, like the real one: questions from every unit, timed, practice only.
        $mockPool = self::pool($activities->filter(fn (Activity $a) => $a->kind === Activity::LESSON && self::unitFor($a, $unitOf) > 0), 'en')->count();
        if ($mockPool >= self::MOCK_MIN) {
            $b = $best('mock', 1);
            $stops[] = ['type' => 'mock', 'number' => 1, 'questions' => min($mockPool, self::MOCK_QUESTIONS), 'minutes' => self::MOCK_MINUTES, 'best' => $b, 'done' => ($b ?? 0) >= self::PASS_MOCK];
            if ($next === null && ($b ?? 0) < self::PASS_MOCK) {
                $next = ['kind' => 'mock', 'title' => null, 'minutes' => self::MOCK_MINUTES];
            }
        }

        return [
            'progress' => $e->progress, 'credits' => ['earned' => $creditsEarned, 'total' => $creditsTotal], 'stops' => $stops, 'next' => $next,
            'units_done' => $unitsDone, 'units' => $areas->count(),
        ];
    }

    /**
     * Ten questions for a unit's practice test or a recap checkpoint, in the learner's language. Recaps ask the
     * learner's own earlier mistakes first.
     *
     * @return list<array{key: string, prompt: string, options: list<string>, answer: int, outcome: string|null, explain: string, hint: string|null, lesson: string, source: array<mixed>|null}>
     */
    public static function questions(Enrolment $e, string $kind, int $number, string $locale): array
    {
        $pool = self::poolFor($e, $kind, $number, $locale)->shuffle();
        if ($kind === 'mock') {
            // Spread across the lessons (so across every unit), like the real summative covers the whole programme.
            $byLesson = $pool->groupBy('lesson')->map(fn ($qs) => $qs->values())->values();
            $mixed = [];
            for ($i = 0; count($mixed) < self::MOCK_QUESTIONS && $byLesson->contains(fn ($qs) => isset($qs[$i])); $i++) {
                foreach ($byLesson as $qs) {
                    isset($qs[$i]) && count($mixed) < self::MOCK_QUESTIONS && $mixed[] = $qs[$i];
                }
            }

            return $mixed;
        }
        if ($kind === 'recap') {
            $wrong = PracticeRun::query()->where('enrolment_id', $e->id)->latest('created_at')->limit(50)->pluck('wrong')->flatten()->unique()->flip();
            $pool = $pool->sortBy(fn ($q) => $wrong->has($q['key']) ? 0 : 1)->values();
        }

        return $pool->take(self::QUESTIONS)->values()->all();
    }

    /**
     * Grades a finished practice test or recap on the server (the English answer key) and records it.
     *
     * @param  list<array{key: string, choice: int}>  $answers
     * @return array{score: int, passed: bool, correct: int, total: int, results: list<array{key: string, correct: bool, answer: int}>, unit_done: bool, badge: array<string, mixed>|null}
     */
    public static function submit(Enrolment $e, string $kind, int $number, array $answers, ?\DateTimeInterface $doneAt = null): array
    {
        $key = self::poolFor($e, $kind, $number, 'en')->keyBy('key');
        $results = [];
        foreach ($answers as $a) {
            $q = $key->get($a['key']);
            if ($q === null) {
                throw ValidationException::withMessages(['answers' => 'One of the questions is not part of this test. Start the test again.']);
            }
            $results[] = ['key' => $a['key'], 'correct' => (int) $a['choice'] === $q['answer'], 'answer' => $q['answer']];
        }
        $correct = count(array_filter($results, fn ($r) => $r['correct']));
        $total = max(1, count($results));
        $score = (int) round($correct * 100 / $total);
        $run = new PracticeRun([
            'enrolment_id' => $e->id, 'kind' => $kind, 'unit' => $number, 'score' => $score, 'questions' => $total,
            'wrong' => array_values(array_map(fn ($r) => $r['key'], array_filter($results, fn ($r) => ! $r['correct']))),
        ]);
        // J2: a test taken offline keeps the moment it was taken.
        $run->created_at = $doneAt === null ? now() : Carbon::instance($doneAt);
        $run->save();
        $passed = $score >= match ($kind) {
            'recap' => self::PASS_RECAP, 'mock' => self::PASS_MOCK, default => self::PASS_PRACTICE
        };
        $unitDone = false;
        $badge = null;
        if ($kind === 'practice' && $passed) {
            $stop = collect(self::for($e)['stops'])->first(fn ($s) => $s['type'] === 'unit' && $s['number'] === $number);
            $unitDone = (bool) ($stop['done'] ?? false);
            // J2: a unit done earns a badge the learner can share; it can be checked by its link.
            $badge = $unitDone && is_array($stop) ? UnitBadges::issue($e, $number, (string) ($stop['title'] ?? ''), $stop['credits'] ?? null) : null;
        }

        return ['score' => $score, 'passed' => $passed, 'correct' => $correct, 'total' => count($results), 'results' => $results, 'unit_done' => $unitDone,
            'badge' => $badge === null ? null : UnitBadges::present($badge)];
    }

    /**
     * The "Today" card: the next step, recap cards due, and this week in numbers (counts only).
     *
     * @return array{next: array<string, mixed>|null, cards_due: int, week: array{lessons: int, simulators: int, practice: int|null}, credits: array{earned: int, total: int}, units_done: int, units: int}
     */
    public static function today(Enrolment $e, string $locale): array
    {
        $path = self::for($e);
        $cards = Flashcards::session($e, $locale);
        $since = now()->subDays(7);
        $done = Attempt::query()->where('enrolment_id', $e->id)->where('completed', true)->where('finished_at', '>=', $since)->get(['activity_id', 'result']);
        $kinds = Activity::query()->whereIn('id', $done->pluck('activity_id')->unique())->pluck('kind', 'id');
        $practice = PracticeRun::query()->where('enrolment_id', $e->id)->where('created_at', '>=', $since)->avg('score');

        return [
            'next' => $path['next'], 'cards_due' => count($cards['due']) + count($cards['new']),
            'week' => [
                'lessons' => $done->filter(fn (Attempt $x) => ($kinds[$x->activity_id] ?? '') === Activity::LESSON)->unique('activity_id')->count(),
                'simulators' => $done->filter(fn (Attempt $x) => ($kinds[$x->activity_id] ?? '') === Activity::SCENARIO && (bool) ($x->result['passed'] ?? true))->count(),
                'practice' => $practice === null ? null : (int) round((float) $practice),
            ],
            'credits' => $path['credits'], 'units_done' => $path['units_done'], 'units' => $path['units'],
        ];
    }

    /**
     * Trainer view: where a class's learners are on the path and who has gone quiet for a week or more.
     *
     * @return list<array{number: int, title: string|null, here: int, quiet: int, done: int}>
     */
    public static function forClass(Cohort $c): array
    {
        $enrolments = Enrolment::query()->where('cohort_id', $c->id)->whereIn('status', ['enrolled', 'active', 'completed'])->get();
        $rows = [];
        foreach ($enrolments as $e) {
            $path = self::for($e);
            foreach ($path['stops'] as $s) {
                if ($s['type'] !== 'unit') {
                    continue;
                }
                $rows[$s['number']] ??= ['number' => $s['number'], 'title' => $s['title'], 'here' => 0, 'quiet' => 0, 'done' => 0];
                $rows[$s['number']]['done'] += $s['done'] ? 1 : 0;
            }
            $current = collect($path['stops'])->first(fn ($s) => $s['type'] === 'unit' && ! $s['done']);
            if ($current !== null) {
                $rows[$current['number']]['here']++;
                if ($e->last_activity_at === null || $e->last_activity_at->lt(now()->subDays(7))) {
                    $rows[$current['number']]['quiet']++;
                }
            }
        }
        ksort($rows);
        // "More practice" (0) last.
        if (isset($rows[0])) {
            $more = $rows[0];
            unset($rows[0]);
            $rows[0] = $more;
        }

        return array_values($rows);
    }

    /**
     * J2: everything the phone needs to run practice tests and recaps with no signal: each unit's and each recap's
     * questions. Only content (no progress), so the offline pack changes only when the content changes.
     *
     * @return array{units: array<int, array{title: string, credits: int|null, lessons: list<string>, simulators: list<string>, questions: list<array<string, mixed>>}>, recaps: array<int, array{covers: list<int>, questions: list<array<string, mixed>>}>}
     */
    public static function offline(Enrolment $e, string $locale): array
    {
        $activities = Progress::activities($e);
        [$areas, $unitOf] = self::units($e);
        $byUnit = $activities->groupBy(fn (Activity $a) => self::unitFor($a, $unitOf));
        $units = [];
        foreach ($areas as $area) {
            $mine = $byUnit->get($area->number, collect());
            $pool = self::pool($mine->where('kind', Activity::LESSON), $locale);
            $units[$area->number] = [
                'title' => $area->title, 'credits' => $area->credits,
                'lessons' => $mine->where('kind', Activity::LESSON)->pluck('id')->values()->all(),
                'simulators' => $mine->where('kind', Activity::SCENARIO)->pluck('id')->values()->all(),
                'questions' => $pool->count() >= self::MIN_POOL ? $pool->all() : [],
            ];
        }
        // Recaps where the path has them: after every few units, not after the last one.
        $numbers = $areas->pluck('number')->all();
        $recaps = [];
        foreach ($numbers as $i => $n) {
            if (($i + 1) % self::RECAP_EVERY === 0 && isset($numbers[$i + 1])) {
                $covers = array_slice($numbers, $i + 1 - self::RECAP_EVERY, self::RECAP_EVERY);
                $pool = collect($covers)->flatMap(fn ($c) => $units[$c]['questions'] ?? []);
                if ($pool->count() >= self::MIN_POOL) {
                    $recaps[intdiv($i + 1, self::RECAP_EVERY)] = ['covers' => $covers, 'questions' => $pool->values()->all()];
                }
            }
        }

        return ['units' => $units, 'recaps' => $recaps];
    }

    /**
     * U2-2: each unit's question pool (lesson check questions, in the learner's language where reviewed) and its
     * published simulators, for the mid-course and final assessments.
     *
     * @return array{units: list<array{number: int, title: string}>, pools: array<int, Collection<int, array{key: string, prompt: string, options: list<string>, answer: int, outcome: string|null, explain: string, hint: string|null, lesson: string, source: array<mixed>|null}>>, sims: array<int, list<Activity>>}
     */
    public static function unitPools(Enrolment $e, string $locale): array
    {
        $activities = Progress::activities($e);
        [$areas, $unitOf] = self::units($e);
        $units = [];
        $pools = [];
        $sims = [];
        foreach ($areas->filter(fn (DutyArea $a) => $a->number > 0) as $a) {
            $units[] = ['number' => (int) $a->number, 'title' => (string) $a->title];
        }
        foreach ($units as $u) {
            $n = $u['number'];
            $mine = $activities->filter(fn (Activity $a) => self::unitFor($a, $unitOf) === $n);
            $pools[$n] = self::pool($mine->filter(fn (Activity $a) => $a->kind === Activity::LESSON), $locale);
            $sims[$n] = array_values($mine->filter(fn (Activity $a) => $a->kind === Activity::SCENARIO)->all());
        }

        return ['units' => $units, 'pools' => $pools, 'sims' => $sims];
    }

    /**
     * @return array{0: Collection<int, DutyArea>, 1: array<string, int>} the units, and each outcome code's unit number
     */
    private static function units(Enrolment $e): array
    {
        $areas = DutyArea::query()->where('programme_version_id', $e->programme_version_id)->orderBy('number')->with('outcomes:id,duty_area_id,code')->get();
        $unitOf = [];
        foreach ($areas as $a) {
            foreach ($a->outcomes as $o) {
                $unitOf[$o->code] = $a->number;
            }
        }

        return [$areas, $unitOf];
    }

    /** @param array<string, int> $unitOf */
    private static function unitFor(Activity $a, array $unitOf): int
    {
        $units = array_values(array_filter(array_map(fn ($c) => $unitOf[$c] ?? null, $a->outcomeCodes())));

        return $units === [] ? 0 : min($units);
    }

    /**
     * @param  list<array<string, mixed>>  $lessons
     * @param  list<array<string, mixed>>  $sims
     * @param  array<string, mixed>|null  $check
     * @return array<string, mixed>|null
     */
    private static function nextIn(int $n, array $lessons, array $sims, ?array $check): ?array
    {
        foreach ([...$lessons, ...$sims] as $x) {
            if (($x['required'] ?? true) && ($x['status'] ?? 'new') !== 'done') {
                return ['kind' => $x['kind'], 'id' => $x['id'], 'title' => $x['title'], 'minutes' => $x['minutes'], 'unit' => $n, 'started' => ($x['status'] ?? 'new') === 'started'];
            }
        }
        if ($check !== null && ! $check['done']) {
            return ['kind' => 'practice', 'unit' => $n, 'title' => null, 'minutes' => 5];
        }

        return null;
    }

    /** @return Collection<int, array{key: string, prompt: string, options: list<string>, answer: int, outcome: string|null, explain: string, hint: string|null, lesson: string, source: array<mixed>|null}> */
    private static function poolFor(Enrolment $e, string $kind, int $number, string $locale): Collection
    {
        $activities = Progress::activities($e)->where('kind', Activity::LESSON);
        [$areas, $unitOf] = self::units($e);
        if ($kind === 'practice') {
            $units = [$number];
        } elseif ($kind === 'mock') {
            $units = array_values(array_filter($areas->pluck('number')->all(), fn ($n) => $n > 0));
        } else {
            $numbers = $areas->pluck('number')->all();
            $units = array_slice($numbers, ($number - 1) * self::RECAP_EVERY, self::RECAP_EVERY);
        }
        $pool = self::pool($activities->filter(fn (Activity $a) => in_array(self::unitFor($a, $unitOf), $units, true)), $locale);
        if ($pool->count() < ($kind === 'mock' ? self::MOCK_MIN : self::MIN_POOL) || $units === [] || $units === [0]) {
            throw ValidationException::withMessages(['unit' => 'This part has no practice questions yet.']);
        }

        return $pool;
    }

    /**
     * Every check question in these lessons, in the learner's language where a reviewed translation exists.
     *
     * @param  Collection<int, Activity>  $lessons
     * @return Collection<int, array{key: string, prompt: string, options: list<string>, answer: int, outcome: string|null, explain: string, hint: string|null, lesson: string, source: array<mixed>|null}>
     */
    private static function pool(Collection $lessons, string $locale): Collection
    {
        return $lessons->flatMap(function (Activity $a) use ($locale) {
            $served = $locale === 'en' || isset($a->content['review'][$locale]['by']) ? $locale : 'en';

            return collect(LessonContent::localise($a->content ?? [], $served))
                ->filter(fn ($b) => ($b['type'] ?? '') === 'check' && ($b['id'] ?? '') !== '' && count((array) ($b['options'] ?? [])) >= 2)
                ->map(fn ($b) => [
                    'key' => $a->id.':'.$b['id'], 'prompt' => (string) $b['prompt'], 'options' => array_values(array_map('strval', (array) $b['options'])),
                    'answer' => (int) $b['answer'], 'outcome' => isset($b['outcome']) && is_string($b['outcome']) ? $b['outcome'] : null, 'explain' => (string) ($b['explain'] ?? ''), 'hint' => isset($b['hint']) && $b['hint'] !== '' ? (string) $b['hint'] : null, 'lesson' => $a->title,
                    'source' => is_array($b['source'] ?? null) ? $b['source'] : null, // U6-3: the page of the material it tests
                ]);
        })->values();
    }
}
