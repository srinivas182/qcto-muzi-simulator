<?php

declare(strict_types=1);

namespace App\Learning;

use App\Assessment\Accommodations;
use App\Audit\AuditLogger;
use App\Models\Activity;
use App\Models\Attempt;
use App\Models\CourseAssessment;
use App\Models\Enrolment;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * U2-2 (Srini, 15 Dec 2026): the mid-course and final assessments, made automatically from the programme.
 *
 * - **Blueprint:** Part A draws its questions evenly over the units it covers (mid: the first half of the units;
 *   final: all of them), from each unit's lesson questions; a retake prefers questions the learner hasn't had. Part B
 *   is one (mid) or two (final) real jobs the learner hasn't done as a real job yet, from those units.
 * - **Fresh and timed:** every attempt is a new paper; the time is Part A's minutes plus each job's time. The answer
 *   key stays on the server.
 * - **Marks:** Part A and Part B count half each. Pass: 70% overall AND at least 50% in every unit of Part A.
 * - **Retake:** three days after a fail; once passed, it is done.
 * - **Plan:** the units under 70% in Part A, or whose job failed, with what to revise.
 * The full record (paper, marks per unit, jobs, times) is kept for the provider reports.
 */
final class CourseAssessments
{
    public const STAGES = [
        'mid' => ['questions' => 20, 'minutes' => 30, 'jobs' => 1],
        'final' => ['questions' => 30, 'minutes' => 45, 'jobs' => 2],
    ];

    public const PASS = 70;

    public const AREA_MIN = 50;

    public const RETAKE_DAYS = 3;

    /** Time for each Part B job, on top of Part A's. */
    public const JOB_MINUTES = 25;

    /** Fewest Part A questions a stage needs before it is offered. */
    public const MIN_QUESTIONS = 8;

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Both stages for the learner: what they cover, whether they can start, every attempt, the best.
     *
     * @return list<array<string, mixed>>
     */
    public function overview(Enrolment $e): array
    {
        $data = LearningPath::unitPools($e, 'en');
        $out = [];
        foreach (array_keys(self::STAGES) as $stage) {
            $units = self::unitsFor($stage, $data['units']);
            $questions = array_sum(array_map(fn (int $n) => $data['pools'][$n]->count(), $units));
            $attempts = CourseAssessment::query()->where('enrolment_id', $e->id)->where('stage', $stage)->orderBy('attempt')->get()->map(fn (CourseAssessment $a) => $this->refresh($a));
            $passed = $attempts->first(fn (CourseAssessment $a) => $a->passed === true);
            $open = $attempts->first(fn (CourseAssessment $a) => $a->finished_at === null);
            $last = $attempts->last();
            $retake = $last !== null && $last->passed === false && $last->finished_at !== null ? $last->finished_at->copy()->addDays(self::RETAKE_DAYS) : null;
            $out[] = [
                // Story 3 (30 Dec 2026): the learner's accommodations hold here too (extra time on Part A, read-aloud).
                'stage' => $stage, 'units' => $units, 'questions' => min($questions, self::STAGES[$stage]['questions']), 'minutes' => Accommodations::minutes(self::STAGES[$stage]['minutes'], $e),
                'extra_time' => Accommodations::of($e)['extra_time'], 'read_aloud' => Accommodations::of($e)['read_aloud'],
                'jobs' => self::STAGES[$stage]['jobs'], 'available' => $questions >= self::MIN_QUESTIONS,
                'passed' => $passed !== null, 'open' => $open?->id, 'next_try_at' => $retake !== null && $retake->isFuture() ? $retake->toIso8601String() : null,
                'best' => $attempts->whereNotNull('score')->max('score'),
                'attempts' => $attempts->map(fn (CourseAssessment $a) => self::summary($a))->values()->all(),
            ];
        }

        return $out;
    }

