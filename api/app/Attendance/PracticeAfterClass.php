<?php

declare(strict_types=1);

namespace App\Attendance;

use App\Audit\AuditLogger;
use App\Learning\LearnerNotices;
use App\Models\Activity;
use App\Models\AttendanceSession;
use App\Models\Enrolment;
use App\Models\PracticalRecord;
use App\Models\PracticeSend;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * PE-1b (decision 2, Srini 25 Dec 2026): simulators are a value add, never the evidence. After class the facilitator
 * sends the simulator that matches today's task (same curriculum outcomes) to the class, or only to the learners who
 * are not there yet (Not yet, Not today, Done with help).
 */
final class PracticeAfterClass
{
    public const NOT_THERE_YET = ['not_yet', 'not_today', 'done_with_help'];

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Live simulators of this class's programme that practise today's task, with how many learners they were sent to.
     *
     * @return list<array{id: string, code: string, title: string, sent: int}>
     */
    public static function matching(AttendanceSession $session): array
    {
        if ($session->practical_task_id === null) {
            return [];
        }
        $session->loadMissing('cohort');
        $codes = DB::table('assessment_task_outcomes')->where('assessment_task_id', $session->practical_task_id)->pluck('outcome_code');
        $sims = Activity::query()->where('programme_version_id', $session->cohort->programme_version_id)->where('kind', Activity::SCENARIO)->where('status', Activity::PUBLISHED)
            ->whereIn('id', DB::table('activity_outcomes')->whereIn('outcome_code', $codes)->select('activity_id'))->orderBy('position')->limit(6)->get(['id', 'code', 'title']);
        $sent = PracticeSend::query()->where('attendance_session_id', $session->id)->selectRaw('activity_id, count(*) as n')->groupBy('activity_id')->pluck('n', 'activity_id');

        return $sims->map(fn (Activity $a) => ['id' => $a->id, 'code' => (string) $a->code, 'title' => (string) $a->title, 'sent' => (int) ($sent[$a->id] ?? 0)])->values()->all();
    }

    /**
     * The learners still working towards today's task (their newest record in this class).
     *
     * @return list<string>
     */
    public static function notThereYet(AttendanceSession $session): array
    {
        return PracticalRecord::query()->where('attendance_session_id', $session->id)->where('assessment_task_id', $session->practical_task_id)
            ->whereIn('status', ['done', ...self::NOT_THERE_YET])->orderBy('created_at')->orderBy('try')->get(['enrolment_id', 'status'])
            ->keyBy('enrolment_id')->filter(fn (PracticalRecord $r) => in_array($r->status, self::NOT_THERE_YET, true))->keys()->map(fn ($id) => (string) $id)->values()->all();
    }

    /**
     * Learners on the class list who were not here today (Varad, 28 Dec 2026: so they can catch up).
     *
     * @return list<string>
     */
    public static function absent(AttendanceSession $session): array
    {
        $here = array_keys(PracticalEvidence::present($session));

        return Attendance::roll($session)->pluck('id')->map(fn ($id) => (string) $id)->reject(fn (string $id) => in_array($id, $here, true))->values()->all();
    }

    /** Send a matching simulator; each learner gets it once per class (a bell message in their language). */
    public function send(AttendanceSession $session, string $activityId, string $to, User $by): int
    {
        $sim = collect(self::matching($session))->firstWhere('id', $activityId);
        if ($sim === null) {
            throw ValidationException::withMessages(['activity_id' => 'Choose a live simulator that matches today\'s task.']);
        }
        $ids = match ($to) {
            'not_yet' => self::notThereYet($session),
            'absent' => self::absent($session),
            default => Attendance::roll($session)->pluck('id')->map(fn ($id) => (string) $id)->all(),
        };
        if ($ids === []) {
            throw ValidationException::withMessages(['to' => match ($to) {
                'not_yet' => 'Nobody is marked Not yet, Not today or Done with help in this class.',
                'absent' => 'Everyone on the class list was here today.',
                default => 'This class has no learners.',
            }]);
        }
        $already = PracticeSend::query()->where('attendance_session_id', $session->id)->where('activity_id', $activityId)->pluck('enrolment_id')->map(fn ($id) => (string) $id)->all();
        $new = array_values(array_diff($ids, $already));
        foreach (Enrolment::query()->with('learner.user')->whereIn('id', $new)->get() as $e) {
            PracticeSend::query()->create(['attendance_session_id' => $session->id, 'activity_id' => $activityId, 'enrolment_id' => $e->id, 'sent_by' => $by->id]);
            LearnerNotices::bell($e, 'practice_sent', $by, ['title' => $sim['title']]);
        }
        $this->audit->record('practical.practice_sent', $session, null, ['simulator' => $sim['code'], 'to' => $to, 'learners' => count($new)], $by);

        return count($new);
    }
}
