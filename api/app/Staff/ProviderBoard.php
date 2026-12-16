<?php

declare(strict_types=1);

namespace App\Staff;

use App\Learning\CourseAssessments;
use App\Models\Activity;
use App\Models\Attempt;
use App\Models\Cohort;
use App\Models\CourseAssessment;
use App\Models\Enrolment;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * U5-2 (approved preview T1, 16 Dec 2026): the provider home's board, over the enrolments this person looks after
 * (the whole academy for a manager, their own classes for a facilitator).
 *  - headline numbers: active this week, real jobs passed (and this week), the mid-course average, ready for the final;
 *  - "Needs you today" per learner, most urgent first: a real job failed on a critical (safety) step, stuck in
 *    practice (4+ tries this week, best under 50), a failed mid-course or final waiting for its retake;
 *  - who is learning right now and how it is going (time left in a real job or an assessment);
 *  - my classes: progress, real jobs passed, mid-course average, finals passed.
 * Counts and names of the academy's own learners only (RLS); nothing here goes to AI.
 */
final class ProviderBoard
{
    public const STUCK_TRIES = 4;

    public const STUCK_BELOW = 50;

    public const CASES = 8;

    /**
     * @param  Builder<Enrolment>  $scope
     * @return array<string, mixed>
     */
    public function for(Builder $scope, CarbonImmutable $now): array
    {
        $ids = (clone $scope)->pluck('id');
        $week = $now->startOfWeek()->utc();
        $jobs = Attempt::query()->whereIn('enrolment_id', $ids)->where('mode', 'job')->whereNotNull('finished_at')->get(['id', 'enrolment_id', 'activity_id', 'score', 'result', 'finished_at']);
        $passedJobs = $jobs->filter(fn (Attempt $a) => (bool) ($a->result['passed'] ?? false));
        $stages = CourseAssessment::query()->whereIn('enrolment_id', $ids)->whereNotNull('finished_at')->get(['enrolment_id', 'stage', 'score', 'passed', 'finished_at']);
        $mid = $stages->where('stage', 'mid')->groupBy('enrolment_id')->map(fn (Collection $c) => (int) $c->max('score'));
        $midPassed = $stages->where('stage', 'mid')->where('passed', true)->pluck('enrolment_id')->unique();
        $finalPassed = $stages->where('stage', 'final')->where('passed', true)->pluck('enrolment_id')->unique();

        return [
            'kpis' => [
                'learners' => $ids->count(),
                'active_week' => Attempt::query()->whereIn('enrolment_id', $ids)->where('started_at', '>=', $week)->distinct('enrolment_id')->count('enrolment_id'),
                'jobs_passed' => $passedJobs->count(),
                'jobs_week' => $passedJobs->filter(fn (Attempt $a) => $a->finished_at !== null && $a->finished_at->gte($week))->count(),
                'mid_avg' => $mid->isEmpty() ? null : (int) round((float) $mid->avg()),
                'mid_pass' => CourseAssessments::PASS,
                'ready_final' => $midPassed->diff($finalPassed)->count(),
            ],
            'cases' => $this->cases($ids, $jobs, $now),
            'classes' => $this->classes($scope, $passedJobs, $mid, $finalPassed),
        ];
    }

