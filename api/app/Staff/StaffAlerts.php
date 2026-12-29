<?php

declare(strict_types=1);

namespace App\Staff;

use App\Attendance\PracticalReview;
use App\Attendance\PracticalSettings;
use App\Models\Application;
use App\Models\AttendanceDevice;
use App\Models\AttendanceMark;
use App\Models\AttendanceSession;
use App\Models\Cohort;
use App\Models\Enrolment;
use App\Models\InductionRecord;
use App\Models\PracticalReply;
use App\Models\User;

/**
 * OB-17 (Varad, 25 Dec 2026): what waits for this staff member, for the bell and the menu numbers: check-in phones to
 * approve, induction checklists to countersign, learners' replies on practical work (PE-1b) (their classes, or every
 * class for a manager), new applications and (HELP-2) learners asking for help in class right now.
 * Counts and class names only.
 */
final class StaffAlerts
{
    /** @return list<array{kind: string, count: int, to: string, cohort: string|null}> */
    public function for(User $user): array
    {
        $out = [];
        // Varad, 29 Dec 2026: the assessor (Mrs Botha) is told in the bell when practical work from class waits for her.
        if (PracticalSettings::maySignOff($user)) {
            $n = array_sum(array_map(fn (array $g) => count($g['records']), app(PracticalReview::class)->waiting($user)));
            if ($n > 0) {
                $out[] = ['kind' => 'practical_review', 'count' => $n, 'to' => '/assess/practical', 'cohort' => null];
            }
        }
        $cohorts = Cohort::query()->whereNull('archived_at')
            ->when(! $user->hasPermission('staff.manage'), fn ($q) => $q->whereHas('facilitators', fn ($f) => $f->whereKey($user->id)))
            ->get(['id', 'name'])->keyBy('id');
        $enrolments = $cohorts->isEmpty() ? collect() : Enrolment::query()->whereIn('cohort_id', $cohorts->keys())->whereIn('status', [Enrolment::ENROLLED, Enrolment::ACTIVE])->get(['id', 'cohort_id', 'learner_id']);
        if ($user->hasPermission('attendance.mark') && $enrolments->isNotEmpty()) {
            // HELP-2 (Varad, 28 Dec 2026): learners asking for help right now, per open register, first in the bell.
            $open = AttendanceSession::query()->whereIn('cohort_id', $cohorts->keys())->whereNull('closed_at')->where('ends_at', '>', now())->get(['id', 'cohort_id'])->keyBy('id');
            $asking = $open->isEmpty() ? collect() : AttendanceMark::query()->whereIn('session_id', $open->keys())->whereNotNull('help_at')->whereNull('checked_out_at')->get(['session_id']);
            foreach ($asking->countBy('session_id') as $session => $n) {
                $out[] = ['kind' => 'help', 'count' => (int) $n, 'to' => "/teach/attendance/{$session}/practical", 'cohort' => $cohorts[$open[$session]->cohort_id]->name ?? null];
            }
            $waiting = AttendanceDevice::query()->whereIn('learner_id', $enrolments->pluck('learner_id'))->where('status', AttendanceDevice::PENDING)->pluck('learner_id');
            foreach ($enrolments->whereIn('learner_id', $waiting->all())->countBy('cohort_id') as $cohort => $n) {
                $out[] = ['kind' => 'phones', 'count' => (int) $n, 'to' => "/admin/cohorts/{$cohort}", 'cohort' => $cohorts[$cohort]->name ?? null];
            }
        }
        if ($user->hasPermission('attendance.mark') && $enrolments->isNotEmpty()) {
            // PE-1b: learners waiting for an answer on their practical work (the last word is theirs), per class session.
            $last = PracticalReply::query()->join('practical_records', 'practical_records.id', '=', 'practical_replies.practical_record_id')
                ->whereIn('practical_records.enrolment_id', $enrolments->pluck('id'))->where('practical_replies.created_at', '>', now()->subDays(60))
                ->orderBy('practical_replies.created_at')->get(['practical_replies.practical_record_id', 'practical_replies.author', 'practical_records.attendance_session_id', 'practical_records.enrolment_id'])
                ->keyBy('practical_record_id')->where('author', 'learner');
            foreach ($last->groupBy('attendance_session_id') as $session => $rows) {
                $cohort = $enrolments->firstWhere('id', $rows->first()?->getAttribute('enrolment_id'))?->cohort_id;
                $out[] = ['kind' => 'practical_replies', 'count' => $rows->count(), 'to' => "/teach/attendance/{$session}/practical", 'cohort' => $cohorts[$cohort]->name ?? null];
            }
        }
        if ($user->hasPermission('learners.manage') && $enrolments->isNotEmpty()) {
            $signed = InductionRecord::query()->whereIn('enrolment_id', $enrolments->pluck('id'))->whereNull('staff_signed_at')->pluck('enrolment_id');
            foreach ($enrolments->whereIn('id', $signed->all())->countBy('cohort_id') as $cohort => $n) {
                $out[] = ['kind' => 'countersign', 'count' => (int) $n, 'to' => "/admin/cohorts/{$cohort}", 'cohort' => $cohorts[$cohort]->name ?? null];
            }
        }
        if ($user->hasPermission('learners.manage') && ($n = Application::query()->where('status', 'new')->count()) > 0) {
            $out[] = ['kind' => 'applications', 'count' => $n, 'to' => '/admin/applications', 'cohort' => null];
        }

        return $out;
    }
}
