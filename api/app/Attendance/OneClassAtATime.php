<?php

declare(strict_types=1);

namespace App\Attendance;

use App\Audit\AuditLogger;
use App\Models\AttendanceMark;
use App\Models\AttendanceSession;
use App\Models\Enrolment;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * ONE-1 (Srini, 28 Dec 2026): a learner is in one class at a time. When they check in to a class, or a facilitator
 * marks them present, they are checked out of any other register that is still open. The other class keeps their
 * times; an open help request there is taken back (it belongs to the room they left). Audited.
 */
final class OneClassAtATime
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Back to a class they were moved out of (checked in there again): in again, the first check-in time kept.
     */
    public function comeBack(AttendanceMark $mark): void
    {
        if ($mark->checked_out_at !== null && data_get($mark->evidence, 'out.reason') === 'moved_class') {
            $evidence = $mark->evidence ?? [];
            $evidence['moves'] = [...($evidence['moves'] ?? []), $evidence['out']];
            unset($evidence['out']);
            $mark->forceFill(['checked_out_at' => null, 'evidence' => $evidence])->save();
        }
    }

    /**
     * Check the learner out of their other open registers.
     *
     * @return list<string> the classes they were checked out of
     */
    public function leaveOthers(AttendanceMark $mark, ?User $by = null): array
    {
        if (! in_array($mark->status, ['present', 'late'], true) || $mark->checked_out_at !== null) {
            return [];
        }
        $learner = Enrolment::query()->whereKey($mark->enrolment_id)->value('learner_id');
        if ($learner === null) {
            return [];
        }
        $now = CarbonImmutable::now();
        $open = AttendanceSession::query()->with('cohort:id,name')->whereNull('closed_at')->where('ends_at', '>', $now)
            ->whereKeyNot($mark->session_id)->get()->keyBy('id');
        if ($open->isEmpty()) {
            return [];
        }
        $others = AttendanceMark::query()->whereIn('enrolment_id', Enrolment::query()->where('learner_id', $learner)->select('id'))
            ->whereIn('session_id', $open->keys())->whereIn('status', ['present', 'late'])->whereNull('checked_out_at')->get();
        $left = [];
        foreach ($others as $other) {
            $other->forceFill([
                'checked_out_at' => $now, 'help_at' => null, 'help_note' => null,
                'evidence' => ($other->evidence ?? []) + ['out' => ['reason' => 'moved_class', 'to_session' => $mark->session_id, 'at' => $now->toIso8601String()]],
            ])->save();
            $this->audit->record('attendance.moved_class', $other, null, ['to_session' => $mark->session_id], $by);
            $left[] = (string) ($open[$other->session_id]->cohort->name ?? '');
        }

        return array_values(array_unique(array_filter($left, fn (string $n) => $n !== '')));
    }
}