    /**
     * Per learner, most urgent first: safety, stuck, retake.
     *
     * @param  Collection<int, string>  $ids
     * @param  Collection<int, Attempt>  $jobs
     * @return list<array<string, mixed>>
     */
    private function cases(Collection $ids, Collection $jobs, CarbonImmutable $now): array
    {
        $since = $now->subDays(7)->utc();
        $out = [];
        // A real job failed on a critical (safety) step this week: replay it with the learner.
        foreach ($jobs->filter(fn (Attempt $a) => $a->finished_at !== null && $a->finished_at->gte($since) && (bool) ($a->result['critical'] ?? false) && ! ($a->result['passed'] ?? false))->sortByDesc('finished_at')->unique('enrolment_id') as $a) {
            $out[] = ['kind' => 'safety', 'enrolment_id' => $a->enrolment_id, 'activity_id' => $a->activity_id, 'attempt_id' => $a->id, 'score' => $a->score, 'tries' => null, 'at' => $a->finished_at?->toIso8601String()];
        }
        // Stuck in practice: many tries this week on one simulator, best still low.
        $practice = Attempt::query()->whereIn('enrolment_id', $ids)->where('mode', 'practice')->whereNotNull('finished_at')->where('finished_at', '>=', $since)
            ->selectRaw('enrolment_id, activity_id, count(*) as tries, max(score) as best')->groupBy('enrolment_id', 'activity_id')->havingRaw('count(*) >= ?', [self::STUCK_TRIES])->get();
        foreach ($practice as $p) {
            if ((int) $p->getAttribute('best') < self::STUCK_BELOW) {
                $out[] = ['kind' => 'stuck', 'enrolment_id' => (string) $p->getAttribute('enrolment_id'), 'activity_id' => (string) $p->getAttribute('activity_id'), 'attempt_id' => null,
                    'score' => (int) $p->getAttribute('best'), 'tries' => (int) $p->getAttribute('tries'), 'at' => null];
            }
        }
        // A failed mid-course or final in the last fortnight, not yet passed since: the plan and the retake date.
        $failed = CourseAssessment::query()->whereIn('enrolment_id', $ids)->whereNotNull('finished_at')->where('finished_at', '>=', $now->subDays(14)->utc())->orderByDesc('finished_at')->get(['enrolment_id', 'stage', 'score', 'passed', 'finished_at']);
        foreach ($failed->groupBy(fn (CourseAssessment $c) => $c->enrolment_id.'|'.$c->stage) as $list) {
            $last = $list->first();
            if ($last instanceof CourseAssessment && $last->passed === false) {
                $out[] = ['kind' => 'retake', 'enrolment_id' => $last->enrolment_id, 'activity_id' => null, 'attempt_id' => null, 'score' => $last->score, 'tries' => null,
                    'stage' => $last->stage, 'at' => $last->finished_at?->addDays(CourseAssessments::RETAKE_DAYS)->toIso8601String()];
            }
        }
        $out = array_slice($out, 0, self::CASES);
        $names = Enrolment::query()->whereIn('enrolments.id', array_column($out, 'enrolment_id'))->join('learners', 'learners.id', '=', 'enrolments.learner_id')
            ->get(['enrolments.id', 'learners.first_names', 'learners.surname'])->mapWithKeys(fn ($r) => [(string) $r->getAttribute('id') => self::short((string) $r->getAttribute('first_names'), (string) $r->getAttribute('surname'))]);
        $titles = Activity::query()->whereIn('id', array_filter(array_column($out, 'activity_id')))->pluck('title', 'id');

        return array_map(fn (array $c) => $c + ['learner' => (string) ($names[$c['enrolment_id']] ?? ''), 'activity' => $c['activity_id'] === null ? null : (string) ($titles[$c['activity_id']] ?? '')], $out);
    }

    /**
     * @param  Builder<Enrolment>  $scope
     * @param  Collection<int, Attempt>  $passedJobs
     * @param  Collection<string, int>  $mid
     * @param  Collection<int, string>  $finalPassed
     * @return list<array<string, mixed>>
     */
    private function classes(Builder $scope, Collection $passedJobs, Collection $mid, Collection $finalPassed): array
    {
        $byClass = (clone $scope)->get(['id', 'cohort_id', 'progress'])->groupBy('cohort_id');
        $cohorts = Cohort::query()->with('programme:id,title')->whereIn('id', $byClass->keys())->whereNull('archived_at')->orderByDesc('starts_on')->limit(12)->get(['id', 'name', 'programme_id', 'starts_on']);
        $jobsBy = $passedJobs->countBy('enrolment_id');

        return $cohorts->map(function (Cohort $c) use ($byClass, $jobsBy, $mid, $finalPassed): array {
            $list = $byClass->get($c->id, collect());
            $ids = $list->pluck('id');
            $mids = $ids->map(fn ($id) => $mid->get((string) $id))->filter(fn ($v) => $v !== null);

            return ['id' => $c->id, 'name' => $c->name, 'programme' => $c->programme->title, 'learners' => $list->count(),
                'progress' => $list->isEmpty() ? 0 : (int) round((float) $list->avg('progress')),
                'jobs_passed' => (int) $ids->sum(fn ($id) => $jobsBy->get((string) $id, 0)),
                'mid_avg' => $mids->isEmpty() ? null : (int) round((float) $mids->avg()),
                'final_passed' => $ids->filter(fn ($id) => $finalPassed->contains((string) $id))->count()];
        })->values()->all();
    }

