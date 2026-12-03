<?php

declare(strict_types=1);

namespace App\Staff;

use App\Models\AttendanceMark;
use App\Models\AttendanceSession;
use App\Models\Enrolment;

/**
 * Attendance rates for many learners at once (Sprint 8.4/8.5): closed registers of each learner's class, attended
 * (present or late) out of held. Two queries for any number of learners. Below 80% is "at risk" (most SETA
 * funding agreements require 80%).
 */
final class AttendanceRisk
{
    public const THRESHOLD = 80;

    /**
     * @param  list<string>  $enrolmentIds
     * @return array<string, int|null> enrolment id => rate (null when the class has had no closed register)
     */
    public static function rates(array $enrolmentIds): array
    {
        if ($enrolmentIds === []) {
            return [];
        }
        $cohorts = Enrolment::query()->whereIn('id', $enrolmentIds)->pluck('cohort_id', 'id');
        $held = AttendanceSession::query()->whereIn('cohort_id', $cohorts->unique()->values())->whereNotNull('closed_at')
            ->selectRaw('cohort_id, count(*) as n')->groupBy('cohort_id')->pluck('n', 'cohort_id');
        $attended = AttendanceMark::query()->whereIn('enrolment_id', $enrolmentIds)->whereIn('status', ['present', 'late'])
            ->whereIn('session_id', AttendanceSession::query()->whereNotNull('closed_at')->select('id'))
            ->selectRaw('enrolment_id, count(*) as n')->groupBy('enrolment_id')->pluck('n', 'enrolment_id');
        $out = [];
        foreach ($cohorts as $id => $cohort) {
            $n = (int) ($held[$cohort] ?? 0);
            $out[$id] = $n === 0 ? null : (int) round(100 * (int) ($attended[$id] ?? 0) / $n);
        }

        return $out;
    }

    /**
     * @param  list<string>  $enrolmentIds
     * @return list<string>
     */
    public static function atRisk(array $enrolmentIds): array
    {
        return array_keys(array_filter(self::rates($enrolmentIds), fn ($r) => $r !== null && $r < self::THRESHOLD));
    }
}
