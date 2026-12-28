<?php

declare(strict_types=1);

namespace App\Attendance;

use App\Audit\AuditLogger;
use App\Documents\SigningEvidence;
use App\Jobs\StillHereNotify;
use App\Models\AttendanceDevice;
use App\Models\AttendanceMark;
use App\Models\AttendanceSession;
use App\Models\Enrolment;
use App\Models\Learner;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * 5c-4 (agreed with Srini, 21 Dec 2026): check-in with the learner's own registered phone. No sign-in, no photo.
 *
 * Why it is hard to misuse:
 *  - the key lives only on the learner's phone (it cannot be copied), and a facilitator approves the phone in person;
 *  - check-in signs the code that is on the class screen right now, so the phone must be in the room;
 *  - the phone must be within 100 m of the centre (or the centre's own fence, if larger), allowing for its accuracy;
 *  - one phone cannot hold two learners: a second registration on the same phone is refused, and two check-ins from
 *    one phone are flagged;
 *  - random "I'm still here" checks during the session and a check-out catch people who leave;
 *  - the facilitator types a headcount, and the register shows when more learners checked in than are in the room.
 */
final class PhoneAttendance
{
    /** The fence around the centre (metres); a centre's own larger fence wins. */
    public const FENCE_M = 100;

    /** The most of a phone's stated inaccuracy we allow for (a phone that knows nothing must still be close). */
    public const ACCURACY_CAP_M = 150;

    /** How long an "I'm still here" check stays open. */
    public const PING_MINUTES = 3;

    public function __construct(private readonly AuditLogger $audit, private readonly PhoneApprovedNotice $notice, private readonly OneClassAtATime $oneClass) {}

    /**
     * A signed-in learner asks to register this phone. It waits for a facilitator's approval.
     *
     * @param  array{public_key: string, browser_id: string, label?: string|null}  $data
     * @param  array<string, mixed>  $location
     */
    public function register(Learner $learner, User $user, array $data, array $location, Request $request): AttendanceDevice
    {
        $pem = PhoneKey::pem($data['public_key']);
        $taken = AttendanceDevice::query()->where('browser_id', $data['browser_id'])->where('learner_id', '!=', $learner->id)
            ->whereIn('status', [AttendanceDevice::PENDING, AttendanceDevice::ACTIVE])->exists();
        if ($taken) {
            throw ValidationException::withMessages(['browser_id' => 'This phone is already the check-in phone of another learner. Each learner checks in with their own phone. If this phone is yours, ask your facilitator to remove it from the other learner.']);
        }

        return DB::transaction(function () use ($learner, $user, $data, $pem, $location, $request): AttendanceDevice {
            AttendanceDevice::query()->where('learner_id', $learner->id)->where('status', AttendanceDevice::PENDING)
                ->update(['status' => 'declined', 'note' => 'Replaced by a newer request', 'decided_at' => now()]);
            $device = AttendanceDevice::query()->create([
                'learner_id' => $learner->id, 'public_key' => $pem, 'browser_id' => $data['browser_id'],
                'label' => $data['label'] ?? SigningEvidence::device((string) $request->userAgent()), 'status' => AttendanceDevice::PENDING,
                'evidence' => SigningEvidence::capture($request, $location, 'signed_in', SigningEvidence::who($user)),
            ]);
            $this->audit->record('attendance.phone_requested', $device, null, ['learner' => $learner->id], $user);

            return $device;
        });
    }

    /** A facilitator approves or declines a phone (or removes an active one). Approving replaces the old phone. */
    public function decide(AttendanceDevice $device, bool $approve, ?string $note, User $by): AttendanceDevice
    {
        if ($approve && $device->status !== AttendanceDevice::PENDING) {
            throw ValidationException::withMessages(['device' => 'This phone is not waiting for approval.']);
        }
        if (! $approve && ! in_array($device->status, [AttendanceDevice::PENDING, AttendanceDevice::ACTIVE], true)) {
            throw ValidationException::withMessages(['device' => 'This phone is already removed.']);
        }
        if ($approve && ($other = self::heldBy($device)) !== null) { // OB-17 (Varad #3): one phone, one learner, also for staff
            throw ValidationException::withMessages(['device' => "This phone is already {$other}'s check-in phone. Remove it from {$other} first, or ask this learner to register their own phone."]);
        }
        DB::transaction(function () use ($device, $approve, $note, $by): void {
            if ($approve) {
                AttendanceDevice::query()->where('learner_id', $device->learner_id)->where('status', AttendanceDevice::ACTIVE)
                    ->update(['status' => 'revoked', 'note' => 'Replaced by a new phone', 'decided_by' => $by->id, 'decided_at' => now()]);
            }
            $device->update([
                'status' => $approve ? AttendanceDevice::ACTIVE : ($device->status === AttendanceDevice::ACTIVE ? 'revoked' : 'declined'),
                'note' => $note, 'decided_by' => $by->id, 'decided_at' => now(),
            ]);
        });
        $this->audit->record($approve ? 'attendance.phone_approved' : 'attendance.phone_removed', $device, null, ['learner' => $device->learner_id, 'note' => $note], $by);
        if ($approve) {
            $this->notice->send($device, $by); // OB-14: tell the learner (SMS or WhatsApp, and email)
        }

        return $device;
    }

    /** OB-17: the name of another learner whose approved check-in phone is this same phone (browser), if any. */
    public static function heldBy(AttendanceDevice $device): ?string
    {
        $other = AttendanceDevice::query()->with('learner:id,first_names,surname')->where('browser_id', $device->browser_id)
            ->where('learner_id', '!=', $device->learner_id)->where('status', AttendanceDevice::ACTIVE)->first();

        return $other?->learner === null ? null : trim($other->learner->first_names.' '.$other->learner->surname);
    }

    /**
     * Step 1 at the door: a one-time challenge for this phone and register (valid 2 minutes), and where it stands.
     *
     * @return array{nonce: string, checked_in: bool, checked_out: bool, ping: array{id: string, until: string}|null, answered: bool, closed: bool}
     */
    public function challenge(AttendanceSession $session, string $deviceId): array
    {
        [, $enrolment] = $this->who($session, $deviceId);
        $nonce = Str::random(32);
        Cache::put("attend:n:{$nonce}", "{$session->id}|{$deviceId}", 120);
        $mark = AttendanceMark::query()->where('session_id', $session->id)->where('enrolment_id', $enrolment->id)->first();
        $ping = self::openPing($session);

        return [
            'nonce' => $nonce, 'checked_in' => $mark !== null && $mark->source === 'learner' && $mark->checked_in_at !== null,
            'checked_out' => $mark?->checked_out_at !== null, 'ping' => $ping === null ? null : ['id' => $ping['id'], 'until' => $ping['until']],
            'answered' => $ping !== null && in_array($ping['id'], $mark->confirmations ?? [], true), 'closed' => $session->closed_at !== null,
            'help' => ClassHelp::open($mark), // HELP-1
        ];
    }

    /**
     * Step 2: the phone's signed action: check in (with the code on screen), "I'm still here", or check out.
     *
     * @param  array{device_id: string, nonce: string, signature: string, action: string, code?: string|null, browser_id?: string|null, latitude?: float|null, longitude?: float|null, accuracy?: float|null, location?: string|null}  $data
     * @return array{status: string, first_name: string, checked_out: bool, late: bool, left: list<string>}
     */
    public function act(AttendanceSession $session, array $data, Request $request): array
    {
        [$device, $enrolment] = $this->who($session, $data['device_id']);
        if (Cache::pull("attend:n:{$data['nonce']}") !== "{$session->id}|{$device->id}") {
            throw ValidationException::withMessages(['nonce' => 'expired']);
        }
        $action = $data['action'];
        $code = $action === 'in' ? (preg_replace('/\D/', '', (string) ($data['code'] ?? '')) ?? '') : '';
        if (! PhoneKey::verify($device->public_key, PhoneKey::message($session->id, $data['nonce'], $action, $code), $data['signature'])) {
            throw ValidationException::withMessages(['signature' => 'This phone could not prove it is the registered phone.']);
        }
        if ($session->closed_at !== null) {
            throw ValidationException::withMessages(['session' => 'closed']);
        }
        $now = CarbonImmutable::now();
        $distance = $action === 'out' ? null : $this->place($session, $data); // leaving needs no fence
        $evidence = SigningEvidence::capture($request, $data, 'signed_in') + ['method' => 'phone_key', 'device_id' => $device->id, 'distance_m' => $distance];
        $evidence['method'] = 'phone_key';
        $device->forceFill(['last_used_at' => $now])->save();
        $first = trim((string) ($enrolment->learner->first_names ?? ''));
        $first = $first === '' ? '' : (string) Str::of($first)->explode(' ')->first();

        if ($action === 'in') {
            if (! Attendance::valid($session, $code, $now)) {
                throw ValidationException::withMessages(['code' => 'That code has changed. Scan the code on the screen again.']);
            }
            $late = $now > CarbonImmutable::parse($session->starts_at)->addMinutes($session->grace_minutes);
            $mark = DB::transaction(function () use ($session, $enrolment, $device, $data, $now, $late, $distance, $evidence): AttendanceMark {
                $mark = AttendanceMark::query()->where('session_id', $session->id)->where('enrolment_id', $enrolment->id)->lockForUpdate()->first();
                if ($mark !== null && $mark->source === 'learner' && $mark->checked_in_at !== null) {
                    $this->oneClass->comeBack($mark); // ONE-1: back from another class

                    return $mark; // already in
                }
                $flags = [];
                $browser = $data['browser_id'] ?? null;
                if ($browser !== null && AttendanceMark::query()->where('session_id', $session->id)->where('enrolment_id', '!=', $enrolment->id)->where('evidence->browser_id', $browser)->exists()) {
                    $flags[] = 'same_phone';
                }
                $values = [
                    'status' => $late ? 'late' : 'present', 'flags' => $flags, 'source' => 'learner', 'method' => 'phone', 'device_id' => $device->id,
                    'checked_in_at' => $now, 'latitude' => $evidence['lat'], 'longitude' => $evidence['lng'], 'accuracy_m' => $evidence['accuracy_m'],
                    'distance_m' => $distance, 'reason' => null, 'marked_by' => null, 'evidence' => $evidence + ['browser_id' => $browser],
                ];
                $mark === null
                    ? $mark = AttendanceMark::query()->create($values + ['session_id' => $session->id, 'enrolment_id' => $enrolment->id, 'client_id' => (string) Str::uuid()])
                    : $mark->update($values);

                return $mark;
            });

            $left = $this->oneClass->leaveOthers($mark); // ONE-1: in one class at a time

            return ['status' => $mark->status, 'first_name' => $first, 'checked_out' => $mark->checked_out_at !== null, 'late' => $mark->status === 'late', 'left' => $left];
        }

        $mark = AttendanceMark::query()->where('session_id', $session->id)->where('enrolment_id', $enrolment->id)->first();
        if ($mark === null || $mark->checked_in_at === null || $mark->status === 'absent') {
            throw ValidationException::withMessages(['action' => 'Check in first.']);
        }
        if ($action === 'here') {
            $ping = self::openPing($session) ?? throw ValidationException::withMessages(['action' => 'There is no check open right now.']);
            $mark->update(['confirmations' => array_values(array_unique([...$mark->confirmations, $ping['id']]))]);
        } else {
            $mark->update(['checked_out_at' => $mark->checked_out_at ?? $now, 'evidence' => ($mark->evidence ?? []) + ['out' => $evidence]]);
        }

        return ['status' => $mark->status, 'first_name' => $first, 'checked_out' => $mark->checked_out_at !== null, 'late' => $mark->status === 'late', 'left' => []];
    }

    /** The facilitator asks everyone to tap "I'm still here" (open 3 minutes). */
    public function ping(AttendanceSession $session, User $by): AttendanceSession
    {
        if ($session->closed_at !== null) {
            throw ValidationException::withMessages(['session' => 'This register is closed.']);
        }
        if (self::openPing($session) !== null) {
            throw ValidationException::withMessages(['session' => 'A check is already open.']);
        }
        $now = CarbonImmutable::now();
        $id = Str::lower(Str::random(10));
        $session->update(['pings' => [...$session->pings, ['id' => $id, 'at' => $now->toIso8601String(), 'until' => $now->addMinutes(self::PING_MINUTES)->toIso8601String()]]]);
        $this->audit->record('attendance.still_here', $session, null, [], $by);
        // PUSH-1: notifications to learners who closed the page; WhatsApp/SMS a minute later for those who did not answer.
        StillHereNotify::dispatch($session->tenant_id, $session->id, $id)->afterCommit();
        StillHereNotify::dispatch($session->tenant_id, $session->id, $id, true)->delay(now()->addSeconds(StillHereNotices::FALLBACK_SECONDS))->afterCommit();

        return $session;
    }

    /** The facilitator counts the people in the room. */
    public function headcount(AttendanceSession $session, int $count, User $by): AttendanceSession
    {
        $session->update(['headcount' => $count, 'headcount_at' => now()]);
        $this->audit->record('attendance.headcount', $session, null, ['count' => $count], $by);

        return $session;
    }

    /** @return array{id: string, at: string, until: string}|null */
    public static function openPing(AttendanceSession $session): ?array
    {
        $now = CarbonImmutable::now();
        foreach (array_reverse($session->pings) as $p) {
            if (CarbonImmutable::parse($p['at']) <= $now && CarbonImmutable::parse($p['until']) > $now) {
                return $p;
            }
        }

        return null;
    }

    /**
     * Varad, 25 Dec 2026: learners who checked in by signing in (the code) are asked "I'm still here" too, on their
     * Check in page and Home. Open checks for this learner's open check-ins.
     *
     * @return list<array{session_id: string, class: string, starts_at: string, ping: array{id: string, at: string, until: string}|null, answered: bool}>
     */
    public static function stillHereFor(User $user): array
    {
        $enrolments = Enrolment::query()->whereIn('learner_id', Learner::query()->where('user_id', $user->id)->select('id'))->pluck('id');
        // Checked in by themselves, or (HELP-1) marked present by hand: both may ask for help; only the first get the check.
        $marks = AttendanceMark::query()->whereIn('enrolment_id', $enrolments)->whereIn('status', ['present', 'late'])->whereNull('checked_out_at')
            ->where(fn ($q) => $q->where(fn ($l) => $l->where('source', 'learner')->whereNotNull('checked_in_at')->where('checked_in_at', '>', now()->subHours(12)))->orWhere('source', 'manual'))->get();
        $sessions = AttendanceSession::query()->with('cohort:id,name')->whereIn('id', $marks->pluck('session_id'))->whereNull('closed_at')->where('ends_at', '>', now())
            ->where('starts_at', '>', now()->subHours(12))->get()->keyBy('id');

        return $marks->filter(fn (AttendanceMark $m) => $sessions->has($m->session_id))->map(function (AttendanceMark $m) use ($sessions): array {
            $s = $sessions[$m->session_id];
            $ping = $m->source === 'learner' ? self::openPing($s) : null;

            return ['session_id' => $s->id, 'class' => $s->cohort->name, 'starts_at' => $s->starts_at->toIso8601String(), 'ping' => $ping, 'answered' => $ping !== null && in_array($ping['id'], $m->confirmations ?? [], true),
                'help' => ClassHelp::open($m), 'help_left' => ClassHelp::MAX_PER_CLASS - $m->help_count];
        })->values()->all();
    }

    /**
     * A signed-in learner answers the open check, from the room (the same location rule as the phone).
     *
     * @param  array<string, mixed>  $data
     */
    public function answerSignedIn(User $user, AttendanceSession $session, array $data): void
    {
        $enrolments = Enrolment::query()->whereIn('learner_id', Learner::query()->where('user_id', $user->id)->select('id'))->pluck('id');
        $mark = AttendanceMark::query()->where('session_id', $session->id)->whereIn('enrolment_id', $enrolments)->where('source', 'learner')->first();
        if ($mark === null || $mark->checked_in_at === null || $mark->checked_out_at !== null) {
            throw ValidationException::withMessages(['session' => 'Check in first.']);
        }
        $ping = self::openPing($session) ?? throw ValidationException::withMessages(['session' => 'There is no check open right now.']);
        $this->place($session, $data);
        $mark->update(['confirmations' => array_values(array_unique([...$mark->confirmations, $ping['id']]))]);
    }

    /** How many finished "I'm still here" checks a mark missed (only checks after it checked in and before it left). */
    public static function missed(AttendanceSession $session, ?AttendanceMark $mark): int
    {
        if ($mark === null || ! in_array($mark->method, ['phone', 'code'], true) || $mark->checked_in_at === null) {
            return 0;
        }
        $now = CarbonImmutable::now();

        return collect($session->pings)->filter(fn (array $p) => CarbonImmutable::parse($p['until']) <= $now
            && CarbonImmutable::parse($p['at']) >= $mark->checked_in_at && ($mark->checked_out_at === null || CarbonImmutable::parse($p['at']) < $mark->checked_out_at)
            && ! in_array($p['id'], $mark->confirmations, true))->count();
    }

    /**
     * Where the centre is: its saved location, or where the facilitator stood when opening the register.
     *
     * @return array{0: float, 1: float, 2: int}|null latitude, longitude, fence in metres
     */
    public static function anchor(AttendanceSession $session): ?array
    {
        $c = $session->centre;
        if ($c !== null && $c->latitude !== null && $c->longitude !== null) {
            return [(float) $c->latitude, (float) $c->longitude, max(self::FENCE_M, (int) $c->geofence_radius_m)];
        }
        $o = $session->opened_evidence;
        if (is_array($o) && isset($o['lat'], $o['lng'])) {
            return [(float) $o['lat'], (float) $o['lng'], self::FENCE_M];
        }

        return null;
    }

    /**
     * The 100 m rule for a class at the centre: refuse when even the phone's accuracy cannot place it inside.
     *
     * @param  array<string, mixed>  $data
     */
    private function place(AttendanceSession $session, array $data): ?int
    {
        if ($session->place !== 'centre') {
            return null;
        }
        $anchor = self::anchor($session);
        if ($anchor === null) {
            return null;
        }
        if (! isset($data['latitude'], $data['longitude']) || ! is_numeric($data['latitude']) || ! is_numeric($data['longitude'])) {
            throw ValidationException::withMessages(['location' => 'location_needed']);
        }
        $distance = Attendance::metres((float) $data['latitude'], (float) $data['longitude'], $anchor[0], $anchor[1]);
        $slack = min(self::ACCURACY_CAP_M, (int) round((float) ($data['accuracy'] ?? 0)));
        if ($distance - $slack > $anchor[2]) {
            throw ValidationException::withMessages(['location' => "too_far:{$distance}"]);
        }

        return $distance;
    }

    /**
     * PUSH-1: the registered phone turns "Are you still here?" notifications on or off on the check-in page. It proves
     * it is the registered phone the same way as for check-in: its key signs a one-time challenge.
     *
     * @param  array{device_id: string, nonce: string, signature: string, on: bool, endpoint: string, keys?: array{p256dh: string, auth: string}}  $data
     */
    public function pushFromPhone(AttendanceSession $session, array $data): bool
    {
        [$device] = $this->who($session, $data['device_id']);
        if (Cache::pull("attend:n:{$data['nonce']}") !== "{$session->id}|{$device->id}") {
            throw ValidationException::withMessages(['nonce' => 'expired']);
        }
        $action = $data['on'] ? 'push' : 'push-off';
        if (! PhoneKey::verify($device->public_key, PhoneKey::message($session->id, $data['nonce'], $action), $data['signature'])) {
            throw ValidationException::withMessages(['signature' => 'This phone could not prove it is the registered phone.']);
        }
        $learner = Learner::query()->findOrFail($device->learner_id);
        $notices = app(StillHereNotices::class);
        if ($data['on'] && isset($data['keys'])) {
            $notices->subscribe($learner, ['endpoint' => $data['endpoint'], 'keys' => $data['keys']], null, $device);

            return true;
        }
        $notices->unsubscribe($learner, $data['endpoint']);

        return false;
    }

    /**
     * HELP-1: the registered phone asks for help (or takes it back), signed like check-in.
     *
     * @param  array{device_id: string, nonce: string, signature: string, on: bool, note?: string|null}  $data
     * @return array{at: string, note: string|null}|null
     */
    public function helpFromPhone(AttendanceSession $session, array $data): ?array
    {
        [$device, $enrolment] = $this->who($session, $data['device_id']);
        if (Cache::pull("attend:n:{$data['nonce']}") !== "{$session->id}|{$device->id}") {
            throw ValidationException::withMessages(['nonce' => 'expired']);
        }
        if (! PhoneKey::verify($device->public_key, PhoneKey::message($session->id, $data['nonce'], $data['on'] ? 'help' : 'help-off'), $data['signature'])) {
            throw ValidationException::withMessages(['signature' => 'This phone could not prove it is the registered phone.']);
        }
        $mark = AttendanceMark::query()->where('session_id', $session->id)->where('enrolment_id', $enrolment->id)->first()
            ?? throw ValidationException::withMessages(['help' => 'Check in first (or ask your facilitator to mark you present), then ask for help.']);
        $help = app(ClassHelp::class);

        return ClassHelp::open($data['on'] ? $help->ask($mark, $session, $data['note'] ?? null, null) : $help->cancel($mark));
    }

    /**
     * The phone's learner and their place in this register's class.
     *
     * @return array{0: AttendanceDevice, 1: Enrolment}
     */
    private function who(AttendanceSession $session, string $deviceId): array
    {
        $device = AttendanceDevice::query()->whereKey($deviceId)->first();
        if ($device !== null && $device->status !== AttendanceDevice::ACTIVE) {
            throw ValidationException::withMessages(['device' => $device->status === AttendanceDevice::PENDING ? 'pending' : 'not_registered']);
        }
        $enrolment = $device === null ? null : Enrolment::query()->with('learner:id,first_names')->where('cohort_id', $session->cohort_id)
            ->where('learner_id', $device->learner_id)->whereIn('status', [Enrolment::ENROLLED, Enrolment::ACTIVE])->first();
        if ($device === null || $enrolment === null) {
            throw ValidationException::withMessages(['device' => $device === null ? 'not_registered' : 'not_in_class']);
        }

        return [$device, $enrolment];
    }
}