    /**
     * Who is learning right now, with how it is going: time left in a real job or an open assessment.
     *
     * @param  Builder<Enrolment>  $scope
     * @return array{count: int, people: list<array{enrolment_id: string, name: string, activity: string, mode: string, minutes: int, left: int|null}>}
     */
    public function live(Builder $scope): array
    {
        $ids = (clone $scope)->select('id');
        $runs = Attempt::query()->whereIn('enrolment_id', $ids)->whereNull('finished_at')->where('started_at', '>=', now()->subMinutes(30))
            ->orderByDesc('started_at')->get(['enrolment_id', 'activity_id', 'mode', 'started_at'])->unique('enrolment_id')->values();
        $exams = CourseAssessment::query()->whereIn('enrolment_id', $ids)->whereNull('finished_at')->where('deadline_at', '>', now())->get(['enrolment_id', 'stage', 'started_at', 'deadline_at', 'a_submitted_at']);
        $all = $runs->pluck('enrolment_id')->merge($exams->pluck('enrolment_id'))->unique();
        $names = Enrolment::query()->whereIn('enrolments.id', $all)->join('learners', 'learners.id', '=', 'enrolments.learner_id')
            ->get(['enrolments.id', 'learners.first_names', 'learners.surname'])->mapWithKeys(fn ($r) => [(string) $r->getAttribute('id') => self::short((string) $r->getAttribute('first_names'), (string) $r->getAttribute('surname'))]);
        $activities = Activity::query()->whereIn('id', $runs->pluck('activity_id'))->get(['id', 'title', 'content'])->keyBy('id');
        $people = [];
        foreach ($exams as $x) {
            $people[] = ['enrolment_id' => $x->enrolment_id, 'name' => (string) ($names[$x->enrolment_id] ?? ''), 'activity' => $x->a_submitted_at === null ? 'A' : 'B',
                'mode' => $x->stage, 'minutes' => max(1, (int) ceil($x->started_at->diffInSeconds(now()) / 60)), 'left' => max(0, (int) floor(now()->diffInSeconds($x->deadline_at) / 60))];
        }
        foreach ($runs->whereNotIn('enrolment_id', $exams->pluck('enrolment_id')) as $a) {
            $act = $activities->get($a->activity_id);
            $limit = $a->mode === 'job' && $act !== null && is_array($act->content['job'] ?? null) ? (int) ($act->content['job']['minutes'] ?? 15) : null;
            $minutes = max(1, (int) ceil($a->started_at->diffInSeconds(now()) / 60));
            $people[] = ['enrolment_id' => $a->enrolment_id, 'name' => (string) ($names[$a->enrolment_id] ?? ''), 'activity' => (string) ($act->title ?? ''),
                'mode' => $a->mode, 'minutes' => $minutes, 'left' => $limit === null ? null : max(0, $limit - $minutes)];
        }

        return ['count' => count($people), 'people' => array_slice($people, 0, 8)];
    }

    /** "Ayanda N." (first name and the surname's initial). */
    public static function short(string $first, string $surname): string
    {
        $f = strtok($first, ' ') ?: $first;

        return trim($f.' '.($surname === '' ? '' : mb_substr($surname, 0, 1).'.'));
    }
}