    /** Start an attempt (or return the open one). */
    public function start(Enrolment $e, string $stage, User $actor): CourseAssessment
    {
        if (! isset(self::STAGES[$stage])) {
            throw ValidationException::withMessages(['stage' => 'Choose the mid-course or the final assessment.']);
        }
        $attempts = CourseAssessment::query()->where('enrolment_id', $e->id)->where('stage', $stage)->orderBy('attempt')->get()->map(fn (CourseAssessment $a) => $this->refresh($a));
        $open = $attempts->first(fn (CourseAssessment $a) => $a->finished_at === null);
        if ($open !== null) {
            return $open;
        }
        if ($attempts->contains(fn (CourseAssessment $a) => $a->passed === true)) {
            throw ValidationException::withMessages(['stage' => 'You have already passed this assessment.']);
        }
        $last = $attempts->last();
        if ($last !== null && $last->finished_at !== null && $last->finished_at->copy()->addDays(self::RETAKE_DAYS)->isFuture()) {
            throw ValidationException::withMessages(['stage' => 'You can try again on '.$last->finished_at->copy()->addDays(self::RETAKE_DAYS)->toDateString().'. Use the time to revise the plan.']);
        }
        $data = LearningPath::unitPools($e, 'en');
        $units = self::unitsFor($stage, $data['units']);
        $seen = $attempts->flatMap(fn (CourseAssessment $a) => array_column($a->paper, 'key'))->flip();
        $paper = self::blueprint($units, $data['pools'], self::STAGES[$stage]['questions'], $seen, $e->id.$stage.($attempts->count() + 1));
        if (count($paper) < self::MIN_QUESTIONS) {
            throw ValidationException::withMessages(['stage' => 'This assessment has too few questions yet. Your provider has been told.']);
        }
        $jobs = $this->unseenJobs($e, $units, $data['sims'], self::STAGES[$stage]['jobs'], $attempts);
        $minutes = Accommodations::minutes(self::STAGES[$stage]['minutes'], $e) + self::JOB_MINUTES * count($jobs);
        $a = CourseAssessment::query()->create([
            'enrolment_id' => $e->id, 'stage' => $stage, 'attempt' => $attempts->count() + 1, 'paper' => $paper, 'jobs' => $jobs,
            'started_at' => now(), 'deadline_at' => now()->addMinutes($minutes),
        ]);
        $this->audit->record('course_assessment.started', $a, null, ['stage' => $stage, 'attempt' => $a->attempt, 'questions' => count($paper), 'jobs' => count($jobs)], $actor);

        return $a;
    }

    /**
     * The paper for the learner's device: Part A questions (no answers) and Part B jobs with their state.
     *
     * @return array<string, mixed>
     */
    public function paper(CourseAssessment $a, string $locale): array
    {
        $a = $this->refresh($a);
        $data = LearningPath::unitPools($a->enrolment, $locale);
        $byKey = collect($data['pools'])->flatten(1)->keyBy('key');

        return self::summary($a) + [
            'seconds_left' => max(0, (int) now()->diffInSeconds($a->deadline_at, false)),
            'extra_time' => Accommodations::of($a->enrolment)['extra_time'], 'read_aloud' => Accommodations::of($a->enrolment)['read_aloud'],
            'questions' => $a->a_submitted_at !== null ? [] : array_values(array_filter(array_map(function (array $p) use ($byKey) {
                $q = $byKey->get($p['key']);

                return $q === null ? null : ['key' => $p['key'], 'unit' => $p['unit'], 'prompt' => $q['prompt'], 'options' => $q['options']];
            }, $a->paper))),
        ];
    }

    /**
     * Mark Part A on the server.
     *
     * @param  list<array{key: string, choice: int}>  $answers
     */
    public function submitA(CourseAssessment $a, array $answers, User $actor): CourseAssessment
    {
        $a = $this->refresh($a);
        if ($a->finished_at !== null || $a->a_submitted_at !== null) {
            throw ValidationException::withMessages(['answers' => 'Part A is already handed in.']);
        }
        $late = now()->gt($a->deadline_at->copy()->addMinutes(2));
        $key = LearningPath::unitPools($a->enrolment, 'en')['pools'];
        $byKey = collect($key)->flatten(1)->keyBy('key');
        $given = collect($answers)->keyBy('key');
        $part = [];
        $kept = [];
        foreach ($a->paper as $p) {
            $u = (string) $p['unit'];
            $part[$u] ??= [0, 0];
            $part[$u][1]++;
            $q = $byKey->get($p['key']);
            $choice = $given->get($p['key'])['choice'] ?? null;
            $right = ! $late && $q !== null && $choice !== null && (int) $choice === $q['answer'];
            $right && $part[$u][0]++;
            $kept[] = ['key' => (string) $p['key'], 'unit' => (int) $p['unit'], 'choice' => $choice === null ? null : (int) $choice, 'right' => $right]; // U5-4a
        }
        $right = array_sum(array_column($part, 0));
        $asked = max(1, array_sum(array_column($part, 1)));
        $a->fill(['part_a' => $part, 'answers' => $kept, 'a_score' => (int) round(100 * $right / $asked), 'a_submitted_at' => now()])->save();
        $this->audit->record('course_assessment.part_a', $a, null, ['score' => $a->a_score, 'late' => $late], $actor);

        return $this->refresh($a);
    }

