<?php

declare(strict_types=1);

namespace App\Staff;

use App\Assessment\AssessorWorkspace;
use App\Attendance\Attendance;
use App\Models\Attempt;
use App\Models\AttendanceMark;
use App\Models\AttendanceSession;
use App\Models\Cohort;
use App\Models\Enrolment;
use App\Models\LogbookEntry;
use App\Models\Moderation;
use App\Models\User;
use App\Models\Workplace;
use Carbon\CarbonImmutable;

/**
 * The staff app's home (Sprint 8.4): one call, only the parts this person's role can use.
 *  - facilitator: today's registers for my classes;
 *  - mentor: workplace days waiting for me to confirm;
 *  - assessor: runs, observations and tests waiting for a decision;
 *  - manager: headline numbers (learners, this week's attendance, learners at risk, simulator runs this week).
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
        }

        return $out;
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
