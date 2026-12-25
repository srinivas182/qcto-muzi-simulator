<?php

declare(strict_types=1);

namespace App\Attendance;

use App\Assessment\Decisions;
use App\Documents\SigningEvidence;
use App\Models\AssessmentDecision;
use App\Models\AssessmentTask;
use App\Models\AttendanceSession;
use App\Models\Enrolment;
use App\Models\PracticalRecord;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * PE-1b (approved by Srini, 25 Dec 2026): the assessor reviews the real work recorded in class, a whole class at a time:
 * flagged records first, then "Approve all unflagged" with one declaration. Each sign-off is an ordinary assessment
 * decision on the observation task, resting on the class record (its checklist, photos, place and time).
 */
final class PracticalReview
{
    public const DAYS = 120;

    public function __construct(private readonly Decisions $decisions) {}

    /**
     * Classes with practical work waiting for sign-off: the newest record per learner and task, not yet decided.
     *
     * @return list<array<string, mixed>>
     */
    public function waiting(User $user): array
    {
        $records = PracticalRecord::query()->with(['enrolment.learner', 'photos:id', 'recorder:id,name'])->withCount('replies')
            ->whereIn('status', ['done', 'done_with_help', 'not_yet', 'not_today'])->whereNotNull('assessment_task_id')->where('created_at', '>', now()->subDays(self::DAYS))
            ->orderBy('created_at')->orderBy('try')->get()
            ->keyBy(fn (PracticalRecord $r) => $r->enrolment_id.'|'.$r->assessment_task_id) // the newest try wins
            ->filter(fn (PracticalRecord $r) => in_array($r->status, PracticalRecord::EVIDENCE, true));
        $records = $this->stillOpen($records->values());
        $tasks = AssessmentTask::query()->whereIn('id', $records->pluck('assessment_task_id')->unique())->get()->keyBy('id');
        $sessions = AttendanceSession::query()->with('cohort:id,name')->whereIn('id', $records->pluck('attendance_session_id')->unique())->get()->keyBy('id');

        return $records->groupBy('attendance_session_id')->map(function (Collection $rows, string $sid) use ($sessions, $tasks, $user): array {
            $s = $sessions[$sid];
            $rows = $rows->sortBy(fn (PracticalRecord $r) => [(array) $r->flags === [] ? 1 : 0, $r->enrolment->learner->fullName()])->values();

            return [
                'session' => ['id' => $s->id, 'class' => $s->cohort->name, 'title' => $s->title, 'starts_at' => $s->starts_at->toIso8601String()],
                'records' => $rows->map(function (PracticalRecord $r) use ($tasks, $user): array {
                    $task = $tasks[$r->assessment_task_id];

                    return [
                        'id' => $r->id, 'enrolment_id' => $r->enrolment_id, 'learner' => $r->enrolment->learner->fullName(), 'status' => $r->status, 'try' => $r->try,
                        // PE-2b: the items the record was ticked against (curriculum, then the academy's own), else today's.
                        'task' => ['id' => $task->id, 'code' => $task->code, 'title' => $task->title,
                            'items' => $r->checklist !== null ? array_map(fn (array $row) => (string) $row['item'], $r->checklist) : array_values((array) ($task->settings['items'] ?? []))],
                        'academy_items' => $r->checklist === null ? 0 : count(array_filter($r->checklist, fn (array $row) => ! empty($row['academy']))),
                        'checklist' => $r->ticks(), 'note' => $r->note, 'flags' => $r->flags, 'photo_ids' => $r->photos->pluck('id')->all(),
                        'by' => $r->recorder?->name, 'where' => SigningEvidence::line($r->capture, 'Recorded'), 'replies' => $r->replies_count,
                        'may_sign' => PracticalSettings::maySignOffRecord($user, $r),
                    ];
                })->all(),
            ];
        })->sortByDesc(fn (array $g) => $g['session']['starts_at'])->values()->all();
    }

