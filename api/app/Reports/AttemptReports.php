<?php

declare(strict_types=1);

namespace App\Reports;

use App\Learning\CourseAssessments;
use App\Learning\LearningPath;
use App\Models\Activity;
use App\Models\Attempt;
use App\Models\Cohort;
use App\Models\CourseAssessment;
use App\Models\Enrolment;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * U3-2 (Srini, 15 Dec 2026): what a training provider reports on. "How many times the learner tried, each time what was
 * the simulator for the job and its marks, the consolidated marks; the same for the mid and final assessments: each
 * assessment's jobs, questions, time taken, score, every attempt, consolidated."
 *
 * - Simulator tries: every practice and real-job run (date, job, skill, level, time against the limit, ran out of
 *   time, left the screen, score, passed, criteria right first time by outcome).
 * - Topics: per unit, the tries and the best real job.
 * - Consolidated mark (approved 15 Dec 2026): the best real job in each topic that has simulators, averaged over those
 *   topics (a topic with no real job yet counts 0); the mid-course and final are shown apart, with their best attempt.
 */
final class AttemptReports
{
    /** @return array<string, mixed> */
    public function learner(Enrolment $e, ?CarbonInterface $from = null, ?CarbonInterface $to = null): array
    {
        $data = LearningPath::unitPools($e, 'en');
        $unitOf = [];
        foreach ($data['sims'] as $n => $sims) {
            foreach ($sims as $s) {
                $unitOf[$s->id] = $n;
            }
        }
        $activities = Activity::query()->whereIn('id', array_keys($unitOf))->get(['id', 'title', 'content', 'family'])->keyBy('id');
        $runs = Attempt::query()->where('enrolment_id', $e->id)->whereIn('mode', ['practice', 'job'])->whereNotNull('finished_at')
            ->when($from !== null, fn ($q) => $q->where('finished_at', '>=', $from))->when($to !== null, fn ($q) => $q->where('finished_at', '<=', $to)) // U5-4b: a date range
            ->orderByDesc('finished_at')->get();
        $tries = $runs->map(fn (Attempt $a) => self::run($a, $activities->get($a->activity_id), $unitOf[$a->activity_id] ?? 0))->values();
        $topics = [];
        foreach ($data['units'] as $u) {
            if (($data['sims'][$u['number']] ?? []) === []) {
                continue;
            }
            $mine = $tries->where('unit', $u['number']);
            $jobs = $mine->where('mode', 'job');
            $scored = $jobs->whereNotNull('score')->sortBy('at');
            $topics[] = ['unit' => $u['number'], 'title' => $u['title'], 'practice' => $mine->where('mode', 'practice')->count(), 'jobs' => $jobs->count(),
                'best_job' => $jobs->max('score'), 'passed' => $jobs->contains('passed', true),
                // U5-4a (preview T2): the average, the first real job (for the trend) and the highest level passed.
                'avg_job' => $scored->isEmpty() ? null : (int) round((float) $scored->avg('score')), 'first_job' => $scored->first()['score'] ?? null,
                'level' => $jobs->where('passed', true)->max('level')];
        }
        $service = app(CourseAssessments::class);
        $assessments = CourseAssessment::query()->where('enrolment_id', $e->id)
            ->when($from !== null, fn ($q) => $q->where('started_at', '>=', $from))->when($to !== null, fn ($q) => $q->where('started_at', '<=', $to))
            ->orderBy('stage')->orderBy('attempt')->get()
            ->map(fn (CourseAssessment $a) => CourseAssessments::summary($service->refresh($a)))->values();

        // U5-4a: outcomes right first time over every try, weakest first.
        $weak = [];
        foreach ($tries as $t) {
            foreach ($t['criteria'] as $c) {
                $weak[$c['outcome']] ??= ['outcome' => $c['outcome'], 'right' => 0, 'total' => 0];
                $weak[$c['outcome']]['right'] += $c['right'];
                $weak[$c['outcome']]['total'] += $c['total'];
            }
        }
        $weak = array_values(array_map(fn (array $w) => $w + ['percent' => $w['total'] > 0 ? (int) round(100 * $w['right'] / $w['total']) : 0], $weak));
        usort($weak, fn (array $a, array $b) => $a['percent'] <=> $b['percent']);

        return [
            'weak' => array_slice($weak, 0, 6),
            'consolidated' => self::consolidated($topics),
            'topics' => $topics,
            'simulators' => $tries->all(),
            'assessments' => $assessments->all(),
            'mid' => self::best($assessments, 'mid'),
            'final' => self::best($assessments, 'final'),
        ];
    }