    /**
     * Part B from the learner's real jobs in the attempt's window; concludes the attempt when both parts are in, or
     * when time is up (an unanswered Part A or an undone job scores 0).
     */
    public function refresh(CourseAssessment $a): CourseAssessment
    {
        if ($a->finished_at !== null) {
            return $a;
        }
        $ids = array_column($a->jobs, 'id');
        $runs = Attempt::query()->where('enrolment_id', $a->enrolment_id)->whereIn('activity_id', $ids)->where('mode', 'job')->where('completed', true)
            ->whereBetween('finished_at', [$a->started_at, $a->deadline_at->copy()->addMinutes(2)])->get();
        $part = [];
        foreach ($ids as $id) {
            $best = $runs->where('activity_id', $id)->sortByDesc('score')->first();
            $part[$id] = ['score' => $best?->score, 'passed' => (bool) ($best?->result['passed'] ?? false), 'seconds' => $best?->duration_seconds];
        }
        $jobsDone = $ids === [] || count(array_filter($part, fn ($j) => $j['score'] !== null)) === count($ids);
        $over = now()->gt($a->deadline_at->copy()->addMinutes(2));
        $a->part_b = $part;
        $a->b_score = $ids === [] ? null : (int) round(array_sum(array_map(fn ($j) => (int) ($j['score'] ?? 0), $part)) / count($ids));
        if (($a->a_submitted_at !== null && $jobsDone) || $over) {
            $aScore = $a->a_score ?? 0;
            $score = $a->b_score === null ? $aScore : (int) round(($aScore + $a->b_score) / 2);
            $areasOk = $a->part_a !== null && collect($a->part_a)->every(fn (array $x) => $x[1] === 0 || 100 * $x[0] / $x[1] >= self::AREA_MIN);
            $a->fill(['a_score' => $aScore, 'score' => $score, 'passed' => $score >= self::PASS && $areasOk, 'finished_at' => now()]);
        }
        if ($a->isDirty()) {
            $a->save();
        }

        return $a;
    }

    /** U5-4a: a short paper reference for reports ("MID-7F2A"), the same for one attempt every time. */
    public static function paperId(CourseAssessment $a): string
    {
        return strtoupper($a->stage).'-'.strtoupper(substr(str_replace('-', '', $a->id), 0, 4));
    }

    /**
     * U5-4a (preview T3): one attempt's paper for the provider: each Part A question with its topic, the learner's
     * answer and whether it was right (and the right answer), the score by topic, and Part B's jobs.
     *
     * @return array<string, mixed>
     */
    public function staffPaper(CourseAssessment $a): array
    {
        $a = $this->refresh($a);
        $data = LearningPath::unitPools($a->enrolment, 'en');
        $byKey = collect($data['pools'])->flatten(1)->keyBy('key');
        $titles = collect($data['units'])->pluck('title', 'number');
        $answers = collect((array) $a->answers)->keyBy('key');
        $questions = [];
        foreach ($a->paper as $i => $p) {
            $q = $byKey->get($p['key']);
            $given = $answers->get($p['key']);
            $choice = $given['choice'] ?? null;
            $questions[] = ['n' => $i + 1, 'unit' => (int) $p['unit'], 'outcome' => $q['outcome'] ?? null, 'prompt' => (string) ($q['prompt'] ?? ''),
                'answer' => $choice === null ? null : (string) ($q['options'][$choice] ?? ''), 'right_answer' => $q === null ? null : (string) ($q['options'][$q['answer']] ?? ''),
                'right' => $given === null ? null : (bool) $given['right']];
        }

        $summary = self::summary($a);
        $unitTitles = [];
        foreach ($summary['part_a']['units'] as $u) {
            $unitTitles[(string) $u['unit']] = (string) ($titles[$u['unit']] ?? '');
        }

        return $summary + ['answers_kept' => $a->answers !== null, 'items' => $questions, 'unit_titles' => $unitTitles];
    }

    /**
     * What the learner (and later the provider report) sees of an attempt: marks per part and per unit, jobs, time,
     * the result and the plan for weak areas. Never the answers.
     *
     * @return array<string, mixed>
     */
    public static function summary(CourseAssessment $a): array
    {
        $units = collect((array) $a->part_a)->map(fn (array $x, string|int $u) => ['unit' => (int) $u, 'right' => $x[0], 'asked' => $x[1], 'percent' => $x[1] > 0 ? (int) round(100 * $x[0] / $x[1]) : null])->values();
        $failedJobUnits = collect($a->jobs)->filter(fn (array $j) => ! ($a->part_b[$j['id']]['passed'] ?? false))->pluck('unit');
        $weak = $a->finished_at === null ? [] : $units->filter(fn (array $u) => ($u['percent'] ?? 0) < self::PASS)->pluck('unit')->merge($failedJobUnits)->unique()->sort()->values()->all();

        return [
            'id' => $a->id, 'paper' => self::paperId($a), 'stage' => $a->stage, 'attempt' => $a->attempt, 'question_count' => count($a->paper), 'started_at' => $a->started_at->toIso8601String(), 'deadline_at' => $a->deadline_at->toIso8601String(),
            'a_submitted' => $a->a_submitted_at !== null, 'finished' => $a->finished_at !== null,
            'minutes_taken' => $a->finished_at === null ? null : max(1, (int) ceil($a->started_at->diffInSeconds($a->finished_at) / 60)),
            'part_a' => ['score' => $a->a_score, 'units' => $units->all()],
            'part_b' => ['score' => $a->b_score, 'jobs' => array_map(fn (array $j) => $j + ($a->part_b[$j['id']] ?? ['score' => null, 'passed' => false, 'seconds' => null]), $a->jobs)],
            'score' => $a->score, 'passed' => $a->passed, 'weak_units' => $weak,
            'next_try_at' => $a->passed === false && $a->finished_at !== null ? $a->finished_at->copy()->addDays(self::RETAKE_DAYS)->toIso8601String() : null,
        ];
    }

