<?php

declare(strict_types=1);

namespace App\Attendance;

use App\Audit\AuditLogger;
use App\Models\AttendanceMark;
use App\Models\AttendanceSession;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * HELP-1 (Srini, 28 Dec 2026): "I need help" in class. A learner who is checked in (or marked present by hand) taps
 * it; the facilitator sees "Needs help" next to the name on the register and on Practical work, and taps Helped.
 * One open request at a time, up to 5 per class. Kept with the mark; never shown to the assessor, never a result.
 */
final class ClassHelp
{
    public const MAX_PER_CLASS = 5;

    public function __construct(private readonly AuditLogger $audit) {}

    public function ask(AttendanceMark $mark, AttendanceSession $session, ?string $note, ?User $by): AttendanceMark
    {
        if ($session->closed_at !== null || $session->ends_at->isPast()) {
            throw ValidationException::withMessages(['help' => 'This class has ended.']);
        }
        if (! in_array($mark->status, ['present', 'late'], true) || $mark->checked_out_at !== null) {
            throw ValidationException::withMessages(['help' => 'Check in first (or ask your facilitator to mark you present), then ask for help.']);
        }
        if ($mark->help_at !== null) {
            return $mark; // already waiting
        }
        if ($mark->help_count >= self::MAX_PER_CLASS) {
            throw ValidationException::withMessages(['help' => 'You have asked for help 5 times in this class. Put your hand up and your facilitator will come.']);
        }
        $note = $note === null ? null : (trim(preg_replace('/\s+/', ' ', $note) ?? '') ?: null);
        $mark->forceFill(['help_at' => now(), 'help_note' => $note === null ? null : mb_substr($note, 0, 160), 'help_count' => $mark->help_count + 1, 'helped_at' => null, 'helped_by' => null])->save();
        $this->audit->record('attendance.help_asked', $mark, null, ['note' => $note !== null], $by);

        return $mark;
    }

    /** The learner takes it back ("I'm fine now"). */
    public function cancel(AttendanceMark $mark): AttendanceMark
    {
        $mark->forceFill(['help_at' => null, 'help_note' => null])->save();

        return $mark;
    }

    public function helped(AttendanceMark $mark, User $by): AttendanceMark
    {
        if ($mark->help_at !== null) {
            $mark->forceFill(['help_at' => null, 'helped_at' => now(), 'helped_by' => $by->id])->save();
            $this->audit->record('attendance.helped', $mark, null, [], $by);
        }

        return $mark;
    }

    /** @return array{at: string, note: string|null}|null */
    public static function open(?AttendanceMark $mark): ?array
    {
        return $mark?->help_at === null ? null : ['at' => $mark->help_at->toIso8601String(), 'note' => $mark->help_note];
    }
}