    /**
     * The class marks book: one row per learner.
     *
     * @return list<array<string, mixed>>
     */
    public function cohort(Cohort $cohort): array
    {
        $rows = [];
        foreach (Enrolment::query()->with('learner')->where('cohort_id', $cohort->id)->whereIn('status', Enrolment::CURRENT)->get() as $e) {
            $r = $this->learner($e);
            /** @var Collection<int, array<string, mixed>> $sims */
            $sims = new Collection($r['simulators']);
            $rows[] = [
                'enrolment_id' => $e->id, 'name' => $e->learner->fullName(),
                'consolidated' => $r['consolidated']['mark'], 'topics_passed' => count(array_filter($r['topics'], fn (array $t) => $t['passed'])), 'topics' => count($r['topics']),
                'practice_tries' => $sims->where('mode', 'practice')->count(), 'job_tries' => $sims->where('mode', 'job')->count(), 'jobs_passed' => $sims->where('mode', 'job')->where('passed', true)->count(),
                'mid' => $r['mid'], 'final' => $r['final'], 'last_active' => $e->last_activity_at?->toIso8601String(),
            ];
        }
        usort($rows, fn (array $a, array $b) => strnatcasecmp($a['name'], $b['name']));

        return $rows;
    }

    /**
     * U5-4b (approved preview T4, "Build a report"): one class over a date range: per learner the simulator tries, real
     * jobs passed of tried, best and average real job, level reached, the mid-course and final (tries and best), time in
     * simulators, the consolidated mark and a status; the class row; and the real jobs the class finds hardest.
     *
     * @return array{rows: list<array<string, mixed>>, totals: array<string, mixed>, hardest: list<array<string, mixed>>}
     */
    public function consolidatedClass(Cohort $cohort, ?CarbonInterface $from = null, ?CarbonInterface $to = null): array
    {
        $rows = [];
        $jobs = [];
        foreach (Enrolment::query()->with('learner')->where('cohort_id', $cohort->id)->whereIn('status', Enrolment::CURRENT)->get() as $e) {
            $r = $this->learner($e, $from, $to);
            /** @var Collection<int, array<string, mixed>> $sims */
            $sims = new Collection($r['simulators']);
            $real = $sims->where('mode', 'job');
            $scored = $real->whereNotNull('score');
            $list = $r['assessments'];
            $last = $list === [] ? null : $list[count($list) - 1];
            $status = $r['final']['passed'] ? 'ready'
                : (is_array($last) && $last['passed'] === false && $last['next_try_at'] !== null ? 'retake'
                    : (($r['consolidated']['mark'] ?? 0) < 50 && $real->isNotEmpty() || $e->last_activity_at === null || $e->last_activity_at->lt(now()->subDays(7)) ? 'at_risk' : 'on_track'));
            $rows[] = [
                'enrolment_id' => $e->id, 'name' => $e->learner->fullName(),
                'sim_tries' => $sims->count(), 'job_tries' => $real->count(), 'jobs_passed' => $real->where('passed', true)->count(),
                'best_job' => $scored->max('score'), 'avg_job' => $scored->isEmpty() ? null : (int) round((float) $scored->avg('score')),
                'level' => $real->where('passed', true)->max('level'), 'seconds' => (int) $sims->sum('seconds'),
                'mid' => $r['mid'], 'final' => $r['final'], 'consolidated' => $r['consolidated']['mark'],
                'status' => $status, 'retake_on' => $status === 'retake' && is_array($last) ? $last['next_try_at'] : null,
            ];
            foreach ($real as $t) {
                $jobs[$t['activity_id']] ??= ['activity_id' => $t['activity_id'], 'title' => $t['title'], 'unit' => $t['unit'], 'level' => $t['level'], 'tries' => 0, 'sum' => 0, 'critical' => 0, 'lost' => []];
                $jobs[$t['activity_id']]['tries']++;
                $jobs[$t['activity_id']]['sum'] += (int) ($t['score'] ?? 0);
                ($t['critical'] ?? false) && $jobs[$t['activity_id']]['critical']++;
                foreach ($t['criteria'] as $c) {
                    $jobs[$t['activity_id']]['lost'][$c['outcome']] = ($jobs[$t['activity_id']]['lost'][$c['outcome']] ?? 0) + ($c['total'] - $c['right']);
                }
            }
        }
        usort($rows, fn (array $a, array $b) => strnatcasecmp($a['name'], $b['name']));
        $hardest = array_map(function (array $j): array {
            arsort($j['lost']);

            return ['activity_id' => $j['activity_id'], 'title' => $j['title'], 'unit' => $j['unit'], 'level' => $j['level'], 'tries' => $j['tries'],
                'avg' => (int) round($j['sum'] / max(1, $j['tries'])), 'critical' => $j['critical'], 'lost_on' => array_slice(array_keys(array_filter($j['lost'])), 0, 2)];
        }, array_values(array_filter($jobs, fn (array $j) => $j['tries'] >= 2)));
        usort($hardest, fn (array $a, array $b) => $a['avg'] <=> $b['avg']);
        $c = new Collection($rows);
        $mids = $c->pluck('mid.best')->filter(fn ($v) => $v !== null);
        $marks = $c->pluck('consolidated')->filter(fn ($v) => $v !== null);
        $avgs = $c->pluck('avg_job')->filter(fn ($v) => $v !== null);

        return ['rows' => $rows, 'hardest' => array_slice($hardest, 0, 5), 'totals' => [
            'learners' => count($rows), 'sim_tries' => (int) $c->sum('sim_tries'), 'job_tries' => (int) $c->sum('job_tries'), 'jobs_passed' => (int) $c->sum('jobs_passed'),
            'avg_job' => $avgs->isEmpty() ? null : (int) round((float) $avgs->avg()), 'mid_avg' => $mids->isEmpty() ? null : (int) round((float) $mids->avg()),
            'final_passed' => $c->filter(fn (array $r) => $r['final']['passed'])->count(), 'final_tried' => $c->filter(fn (array $r) => $r['final']['tries'] > 0)->count(),
            'seconds' => (int) $c->sum('seconds'), 'consolidated' => $marks->isEmpty() ? null : (int) round((float) $marks->avg()),
        ]];
    }