    /**
     * @param  list<array{number: int, title: string}>  $units
     * @return list<int>
     */
    private static function unitsFor(string $stage, array $units): array
    {
        $numbers = array_column($units, 'number');

        return $stage === 'mid' ? array_slice($numbers, 0, max(1, (int) ceil(count($numbers) / 2))) : $numbers;
    }

    /**
     * Part A: the questions shared evenly over the units (a unit with too few gives its share to the others), questions
     * not seen in earlier attempts first, in a seeded random order.
     *
     * @param  list<int>  $units
     * @param  array<int, Collection<int, array{key: string, prompt: string, options: list<string>, answer: int, outcome: string|null, explain: string, hint: string|null, lesson: string, source: array<mixed>|null}>>  $pools
     * @param  Collection<string, int>  $seen
     * @return list<array{key: string, unit: int}>
     */
    private static function blueprint(array $units, array $pools, int $total, Collection $seen, string $seed): array
    {
        $ranked = [];
        foreach ($units as $n) {
            $ranked[$n] = collect($pools[$n] ?? [])->sortBy(fn (array $q) => ($seen->has($q['key']) ? '1' : '0').hash('xxh64', $seed.$q['key']))->pluck('key')->values()->all();
        }
        $paper = [];
        // Round robin over the units, so every unit gets its fair share and a short unit gives way.
        for ($i = 0; count($paper) < $total; $i++) {
            $added = false;
            foreach ($units as $n) {
                if (isset($ranked[$n][$i]) && count($paper) < $total) {
                    $paper[] = ['key' => $ranked[$n][$i], 'unit' => $n];
                    $added = true;
                }
            }
            if (! $added) {
                break;
            }
        }
        usort($paper, fn ($x, $y) => strcmp(hash('xxh64', $seed.'o'.$x['key']), hash('xxh64', $seed.'o'.$y['key'])));

        return $paper;
    }

    /**
     * Part B: real jobs the learner hasn't done as a real job (nor in an earlier attempt), from different units.
     *
     * @param  list<int>  $units
     * @param  array<int, list<Activity>>  $sims
     * @param  Collection<int, CourseAssessment>  $attempts
     * @return list<array{id: string, unit: int, title: string}>
     */
    private function unseenJobs(Enrolment $e, array $units, array $sims, int $count, Collection $attempts): array
    {
        $done = Attempt::query()->where('enrolment_id', $e->id)->where('mode', 'job')->pluck('activity_id')->flip();
        $before = $attempts->flatMap(fn (CourseAssessment $a) => array_column($a->jobs, 'id'))->flip();
        $candidates = [];
        foreach ($units as $n) {
            foreach ($sims[$n] ?? [] as $s) {
                $candidates[] = ['id' => $s->id, 'unit' => $n, 'title' => $s->title, 'rank' => ($done->has($s->id) ? 2 : 0) + ($before->has($s->id) ? 1 : 0), 'h' => hash('xxh64', $e->id.$s->id.$attempts->count()),
                    // U6-3: Part B prefers jobs built from the class practicals, so the final tests what was practised in class.
                    'class' => is_array($s->content['source'] ?? null) ? 0 : 1];
            }
        }
        usort($candidates, fn ($x, $y) => $x['rank'] <=> $y['rank'] ?: $x['class'] <=> $y['class'] ?: strcmp($x['h'], $y['h']));
        $picked = [];
        $usedUnits = [];
        foreach ([true, false] as $spread) { // first one job per unit, then fill up
            foreach ($candidates as $c) {
                if (count($picked) >= $count) {
                    break 2;
                }
                if (isset($picked[$c['id']]) || ($spread && isset($usedUnits[$c['unit']]))) {
                    continue;
                }
                $picked[$c['id']] = ['id' => $c['id'], 'unit' => $c['unit'], 'title' => $c['title']];
                $usedUnits[$c['unit']] = true;
            }
        }

        return array_values($picked);
    }
}
