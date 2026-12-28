<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Attendance;

use App\Attendance\Attendance;
use App\Attendance\ClassHelp;
use App\Attendance\PhoneAttendance;
use App\Attendance\StillHereNotices;
use App\Documents\SigningEvidence;
use App\Http\Controllers\Controller;
use App\Models\AttendanceDevice;
use App\Models\AttendanceMark;
use App\Models\AttendanceSession;
use App\Models\Cohort;
use App\Models\Enrolment;
use App\Models\Learner;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * 5c-4: attendance with the learner's registered phone. Learners register a phone; facilitators approve it;
 * at the door the phone checks in by itself (no sign-in) by signing the code on the class screen.
 */
final class PhoneController extends Controller
{
    public function __construct(private readonly PhoneAttendance $phones) {}

    /** Learner: my check-in phone (the active one and any request waiting). */
    /** Varad, 25 Dec 2026: "I'm still here" for learners who checked in by signing in. */
    public function stillHere(Request $request): JsonResponse
    {
        return response()->json(['data' => PhoneAttendance::stillHereFor($this->actor($request))])->header('Cache-Control', 'no-store');
    }

    public function answerStillHere(Request $request, AttendanceSession $session): JsonResponse
    {
        $data = $request->validate(SigningEvidence::rules());
        $this->phones->answerSignedIn($this->actor($request), $session, $data);

        return response()->json(['data' => PhoneAttendance::stillHereFor($this->actor($request))]);
    }

    public function mine(Request $request): JsonResponse
    {
        $learner = $this->learner($request);
        $list = AttendanceDevice::query()->where('learner_id', $learner->id)->whereIn('status', [AttendanceDevice::ACTIVE, AttendanceDevice::PENDING])->get();

        return response()->json(['data' => [
            'active' => self::brief($list->firstWhere('status', AttendanceDevice::ACTIVE)),
            'pending' => self::brief($list->firstWhere('status', AttendanceDevice::PENDING)),
        ]])->header('Cache-Control', 'no-store');
    }

    /** Learner (signed in): register this phone; a facilitator approves it. */
    public function register(Request $request): JsonResponse
    {
        $data = $request->validate([
            'public_key' => ['required', 'string', 'max:400'], 'browser_id' => ['required', 'uuid'], 'label' => ['nullable', 'string', 'max:120'],
        ] + SigningEvidence::rules());
        /** @var User $user */
        $user = $request->user();
        $device = $this->phones->register($this->learner($request), $user, $data, $data, $request);

        return response()->json(['data' => self::brief($device)], 201);
    }

    /** Staff: the class's learners and their check-in phones (for approving at induction). */
    public function cohort(Cohort $cohort): JsonResponse
    {
        $enrolments = Enrolment::query()->where('cohort_id', $cohort->id)->whereIn('status', [Enrolment::ENROLLED, Enrolment::ACTIVE])->with('learner:id,first_names,surname')->get();
        $phones = AttendanceDevice::query()->whereIn('learner_id', $enrolments->pluck('learner_id'))->whereIn('status', [AttendanceDevice::ACTIVE, AttendanceDevice::PENDING])->get();

        return response()->json(['data' => $enrolments->map(function (Enrolment $e) use ($phones): array {
            $pending = $phones->where('learner_id', $e->learner_id)->firstWhere('status', AttendanceDevice::PENDING);

            return [
                'enrolment_id' => $e->id, 'name' => trim($e->learner->first_names.' '.$e->learner->surname),
                'active' => self::brief($phones->where('learner_id', $e->learner_id)->firstWhere('status', AttendanceDevice::ACTIVE)),
                'pending' => self::brief($pending),
                // OB-17 (Varad #3): the waiting phone is already another learner's approved phone.
                'pending_same_as' => $pending instanceof AttendanceDevice ? PhoneAttendance::heldBy($pending) : null,
            ];
        })->sortBy('name')->values()->all()])->header('Cache-Control', 'no-store');
    }

