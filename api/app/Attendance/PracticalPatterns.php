<?php

declare(strict_types=1);

namespace App\Attendance;

use App\Models\AttendanceSession;
use App\Models\Cohort;
use App\Models\PracticalRecord;
use App\Models\User;

/**
 * PE-1b: what the centre manager watches so misuse shows early, not at moderation: per facilitator over 30 days, how
 * many practical records they made and how many carried each flag. Counts and names of staff only.
 */
final class PracticalPatterns
{
    public const DAYS = 30;

    public const FLAGS = ['outside_centre', 'no_location', 'marked_by_hand', 'old_photo', 'photo_reused', 'not_right'];

    /** @return list<array{name: string, records: int, flagged: int, flags: array<string, int>}> */
    public static function lastDays(): array
    {
        $sessions = AttendanceSession::query()->whereIn('cohort_id', Cohort::query()->select('id'))->where('starts_at', '>', now()->subDays(self::DAYS))->pluck('id');
        $records = PracticalRecord::query()->whereIn('attendance_session_id', $sessions)->where('status', '!=', 'withdrawn')->get(['recorded_by', 'flags']);
        $names = User::query()->whereIn('id', $records->pluck('recorded_by')->filter()->unique())->pluck('name', 'id');

        return $records->groupBy('recorded_by')->map(function ($rows, $by) use ($names): array {
            $flags = array_fill_keys(self::FLAGS, 0);
            foreach ($rows as $r) {
                foreach (array_intersect((array) $r->flags, self::FLAGS) as $f) {
                    $flags[$f]++;
                }
            }

            return ['name' => (string) ($names[$by] ?? '—'), 'records' => $rows->count(), 'flagged' => $rows->filter(fn (PracticalRecord $r) => (array) $r->flags !== [])->count(), 'flags' => $flags];
        })->sortByDesc(fn (array $p) => $p['records'] === 0 ? 0 : $p['flagged'] / $p['records'])->values()->all();
    }
}