    /**
     * @param  list<array{unit: int, best_job: int|null}>  $topics
     * @return array{mark: int|null, topics: int, with_job: int}
     */
    public static function consolidated(array $topics): array
    {
        if ($topics === []) {
            return ['mark' => null, 'topics' => 0, 'with_job' => 0];
        }

        return ['mark' => (int) round(array_sum(array_map(fn (array $t) => (int) ($t['best_job'] ?? 0), $topics)) / count($topics)),
            'topics' => count($topics), 'with_job' => count(array_filter($topics, fn (array $t) => $t['best_job'] !== null))];
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $assessments
     * @return array{best: int|null, tries: int, passed: bool}
     */
    private static function best(Collection $assessments, string $stage): array
    {
        $mine = $assessments->where('stage', $stage);

        return ['best' => $mine->whereNotNull('score')->max('score'), 'tries' => $mine->count(), 'passed' => $mine->contains('passed', true)];
    }

    /** @return array<string, mixed> */
    private static function run(Attempt $a, ?Activity $activity, int $unit): array
    {
        $r = $a->result;
        $outcomeOf = array_column((array) ($activity?->content['steps'] ?? []), 'outcome', 'id');
        $criteria = [];
        foreach ((array) ($r['steps'] ?? []) as $id => $s) {
            $code = is_string($outcomeOf[$id] ?? null) ? $outcomeOf[$id] : '–';
            $criteria[$code] ??= ['outcome' => $code, 'right' => 0, 'total' => 0];
            $criteria[$code]['total']++;
            ($s['done'] ?? false) && ($s['mistakes'] ?? 0) === 0 && ($s['hints'] ?? 0) === 0 && $criteria[$code]['right']++;
        }

        return [
            'id' => $a->id, 'at' => $a->finished_at?->toIso8601String(), 'activity_id' => $a->activity_id, 'title' => (string) ($activity->title ?? ''),
            'family' => (string) ($r['family'] ?? $activity->family ?? ''), 'level' => $r['level'] ?? null, 'unit' => $unit, 'mode' => $a->mode,
            'seconds' => $a->duration_seconds, 'limit_seconds' => $r['limit_seconds'] ?? null, 'timed_out' => (bool) ($r['timed_out'] ?? false), 'away' => (int) ($r['away'] ?? 0),
            'score' => $a->score, 'passed' => (bool) ($r['passed'] ?? false), 'critical' => (bool) ($r['critical'] ?? false), 'completed' => $a->completed, 'criteria' => array_values($criteria),
        ];
    }
}