    /** Staff: approve or decline a phone, or remove an active one (a note is needed to decline or remove). */
    public function decide(Request $request, AttendanceDevice $device): JsonResponse
    {
        $data = $request->validate(['approve' => ['required', 'boolean'], 'note' => [Rule::requiredIf(! $request->boolean('approve')), 'nullable', 'string', 'min:3', 'max:200']]);
        /** @var User $user */
        $user = $request->user();
        $mine = Cohort::query()->whereHas('enrolments', fn ($q) => $q->where('learner_id', $device->learner_id))
            ->when(! $user->hasPermission('staff.manage'), fn ($q) => $q->whereHas('facilitators', fn ($f) => $f->whereKey($user->id)))->exists();
        if (! $mine) {
            throw new NotFoundHttpException;
        }

        return response()->json(['data' => self::brief($this->phones->decide($device, (bool) $data['approve'], $data['note'] ?? null, $user))]);
    }

    public function ping(Request $request, AttendanceSession $session): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->phones->ping($session, $user);

        return response()->json(['data' => Attendance::register($session->refresh()->load('cohort')) + ['now' => Attendance::current($session)]]);
    }

    public function headcount(Request $request, AttendanceSession $session): JsonResponse
    {
        $data = $request->validate(['count' => ['required', 'integer', 'min:0', 'max:1000']]);
        /** @var User $user */
        $user = $request->user();
        $this->phones->headcount($session, (int) $data['count'], $user);

        return response()->json(['data' => Attendance::register($session->refresh()->load('cohort')) + ['now' => $session->closed_at === null ? Attendance::current($session) : null]]);
    }

    /** Public (no sign-in): the one-time challenge for a registered phone, and where it stands in this register. */
    public function challenge(Request $request, string $session): JsonResponse
    {
        $data = $request->validate(['device_id' => ['required', 'uuid']]);

        return response()->json(['data' => $this->phones->challenge($this->session($session), $data['device_id'])])->header('Cache-Control', 'no-store');
    }

    /** Public (no sign-in): the phone's signed check-in, "I'm still here" or check-out. */
    public function act(Request $request, string $session): JsonResponse
    {
        $data = $request->validate([
            'device_id' => ['required', 'uuid'], 'nonce' => ['required', 'string', 'size:32'], 'signature' => ['required', 'string', 'max:120'],
            'action' => ['required', Rule::in(['in', 'here', 'out'])], 'code' => ['nullable', 'string', 'max:12'], 'browser_id' => ['nullable', 'uuid'],
        ] + SigningEvidence::rules());
        // A stolen device id is useless without the phone's key, but limit guessing per device as well as per address.
        $tries = (int) Cache::increment("attend:tries:{$data['device_id']}");
        if ($tries === 1) {
            Cache::put("attend:tries:{$data['device_id']}", 1, 600);
        } elseif ($tries > 40) {
            abort(429);
        }

        return response()->json(['data' => $this->phones->act($this->session($session), $data, $request)]);
    }

    /** PUSH-1, public: the key browsers need to turn notifications on (null when notifications are not set up). */
    public function pushKey(): JsonResponse
    {
        $key = (string) config('push.vapid.public_key');

        return response()->json(['data' => ['key' => $key === '' || (string) config('push.vapid.private_key') === '' ? null : $key]]);
    }

    /** PUSH-1, public: the registered phone turns notifications on or off (signed, like check-in). */
    public function phonePush(Request $request, string $session): JsonResponse
    {
        $data = $request->validate([
            'device_id' => ['required', 'uuid'], 'nonce' => ['required', 'string', 'size:32'], 'signature' => ['required', 'string', 'max:120'],
            'on' => ['required', 'boolean'], ...self::subscriptionRules(),
        ]);

        return response()->json(['data' => ['on' => $this->phones->pushFromPhone($this->session($session), $data)]]);
    }

    /** PUSH-1, signed-in learner: notifications on (consent) or off for this browser. */
    public function learnerPush(Request $request, StillHereNotices $notices): JsonResponse
    {
        $data = $request->validate(['on' => ['required', 'boolean'], ...self::subscriptionRules()]);
        $learner = $this->learner($request);
        if ($data['on'] && isset($data['keys'])) {
            $notices->subscribe($learner, ['endpoint' => $data['endpoint'], 'keys' => $data['keys']], $this->actor($request));
        } else {
            $notices->unsubscribe($learner, $data['endpoint']);
        }

        return response()->json(['data' => ['on' => StillHereNotices::on($learner, $data['endpoint'])]]);
    }

    /** HELP-1, signed-in learner (checked in or marked present): "I need help", or take it back. */
    public function learnerHelp(Request $request, AttendanceSession $session, ClassHelp $help): JsonResponse
    {
        $data = $request->validate(['on' => ['required', 'boolean'], 'note' => ['nullable', 'string', 'max:160']]);
        $learner = $this->learner($request);
        $mark = AttendanceMark::query()->where('session_id', $session->id)->whereIn('enrolment_id', Enrolment::query()->where('learner_id', $learner->id)->select('id'))->first()
            ?? throw ValidationException::withMessages(['help' => 'Check in first (or ask your facilitator to mark you present), then ask for help.']);
        $data['on'] ? $help->ask($mark, $session, $data['note'] ?? null, $this->actor($request)) : $help->cancel($mark);

        return response()->json(['data' => PhoneAttendance::stillHereFor($this->actor($request))]);
    }

    /** HELP-1, public: the registered phone asks for help (signed, like check-in). */
    public function phoneHelp(Request $request, string $session): JsonResponse
    {
        $data = $request->validate([
            'device_id' => ['required', 'uuid'], 'nonce' => ['required', 'string', 'size:32'], 'signature' => ['required', 'string', 'max:120'],
            'on' => ['required', 'boolean'], 'note' => ['nullable', 'string', 'max:160'],
        ]);

        return response()->json(['data' => ['help' => $this->phones->helpFromPhone($this->session($session), $data)]]);
    }

    /** HELP-1, facilitator: the learner was helped. */
    public function helped(Request $request, AttendanceSession $session, AttendanceMark $mark, ClassHelp $help): JsonResponse
    {
        abort_unless($mark->session_id === $session->id, 404);
        $help->helped($mark, $this->actor($request));

        return response()->json(['data' => Attendance::register($session->refresh()->load('cohort')) + ['now' => Attendance::current($session)]]);
    }

    /** PUSH-1, academy admin: WhatsApp or SMS to learners who did not answer a check (each message costs). */
    public function fallback(Request $request, StillHereNotices $notices, TenantContext $context): JsonResponse
    {
        $data = $request->validate(['on' => ['required', 'boolean']]);
        $tenant = $context->tenant() ?? throw new NotFoundHttpException;
        $notices->setFallback($tenant, (bool) $data['on'], $this->actor($request));

        return response()->json(['data' => ['on' => StillHereNotices::fallbackOn($tenant->refresh())]]);
    }

    /** @return array<string, list<mixed>> */
    private static function subscriptionRules(): array
    {
        return [
            'endpoint' => ['required', 'string', 'url', 'starts_with:https://', 'max:1000'],
            'keys' => ['required_if_accepted:on', 'array'],
            'keys.p256dh' => ['required_with:keys', 'string', 'max:200', 'regex:/^[A-Za-z0-9_-]+={0,2}$/'],
            'keys.auth' => ['required_with:keys', 'string', 'max:60', 'regex:/^[A-Za-z0-9_-]+={0,2}$/'],
        ];
    }

    /** @return array{id: string, label: string|null, status: string, at: string}|null */
    private static function brief(?AttendanceDevice $d): ?array
    {
        return $d === null ? null : ['id' => $d->id, 'label' => $d->label, 'status' => $d->status, 'at' => ($d->decided_at ?? $d->created_at)->toIso8601String()];
    }

    private function session(string $id): AttendanceSession
    {
        if (! preg_match('/^[0-9a-f-]{36}$/i', $id)) {
            throw new NotFoundHttpException;
        }

        return AttendanceSession::query()->with(['centre', 'cohort'])->findOrFail($id);
    }

    private function learner(Request $request): Learner
    {
        /** @var User $user */
        $user = $request->user();

        return Learner::query()->where('user_id', $user->id)->first() ?? throw new NotFoundHttpException;
    }

    private function actor(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