    /**
     * Sign off one or many records with the same result and feedback.
     *
     * @param  list<string>  $ids
     * @return list<AssessmentDecision>
     */
    public function decide(User $user, array $ids, string $result, string $feedback, bool $flagsChecked): array
    {
        $records = PracticalRecord::query()->with(['enrolment.learner', 'task'])->whereIn('id', $ids)->get();
        if ($records->count() !== count(array_unique($ids))) {
            throw ValidationException::withMessages(['record_ids' => 'One of these records was not found.']);
        }
        if ($this->stillOpen($records)->count() !== $records->count()) {
            throw ValidationException::withMessages(['record_ids' => 'One of these records is already decided, or the learner is already competent on the task.']);
        }

        return DB::transaction(function () use ($records, $user, $result, $feedback, $flagsChecked): array {
            $out = [];
            foreach ($records as $r) {
                $name = $r->enrolment->learner->fullName();
                if (! PracticalSettings::maySignOffRecord($user, $r)) {
                    throw ValidationException::withMessages(['record_ids' => "You recorded {$name}'s work yourself. The academy's setting does not allow the same person to sign it off."]);
                }
                if ($result === 'competent' && (array) $r->flags !== [] && ! $flagsChecked) {
                    throw ValidationException::withMessages(['record_ids' => "{$name}'s record is flagged. Open it and check it before signing off."]);
                }
                if ($result === 'competent' && $r->status !== 'done') {
                    throw ValidationException::withMessages(['record_ids' => "{$name} did it with help. Competent needs the work done without help: ask the facilitator to record a new try."]);
                }
                $task = $r->task ?? throw ValidationException::withMessages(['record_ids' => 'This record has no practical task.']);
                $out[] = $this->decisions->decide($r->enrolment, $task, [
                    'result' => $result, 'feedback' => $feedback, 'observation' => $this->observation($task, $r, $result, $name), 'practical_record_id' => $r->id,
                ], $user);
            }

            return $out;
        });
    }

    /** @return list<array{met: bool, note: null}> */
    private function observation(AssessmentTask $task, PracticalRecord $r, string $result, string $name): array
    {
        $items = array_values((array) ($task->settings['items'] ?? []));
        $rows = $r->checklist ?? [];
        // PE-2b: the academy's own items must all be met for competent (they raise the bar, never lower it); the
        // decision's observation holds the curriculum's items, and the class record keeps the academy's.
        $academy = array_values(array_filter($rows, fn (array $row) => ! empty($row['academy'])));
        if ($result === 'competent' && in_array(false, array_map(fn (array $row) => (bool) $row['met'], $academy), true)) {
            throw ValidationException::withMessages(['record_ids' => "An item your academy added to the checklist was not met for {$name}."]);
        }
        $ticks = array_map(fn (array $row): bool => (bool) $row['met'], array_values(array_filter($rows, fn (array $row) => empty($row['academy']))));
        if (count($ticks) !== count($items)) {
            if ($result === 'competent') {
                throw ValidationException::withMessages(['record_ids' => "The checklist was not ticked in class for {$name}. Review that record on its own."]);
            }
            $ticks = array_fill(0, count($items), false);
        }

        return array_map(fn (bool $met) => ['met' => $met, 'note' => null], $ticks);
    }

    /**
     * Records whose learner can still be decided on the task (not competent yet, opportunities left, record not used).
     *
     * @param  Collection<int, PracticalRecord>  $records
     * @return Collection<int, PracticalRecord>
     */
    private function stillOpen(Collection $records): Collection
    {
        if ($records->isEmpty()) {
            return $records;
        }
        $decisions = AssessmentDecision::query()->whereIn('enrolment_id', $records->pluck('enrolment_id')->unique())->whereIn('assessment_task_id', $records->pluck('assessment_task_id')->unique())
            ->whereNull('withdrawn_at')->get();
        $tasks = AssessmentTask::query()->whereIn('id', $records->pluck('assessment_task_id')->unique())->where('status', 'published')->get()->keyBy('id');

        return $records->filter(function (PracticalRecord $r) use ($decisions, $tasks): bool {
            $task = $tasks[$r->assessment_task_id] ?? null;
            $mine = $decisions->where('enrolment_id', $r->enrolment_id)->where('assessment_task_id', $r->assessment_task_id);

            return $task !== null && $r->enrolment->status !== Enrolment::WITHDRAWN && ! $mine->contains('result', 'competent')
                && $mine->count() < Decisions::roundsAllowed($task) && ! $mine->contains('practical_record_id', $r->id);
        })->values();
    }
}
