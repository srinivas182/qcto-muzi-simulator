<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Attendance;

use App\Attendance\Attendance;
use App\Http\Controllers\Controller;
use App\Models\AttendanceMark;
use App\Models\AttendanceSession;
use App\Models\Cohort;
use App\Models\Enrolment;
use App\Models\Learner;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Attendance registers (Sprint 8.1): facilitators open and run registers; learners check in. */
final class AttendanceController extends Controller
{
    public function __construct(private readonly Attendance $attendance) {}

    /** Staff: today's registers for the classes I teach (managers with staff.manage see every class). */
    public function today(Request $request): JsonResponse
    {
        $user = $this->actor($request);
        $from = CarbonImmutable::now('Africa/Johannesburg')->startOfDay();
        $sessions = AttendanceSession::query()->with('cohort:id,name')->whereBetween('starts_at', [$from, $from->endOfDay()])
            ->when(! $user->hasPermission('staff.manage'), fn ($q) => $q->whereHas('cohort.facilitators', fn ($f) => $f->whereKey($user->id)))
            ->orderBy('starts_at')->get();
        $cohorts = Cohort::query()->whereNull('archived_at')
            ->when(! $user->hasPermission('staff.manage'), fn ($q) => $q->whereHas('facilitators', fn ($f) => $f->whereKey($user->id)))
            ->orderBy('name')->get(['id', 'name']);

        return response()->json(['data' => [
            'sessions' => $sessions->map(fn (AttendanceSession $s) => Attendance::register($s))->all(),
            'cohorts' => $cohorts->map(fn (Cohort $c) => ['id' => $c->id, 'name' => $c->name])->all(),
        ]])->header('Cache-Control', 'no-store');
    }

    public function open(Request $request, Cohort $cohort): JsonResponse
    {
        $data = $request->validate([
            'starts_at' => ['required', 'date'], 'ends_at' => ['required', 'date', 'after:starts_at'], 'place' => ['sometimes', Rule::in(['centre', 'online'])],
            'title' => ['nullable', 'string', 'max:120'], 'grace_minutes' => ['sometimes', 'integer', 'min:0', 'max:120'],
        ]);
        $session = $this->attendance->open($cohort, $data, $this->actor($request));

        return response()->json(['data' => Attendance::register($session->load('cohort')) + ['now' => Attendance::current($session)]], 201);
    }

    /** The live register and the code on screen (polled every few seconds). */
    public function show(AttendanceSession $session): JsonResponse
    {
        return response()->json(['data' => Attendance::register($session->load('cohort')) + ['now' => $session->closed_at === null ? Attendance::current($session) : null]])->header('Cache-Control', 'no-store');
    }

    public function mark(Request $request, AttendanceSession $session): JsonResponse
    {
        $data = $request->validate(['enrolment_id' => ['required', 'uuid'], 'status' => ['required', Rule::in(AttendanceMark::STATUSES)], 'reason' => ['required', 'string', 'min:3', 'max:200']]);
        $this->attendance->mark($session, Enrolment::query()->findOrFail($data['enrolment_id']), $data['status'], $data['reason'], $this->actor($request));

        return response()->json(['data' => Attendance::register($session->load('cohort'))]);
    }

    public function close(Request $request, AttendanceSession $session): JsonResponse
    {
        $this->attendance->close($session, $this->actor($request));

        return response()->json(['data' => Attendance::register($session->refresh()->load('cohort'))]);
    }

    /** Staff only: a check-in selfie, never cached, never public. */
    public function selfie(AttendanceMark $mark): StreamedResponse
    {
        if ($mark->selfie_path === null || ! Storage::disk('local')->exists($mark->selfie_path)) {
            throw new NotFoundHttpException;
        }

        return Storage::disk('local')->response($mark->selfie_path, null, ['Cache-Control' => 'private, no-store']);
    }

    /** Learner: check in with the code, a selfie and my location (multipart; safe to resend). */
    public function checkIn(Request $request): JsonResponse
    {
        $data = $request->validate([
            'client_id' => ['required', 'uuid'], 'code' => ['required', 'string', 'max:12'], 'session_id' => ['nullable', 'uuid'], 'enrolment_id' => ['nullable', 'uuid'],
            'at' => ['nullable', 'date'], 'offline' => ['sometimes', 'boolean'], 'consent' => ['sometimes', 'boolean'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'], 'longitude' => ['nullable', 'numeric', 'between:-180,180'], 'accuracy_m' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'selfie' => ['nullable', 'file', 'max:150'],
        ]);
        $user = $this->actor($request);
        // Scanned from the class screen, the phone knows the session but not which of my classes it is.
        $mine = Enrolment::query()->whereIn('learner_id', Learner::query()->where('user_id', $user->id)->select('id'))
            ->when($data['enrolment_id'] ?? null, fn ($q, $id) => $q->whereKey($id))
            ->when(($data['session_id'] ?? null) && ! ($data['enrolment_id'] ?? null), fn ($q) => $q->whereIn('cohort_id', AttendanceSession::query()->whereKey($data['session_id'])->select('cohort_id')))
            ->whereIn('status', [Enrolment::ENROLLED, Enrolment::ACTIVE])->get();
        if ($mine->isEmpty()) {
            throw new NotFoundHttpException;
        }
        $error = null;
        foreach ($mine as $enrolment) {
            try {
                $mark = $this->attendance->checkIn($enrolment, $user, $data, $request->file('selfie'));

                return response()->json(['data' => ['status' => $mark->status, 'flags' => $mark->flags, 'checked_in_at' => $mark->checked_in_at?->toIso8601String(), 'enrolment_id' => $enrolment->id]]);
            } catch (ValidationException $e) {
                $error = $e;
                if (! array_key_exists('code', $e->errors())) {
                    throw $e;
                }
            }
        }
        throw $error ?? new NotFoundHttpException;
    }

    /** Learner: my attendance in a class. */
    public function mine(Request $request, Enrolment $enrolment): JsonResponse
    {
        if (! Learner::query()->whereKey($enrolment->learner_id)->where('user_id', $this->actor($request)->id)->exists()) {
            throw new NotFoundHttpException;
        }
        $marks = AttendanceMark::query()->where('enrolment_id', $enrolment->id)->get()->keyBy('session_id');
        $sessions = AttendanceSession::query()->where('cohort_id', $enrolment->cohort_id)->orderByDesc('starts_at')->limit(60)->get();

        return response()->json(['data' => [
            'rate' => Attendance::rate($enrolment),
            'sessions' => $sessions->map(fn (AttendanceSession $s) => ['id' => $s->id, 'title' => $s->title, 'starts_at' => $s->starts_at->toIso8601String(),
                'open' => $s->closed_at === null && $s->ends_at->isFuture(), 'status' => $marks->get($s->id)->status ?? null])->all(),
        ]]);
    }

    private function actor(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
