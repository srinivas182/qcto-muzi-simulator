<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Attendance;

use App\Attendance\Attendance;
use App\Attendance\ClassHelp;
use App\Attendance\PracticalEvidence;
use App\Attendance\PracticalPatterns;
use App\Attendance\PracticalReplies;
use App\Attendance\PracticeAfterClass;
use App\Documents\SigningEvidence;
use App\Http\Controllers\Api\V1\Learn\PracticalLogController;
use App\Http\Controllers\Controller;
use App\Models\AssessmentTask;
use App\Models\AttendanceSession;
use App\Models\DutyArea;
use App\Models\PracticalChecklistItem;
use App\Models\PracticalPhoto;
use App\Models\PracticalRecord;
use App\Models\PracticalReply;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** PE-1a: the Practical tab of a register: today's task, present learners, photos and records. */
final class PracticalController extends Controller
{
    public function __construct(private readonly PracticalEvidence $practical) {}

    public function show(Request $request, AttendanceSession $session): JsonResponse
    {
        $this->mine($request, $session);

        return response()->json(['data' => $this->board($session, $this->user($request))])->header('Cache-Control', 'no-store');
    }

    public function task(Request $request, AttendanceSession $session): JsonResponse
    {
        $this->mine($request, $session);
        $data = $request->validate(['task_id' => ['nullable', 'uuid']]);
        $this->practical->setTask($session, $data['task_id'] ?? null, $this->user($request));

        return response()->json(['data' => $this->board($session->refresh(), $this->user($request))]);
    }

    public function photo(Request $request, AttendanceSession $session): JsonResponse
    {
        $this->mine($request, $session);
        $data = $request->validate(['photo' => ['required', 'file'], 'taken_at' => ['nullable', 'date'], 'queued' => ['nullable', 'boolean'], 'client_id' => ['nullable', 'uuid'], ...SigningEvidence::rules()]);
        $photo = $this->practical->photo($session, $request->file('photo'), $data, $this->user($request), $request);

        return response()->json(['data' => self::photoOut($photo)], 201);
    }

    public function record(Request $request, AttendanceSession $session): JsonResponse
    {
        $this->mine($request, $session);
        $data = $request->validate([
            'enrolment_ids' => ['required', 'array', 'min:1', 'max:200'], 'enrolment_ids.*' => ['uuid'],
            'status' => ['required', Rule::in(PracticalRecord::STATUSES)], 'note' => ['nullable', 'string', 'max:500'],
            'checklist' => ['nullable', 'array', 'max:40'], 'checklist.*' => ['boolean'],
            'photo_ids' => ['nullable', 'array', 'max:3'], 'photo_ids.*' => ['uuid'], 'photo_client_ids' => ['nullable', 'array', 'max:3'], 'photo_client_ids.*' => ['uuid'], 'client_id' => ['nullable', 'uuid'], ...SigningEvidence::rules(),
        ]);
        $this->practical->record($session, $data, $this->user($request), $request);

        return response()->json(['data' => $this->board($session, $this->user($request))], 201);
    }

    public function withdraw(Request $request, PracticalRecord $record): JsonResponse
    {
        $session = AttendanceSession::query()->findOrFail($record->attendance_session_id);
        $this->mine($request, $session);
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:300'], ...SigningEvidence::rules()]);
        $this->practical->withdraw($record, $data['reason'], $this->user($request), $request);

        return response()->json(['data' => $this->board($session, $this->user($request))]);
    }

    /** PE-2b: add an item of the academy's own to today's checklist. */
    public function addItem(Request $request, AttendanceSession $session): JsonResponse
    {
        $this->mine($request, $session);
        $data = $request->validate(['item' => ['required', 'string', 'min:3', 'max:200']]);
        $this->practical->addItem($session, $data['item'], $this->user($request));

        return response()->json(['data' => $this->board($session, $this->user($request))], 201);
    }

    /** PE-2c: a practical task of the academy's own (becomes today's task). */
    public function addTask(Request $request, AttendanceSession $session): JsonResponse
    {
        $this->mine($request, $session);
        $data = $request->validate(['title' => ['required', 'string', 'min:3', 'max:190'], 'module' => ['required', 'string', 'max:300'],
            'items' => ['required', 'array', 'min:2', 'max:15'], 'items.*' => ['required', 'string', 'min:2', 'max:200']]);
        $this->practical->createTask($session->load('cohort', 'centre'), $data['title'], $data['module'], array_values($data['items']), $this->user($request));

        return response()->json(['data' => $this->board($session->refresh(), $this->user($request))], 201);
    }

    /** PE-2c: change (items only added once used) or retire the academy's own task. */
    public function editTask(Request $request, AttendanceSession $session, AssessmentTask $task): JsonResponse
    {
        $this->mine($request, $session);
        if ($request->boolean('retire')) {
            $this->practical->retireTask($task, $this->user($request));
        } else {
            $data = $request->validate(['title' => ['required', 'string', 'min:3', 'max:190'], 'items' => ['required', 'array', 'min:2', 'max:15'], 'items.*' => ['required', 'string', 'min:2', 'max:200']]);
            $this->practical->editTask($task, $data['title'], array_values($data['items']), $this->user($request));
        }

        return response()->json(['data' => $this->board($session->refresh(), $this->user($request))]);
    }

    public function removeItem(Request $request, AttendanceSession $session, PracticalChecklistItem $item): JsonResponse
    {
        $this->mine($request, $session);
        $this->practical->removeItem($item, $this->user($request));

        return response()->json(['data' => $this->board($session, $this->user($request))]);
    }

