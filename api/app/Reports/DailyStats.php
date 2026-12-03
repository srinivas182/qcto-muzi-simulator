<?php

declare(strict_types=1);

namespace App\Reports;

use App\Models\Activity;
use App\Models\AssessmentDecision;
use App\Models\Attempt;
use App\Models\AttendanceMark;
use App\Models\AttendanceSession;
use App\Models\DailyStat;
use Carbon\CarbonImmutable;

/** Works out one provider's day (Sprint 9.1). Run inside the provider's tenant context; safe to run again. */
final class DailyStats
{
    public const TZ = 'Africa/Johannesburg';

    public static function record(CarbonImmutable $day): DailyStat
    {
        $from = $day->setTimezone(self::TZ)->startOfDay()->utc();
        $to = $from->addDay();
        $runs = Attempt::query()->whereBetween('finished_at', [$from, $to]);
        $scenarioRuns = (clone $runs)->whereIn('activity_id', Activity::query()->where('kind', Activity::SCENARIO)->select('id'));
        $marks = AttendanceMark::query()->whereIn('session_id', AttendanceSession::query()->whereBetween('starts_at', [$from, $to])->whereNotNull('closed_at')->select('id'));
        $decisions = AssessmentDecision::query()->whereBetween('created_at', [$from, $to]);

        return DailyStat::query()->updateOrCreate(['day' => $day->setTimezone(self::TZ)->toDateString()], [
            'active_learners' => (clone $runs)->distinct()->count('enrolment_id'),
            'runs' => (clone $scenarioRuns)->count(),
            'passes' => (clone $scenarioRuns)->where('result->passed', true)->count(),
            'lessons' => (clone $runs)->whereNotIn('activity_id', Activity::query()->where('kind', Activity::SCENARIO)->select('id'))->where('completed', true)->count(),
            'check_ins' => (clone $marks)->whereIn('status', ['present', 'late'])->count(),
            'marks' => (clone $marks)->count(),
            'decisions' => (clone $decisions)->count(),
            'competent' => (clone $decisions)->where('result', 'competent')->count(),
        ]);
    }
}
