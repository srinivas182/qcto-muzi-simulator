<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Attendance;

use App\Attendance\Attendance;
use App\Attendance\AttendanceExport;
use App\Attendance\OneClassAtATime;
use App\Audit\AuditLogger;
use App\Documents\SigningEvidence;
use App\Http\Controllers\Controller;
use App\Models\AttendanceMark;
use App\Models\AttendanceSession;
use App\Models\Cohort;
use App\Models\Enrolment;
use App\Models\Learner;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Attendance registers (Sprint 8.1): facilitators open and run registers; learners check in. */
final class AttendanceController extends Controller
{
    public function __construct(private readonly Attendance $attendance, private readonly OneClassAtATime $oneClass) {}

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
            'title' => ['nullable', 'string', 'max:120'], 'grace_minutes' => ['sometimes', 'integer', 'min:0', 'max:120'], 'selfie' => ['sometimes', 'boolean'],
            'replace' => ['sometimes', 'boolean'], // ONE-1: close the class's register that is still open, then open this one
        ] + SigningEvidence::rules()); // 5c-4: where the facilitator opened the register
        $session = $this->attendance->open($cohort, $data, $this->actor($request), $request);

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

    /** A class's registers over a period as CSV (Sprint 8.5). */
    public function csv(Request $request, Cohort $cohort, AttendanceExport $export): Response
    {
        $data = $request->validate(['from' => ['required', 'date'], 'to' => ['required', 'date', 'after_or_equal:from']]);
        $from = CarbonImmutable::parse($data['from'], 'Africa/Johannesburg');
        $to = CarbonImmutable::parse($data['to'], 'Africa/Johannesburg');
        if ($from->diffInDays($to) > 366) {
            throw ValidationException::withMessages(['to' => 'Export at most a year at a time.']);
        }
        $name = 'attendance-'.Str::slug($cohort->name).'-'.$from->toDateString().'-'.$to->toDateString().'.csv';

        return response($export->csv($cohort, $from, $to, $this->actor($request)), 200, ['Content-Type' => 'text/csv; charset=utf-8', 'Content-Disposition' => 'attachment; filename="'.$name.'"', 'Cache-Control' => 'private, no-store']);
    }

    /** One register as a PDF to print and sign (Sprint 8.5). */
    public function pdf(Request $request, AttendanceSession $session, AttendanceExport $export): Response
    {
        /** @var Tenant $tenant */
        $tenant = Tenant::query()->findOrFail($session->tenant_id);

        return response($export->pdf($tenant, $session, $this->actor($request)), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="register-'.$session->starts_at->setTimezone('Africa/Johannesburg')->format('Y-m-d-Hi').'.pdf"', 'Cache-Control' => 'private, no-store']);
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
                // ONE-1: in one class at a time (not for an offline check-in sent later: they may be in another class by now).
                $left = ($data['offline'] ?? false) ? [] : $this->oneClass->leaveOthers($mark, $user);

                return response()->json(['data' => ['status' => $mark->status, 'flags' => $mark->flags, 'checked_in_at' => $mark->checked_in_at?->toIso8601String(), 'enrolment_id' => $enrolment->id, 'left' => $left]]);
            } catch (ValidationException $e) {
                if (! array_key_exists('code', $e->errors())) {
                    throw $e;
                }
                // Varad, 28 Dec 2026: across the learner's classes, show the most useful reason.
                $error = $error === null || self::codeRank($e) < self::codeRank($error) ? $e : $error;
            }
        }
        throw $error ?? new NotFoundHttpException;
    }

    private static function codeRank(ValidationException $e): int
    {
        $message = (string) ($e->errors()['code'][0] ?? '');

        return match (true) {
            $message === Attendance::CODE_CLOSED => 1,
            $message === Attendance::CODE_CHANGED => 2,
            str_starts_with($message, 'That code is for another class') => 3,
            $message === Attendance::CODE_WRONG => 4,
            default => 5,
        };
    }

    /** Learner: my attendance in a class. */
    public function mine(Request $request, Enrolment $enrolment): JsonResponse
    {
        if (! Learner::query()->whereKey($enrolment->learner_id)->where('user_id', $this->actor($request)->id)->exists()) {
            throw new NotFoundHttpException;
        }
        $marks = AttendanceMark::query()->where('enrolment_id', $enrolment->id)->get()->keyBy('session_id');
        $sessions = AttendanceSession::query()->where('cohort_id', $enrolment->cohort_id)->orderByDesc('starts_at')->limit(60)->get();

        $open = $sessions->first(fn (AttendanceSession $s) => $s->closed_at === null && $s->ends_at->isFuture());

        return response()->json(['data' => [
            'rate' => Attendance::rate($enrolment), 'selfie_required' => Attendance::selfieRequired(null, $open),
            'sessions' => $sessions->map(fn (AttendanceSession $s) => ['id' => $s->id, 'title' => $s->title, 'starts_at' => $s->starts_at->toIso8601String(),
                'open' => $s->closed_at === null && $s->ends_at->isFuture(), 'status' => $marks->get($s->id)->status ?? null])->all(),
        ]]);
    }

    /** The provider's attendance settings (Sprint 8): selfie on by default, and how long selfies are kept. */
    public function settings(TenantContext $context): JsonResponse
    {
        $tenant = $context->tenant() ?? throw new NotFoundHttpException;

        return response()->json(['data' => ['selfie' => Attendance::selfieRequired($tenant), 'selfie_days' => (int) $tenant->selfie_days, 'weekly_digest' => (bool) $tenant->weekly_digest]]);
    }

    public function updateSettings(Request $request, TenantContext $context): JsonResponse
    {
        $tenant = $context->tenant() ?? throw new NotFoundHttpException;
        $data = $request->validate(['selfie' => ['sometimes', 'boolean'], 'selfie_days' => ['sometimes', 'integer', 'min:7', 'max:365'], 'weekly_digest' => ['sometimes', 'boolean']]);
        if (isset($data['weekly_digest'])) {
            $tenant->forceFill(['weekly_digest' => (bool) $data['weekly_digest']])->save();
            app(AuditLogger::class)->record('reports.digest_changed', $tenant, null, ['on' => (bool) $data['weekly_digest']], $this->actor($request));
        }
        $this->attendance->configure($tenant, isset($data['selfie']) ? (bool) $data['selfie'] : null, isset($data['selfie_days']) ? (int) $data['selfie_days'] : null, $this->actor($request));

        return $this->settings($context);
    }

    private function actor(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
