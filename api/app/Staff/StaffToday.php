<?php

declare(strict_types=1);

namespace App\Staff;

use App\Assessment\AssessorWorkspace;
use App\Attendance\Attendance;
use App\Learning\CohortProgress;
use App\Models\Activity;
use App\Models\Attempt;
use App\Models\AttendanceMark;
use App\Models\AttendanceSession;
use App\Models\Cohort;
use App\Models\CourseAssessment;
use App\Models\Enrolment;
use App\Models\LicencePool;
use App\Models\LogbookEntry;
use App\Models\Moderation;
use App\Models\User;
use App\Models\Workplace;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * The staff app's home (Sprint 8.4): one call, only the parts this person's role can use.
 *  - facilitator: today's registers for my classes;
 *  - mentor: workplace days waiting for me to confirm;
 *  - assessor: runs, observations and tests waiting for a decision;
 *  - manager: headline numbers (learners, this week's attendance, learners at risk, simulator runs this week).
 * U3-1 (16 Dec 2026, the approved provider home): "Needs you today" (each with its one-click action), who is
 * learning right now, and the seats (managers).
 */
final class StaffToday
{
    public function __construct(private readonly AssessorWorkspace $assess) {}

    /** @return array<string, mixed> */
    public function for(User $user): array
    {
        $out = [];
        $now = CarbonImmutable::now('Africa/Johannesburg');
        if ($user->hasPermission('attendance.mark')) {
            $mine = fn ($q) => $user->hasPermission('staff.manage') ? $q : $q->whereHas('cohort.facilitators', fn ($f) => $f->whereKey($user->id));
            $out['registers'] = $mine(AttendanceSession::query()->with('cohort:id,name'))
                ->whereBetween('starts_at', [$now->startOfDay()->utc(), $now->endOfDay()->utc()])->orderBy('starts_at')->get()
                ->map(fn (AttendanceSession $s) => array_diff_key(Attendance::register($s), ['rows' => true]))->all();
            $out['classes'] = Cohort::query()->whereNull('archived_at')
                ->when(! $user->hasPermission('staff.manage'), fn ($q) => $q->whereHas('facilitators', fn ($f) => $f->whereKey($user->id)))
                ->orderBy('name')->get(['id', 'name'])->map(fn (Cohort $c) => ['id' => $c->id, 'name' => $c->name])->all();
        }
        if ($user->hasPermission('attendance.confirm_workplace')) {
            $places = Workplace::query()->where('mentor_user_id', $user->id)->where('confirm_by', 'account')->pluck('id');
            $out['mentor_days'] = $places->isEmpty() ? 0 : LogbookEntry::query()->whereIn('workplace_id', $places)->where('status', 'submitted')->count();
        }
        if ($user->hasPermission('assessments.review')) {
            $q = $this->assess->queue(null);
            $out['assess'] = ['runs' => count($q['runs']), 'observe' => count($q['observe']), 'mark' => count($q['mark']),
                'next' => array_slice($q['runs'], 0, 5)];
        }
        if ($user->hasPermission('moderation.perform')) {
            // The moderator's sampling queue (roadmap C1): appeals first, then the oldest.
            $open = Moderation::query()->with(['enrolment.learner'])->where('status', 'open')->orderByRaw("reason = 'appeal' desc")->orderBy('created_at');
            $out['moderation'] = ['open' => (clone $open)->count(), 'next' => (clone $open)->limit(5)->get()->map(fn (Moderation $m) => [
                'id' => $m->id, 'reason' => $m->reason, 'learner' => $m->enrolment->learner->fullName(), 'at' => $m->created_at->toIso8601String(),
            ])->all()];
        }
        if ($user->hasPermission('staff.manage')) { // the whole academy's numbers: managers only
            $out['numbers'] = $this->numbers($now);
            $out['seats'] = $this->seats($now);
        }
        if ($user->hasPermission('attendance.mark') || $user->hasPermission('staff.manage')) {
            $scope = $this->scope($user);
            $out['live'] = $this->live($scope);
            $out['needs'] = $this->needs($user, $scope, $out, $now);
        }

        return $out;
    }

    /**
     * U3-1: the current enrolments this person looks after: the whole academy for a manager, their classes for a
     * facilitator.
     *
     * @return Builder<Enrolment>
     */
    public function scope(User $user): Builder
    {
        return Enrolment::query()->whereIn('status', Enrolment::CURRENT)
            ->when(! $user->hasPermission('staff.manage'), fn ($q) => $q->whereHas('cohort.facilitators', fn ($f) => $f->whereKey($user->id)));
    }

    /**
     * U3-1: what needs this person today, most urgent first; each with where to go or what one click does.
     *
     * @param  Builder<Enrolment>  $scope
     * @param  array<string, mixed>  $out
     * @return list<array{id: string, count: int, to: string, action: string|null}>
     */
    private function needs(User $user, Builder $scope, array $out, CarbonImmutable $now): array
    {
        $needs = [];
        $quiet = count($this->quiet($scope));
        $quiet > 0 && $needs[] = ['id' => 'quiet', 'count' => $quiet, 'to' => '/admin/reports', 'action' => $user->hasPermission('learners.manage') ? 'nudge' : null];
        $open = collect((array) ($out['registers'] ?? []))->filter(fn (array $r) => ! ($r['closed'] ?? false) && CarbonImmutable::parse((string) $r['starts_at'])->lte($now))->count();
        $open > 0 && $needs[] = ['id' => 'registers', 'count' => $open, 'to' => '/teach/attendance', 'action' => null];
        $judge = isset($out['assess']) ? $out['assess']['runs'] + $out['assess']['observe'] + $out['assess']['mark'] : 0;
        $judge > 0 && $needs[] = ['id' => 'judge', 'count' => $judge, 'to' => '/assess', 'action' => null];
        $failed = CourseAssessment::query()->whereIn('enrolment_id', (clone $scope)->select('id'))->where('passed', false)->where('finished_at', '>=', $now->subDays(14)->utc())->distinct('enrolment_id')->count('enrolment_id');
        $failed > 0 && $needs[] = ['id' => 'assessments', 'count' => $failed, 'to' => '/admin/reports', 'action' => null];
        ($out['mentor_days'] ?? 0) > 0 && $needs[] = ['id' => 'workplace', 'count' => (int) $out['mentor_days'], 'to' => '/mentor', 'action' => null];
        if (isset($out['seats']) && $out['seats']['ending_soon'] > 0) {
            $needs[] = ['id' => 'seats_ending', 'count' => $out['seats']['ending_soon'], 'to' => '/admin/licences', 'action' => null];
        }
        if (isset($out['seats']) && $out['seats']['total'] > $out['seats']['used']) {
            $needs[] = ['id' => 'seats_free', 'count' => $out['seats']['total'] - $out['seats']['used'], 'to' => '/admin/learners', 'action' => null];
        }

        return $needs;
    }

    /**
     * Learners who started and have been quiet for a week (the same rule as the reminders).
     *
     * @param  Builder<Enrolment>  $scope
     * @return list<Enrolment>
     */
    public function quiet(Builder $scope): array
    {
        return array_values((clone $scope)->whereNotNull('started_at')->get()->filter(fn (Enrolment $e) => CohortProgress::atRisk($e))->all());
    }

    /**
     * U3-1: learners in a simulator or lesson right now (started in the last 15 minutes, not finished), first names only.
     *
     * @param  Builder<Enrolment>  $scope
     * @return array{count: int, people: list<array{name: string, activity: string, mode: string, minutes: int}>}
     */
    private function live(Builder $scope): array
    {
        $runs = Attempt::query()->whereIn('enrolment_id', (clone $scope)->select('id'))->whereNull('finished_at')->where('started_at', '>=', now()->subMinutes(15))
            ->orderByDesc('started_at')->get(['enrolment_id', 'activity_id', 'mode', 'started_at'])->unique('enrolment_id')->values();
        $names = Enrolment::query()->whereIn('enrolments.id', $runs->pluck('enrolment_id'))->join('learners', 'learners.id', '=', 'enrolments.learner_id')->pluck('learners.first_names', 'enrolments.id');
        $titles = Activity::query()->whereIn('id', $runs->pluck('activity_id'))->pluck('title', 'id');

        return ['count' => $runs->count(), 'people' => $runs->take(6)->map(fn (Attempt $a) => [
            'name' => (string) (strtok((string) ($names[$a->enrolment_id] ?? ''), ' ') ?: ''), 'activity' => (string) ($titles[$a->activity_id] ?? ''), 'mode' => $a->mode,
            'minutes' => max(1, (int) ceil($a->started_at->diffInSeconds(now()) / 60)),
        ])->all()];
    }

    /** @return array{used: int, total: int, ending_soon: int} */
    private function seats(CarbonImmutable $now): array
    {
        $pools = LicencePool::query()->where('status', 'active')->get(['id', 'seats', 'ends_on']);
        $used = Enrolment::query()->whereIn('licence_pool_id', $pools->pluck('id'))->where('holds_seat', true)->count();

        return ['used' => $used, 'total' => (int) $pools->sum('seats'),
            'ending_soon' => $pools->filter(fn (LicencePool $p) => $p->ends_on !== null && $p->ends_on->between($now->toDateString(), $now->addDays(30)->toDateString()))->count()];
    }

    /** @return array{learners: int, attendance_week: int|null, at_risk: int, runs_week: int} */
    private function numbers(CarbonImmutable $now): array
    {
        $week = $now->startOfWeek()->utc();
        $current = Enrolment::query()->whereIn('status', Enrolment::CURRENT);
        $marks = AttendanceMark::query()->whereIn('session_id', AttendanceSession::query()->whereNotNull('closed_at')->where('starts_at', '>=', $week)->select('id'));
        $total = (clone $marks)->count();
        $attended = (clone $marks)->whereIn('status', ['present', 'late'])->count();

        return [
            'learners' => (clone $current)->count(),
            'attendance_week' => $total === 0 ? null : (int) round(100 * $attended / $total),
            'at_risk' => count(AttendanceRisk::atRisk((clone $current)->pluck('id')->all())),
            'runs_week' => Attempt::query()->whereNotNull('finished_at')->where('finished_at', '>=', $week)->count(),
        ];
    }
}