    /** PE-1b: send the simulator that matches today's task to the class, or to the learners not there yet. */
    public function practice(Request $request, AttendanceSession $session): JsonResponse
    {
        $this->mine($request, $session);
        $data = $request->validate(['activity_id' => ['required', 'uuid'], 'to' => ['required', Rule::in(['class', 'not_yet', 'absent'])]]);
        $n = app(PracticeAfterClass::class)->send($session, $data['activity_id'], $data['to'], $this->user($request));

        return response()->json(['data' => $this->board($session, $this->user($request)), 'sent' => $n], 201);
    }

    /** PE-1b: flag counts per facilitator over 30 days, for whoever manages staff. */
    public function patterns(Request $request): JsonResponse
    {
        abort_unless($this->user($request)->hasPermission('staff.manage'), 403);

        return response()->json(['data' => ['days' => PracticalPatterns::DAYS, 'staff' => PracticalPatterns::lastDays()]]);
    }

    /** PE-1b: staff answer the learner on a record (the learner gets a bell message). */
    public function reply(Request $request, PracticalRecord $record): JsonResponse
    {
        $session = AttendanceSession::query()->findOrFail($record->attendance_session_id);
        $this->mine($request, $session);
        $data = $request->validate(['body' => ['required', 'string', 'max:1000'], 'photo' => ['nullable', 'file'], 'client_id' => ['nullable', 'uuid'], ...SigningEvidence::rules()]);
        app(PracticalReplies::class)->reply($record, 'staff', $this->user($request), $data, $request->file('photo'), $request);

        return response()->json(['data' => $this->board($session, $this->user($request))], 201);
    }

    public function replyPhoto(Request $request, PracticalReply $reply): Response
    {
        $record = PracticalRecord::query()->findOrFail($reply->practical_record_id);
        $this->mine($request, AttendanceSession::query()->findOrFail($record->attendance_session_id));
        abort_if($reply->photo_path === null, 404);

        return PracticalLogController::file($reply->photo_path);
    }

    /** A photo, for staff of this class. */
    public function photoFile(Request $request, PracticalPhoto $photo): Response
    {
        $this->mine($request, AttendanceSession::query()->findOrFail($photo->attendance_session_id));

        return PracticalLogController::file($photo->path);
    }

    /** @return array<string, mixed> */
    private function board(AttendanceSession $session, ?User $viewer = null): array
    {
        $session->loadMissing('cohort');
        $present = PracticalEvidence::present($session);
        $records = PracticalRecord::query()->with(['photos:id', 'recorder:id,name', 'replies.writer:id,name'])->where('attendance_session_id', $session->id)->orderBy('created_at')->get()->groupBy('enrolment_id');
        $photos = PracticalPhoto::query()->where('attendance_session_id', $session->id)->orderBy('created_at')->get();

        return [
            'session' => ['id' => $session->id, 'class' => $session->cohort->name, 'title' => $session->title, 'starts_at' => $session->starts_at->toIso8601String(),
                'ends_at' => $session->ends_at->toIso8601String(), 'place' => $session->place, 'open' => PracticalEvidence::open($session)],
            'task_id' => $session->practical_task_id,
            'tasks' => PracticalEvidence::tasks($session, $viewer),
            'modules' => DutyArea::query()->where('programme_version_id', $session->cohort->programme_version_id)->orderBy('number')->pluck('title')->all(), // PE-2c
            'learners' => Attendance::roll($session)->map(fn ($e) => [
                'enrolment_id' => $e->id, 'name' => $e->learner->fullName(),
                'present' => isset($present[$e->id]) ? ($present[$e->id]->source === 'learner' ? 'checked_in' : 'by_hand') : null,
                'mark_id' => $present[$e->id]->id ?? null, 'help' => ClassHelp::open($present[$e->id] ?? null), // HELP-1
                'records' => ($records[$e->id] ?? collect())->map(fn (PracticalRecord $r) => [
                    'id' => $r->id, 'status' => $r->status, 'note' => $r->note, 'try' => $r->try, 'flags' => $r->flags, 'task_id' => $r->assessment_task_id,
                    'checklist' => $r->ticks(), 'photo_ids' => $r->photos->pluck('id')->all(), 'by' => $r->recorder?->name, 'at' => $r->created_at->toIso8601String(),
                    'where' => SigningEvidence::line($r->capture, 'Recorded'), 'withdrawn_reason' => $r->withdrawn_reason,
                    'replies' => $r->replies->map(fn (PracticalReply $x) => PracticalReplies::out($x))->all(),
                ])->values()->all(),
            ])->sortBy('name')->values()->all(),
            'photos' => $photos->map(fn (PracticalPhoto $p) => self::photoOut($p))->all(),
            'practice' => PracticeAfterClass::matching($session), 'not_there_yet' => count(PracticeAfterClass::notThereYet($session)), 'absent' => count(PracticeAfterClass::absent($session)), // 28 Dec: Varad
        ];
    }

    /** @return array<string, mixed> */
    private static function photoOut(PracticalPhoto $p): array
    {
        return ['id' => $p->id, 'flags' => $p->flags, 'at' => $p->created_at->toIso8601String(), 'url' => "/practical-photos/{$p->id}"];
    }

    /** Staff of this class only (a manager sees every class). */
    private function mine(Request $request, AttendanceSession $session): void
    {
        $user = $this->user($request);
        if (! $user->hasPermission('staff.manage') && ! $session->cohort()->whereHas('facilitators', fn ($f) => $f->whereKey($user->id))->exists()) {
            throw new NotFoundHttpException;
        }
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
