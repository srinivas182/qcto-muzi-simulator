<?php

declare(strict_types=1);

namespace App\Staff;

use App\Models\Application;
use App\Models\AttendanceDevice;
use App\Models\Cohort;
use App\Models\Enrolment;
use App\Models\InductionRecord;
use App\Models\User;

/**
 * OB-17 (Varad, 25 Dec 2026): what waits for this staff member, for the bell and the menu numbers: check-in phones to
 * approve and induction checklists to countersign (their classes, or every class for a manager) and new applications.
 * Counts and class names only.
 */
final class StaffAlerts
{
    /** @return list<array{kind: string, count: int, to: string, cohort: string|null}> */
    public function for(User $user): array
    {
        $out = [];
        $cohorts = Cohort::query()->whereNull('archived_at')
            ->when(! $user->hasPermission('staff.manage'), fn ($q) => $q->whereHas('facilitators', fn ($f) => $f->whereKey($user->id)))
            ->get(['id', 'name'])->keyBy('id');
        $enrolments = $cohorts->isEmpty() ? collect() : Enrolment::query()->whereIn('cohort_id', $cohorts->keys())->whereIn('status', [Enrolment::ENROLLED, Enrolment::ACTIVE])->get(['id', 'cohort_id', 'learner_id']);
        if ($user->hasPermission('attendance.mark') && $enrolments->isNotEmpty()) {
            $waiting = AttendanceDevice::query()->whereIn('learner_id', $enrolments->pluck('learner_id'))->where('status', AttendanceDevice::PENDING)->pluck('learner_id');
            foreach ($enrolments->whereIn('learner_id', $waiting->all())->countBy('cohort_id') as $cohort => $n) {
                $out[] = ['kind' => 'phones', 'count' => (int) $n, 'to' => "/admin/cohorts/{$cohort}", 'cohort' => $cohorts[$cohort]->name ?? null];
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
