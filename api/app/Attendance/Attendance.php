<?php

declare(strict_types=1);

namespace App\Attendance;

use App\Audit\AuditLogger;
use App\Documents\SigningEvidence;
use App\Identity\ConsentService;
use App\Models\AttendanceDevice;
use App\Models\AttendanceMark;
use App\Models\AttendanceSession;
use App\Models\Cohort;
use App\Models\Enrolment;
use App\Models\PushSubscription;
use App\Models\Tenant;
use App\Models\User;
use App\Notify\PushSender;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Attendance registers (Sprint 8.1).
 *
 * The facilitator shows a six-digit code (and a QR code carrying it) that changes every 30 seconds. It is an HMAC
 * of the session's secret and the 30-second window, so the server can check a code for any moment without storing
 * codes: a check-in made offline is checked against the code that was on the screen at that time.
 *
 * Location and lateness are flags for the facilitator, never a refusal: GPS indoors is unreliable, and a person
 * decides. Selfies are kept privately, only to prove attendance, and deleted after the provider's retention
 * period. There is no face recognition (biometric data is special personal information under POPIA).
 */
final class Attendance
{
    public const WINDOW = 30;

    public const SELFIE_BYTES = 153600;

    public const CONSENT = 'attendance_selfie';

    public function __construct(private readonly AuditLogger $audit, private readonly ConsentService $consents, private readonly OneClassAtATime $oneClass) {}

    /**
     * ONE-1 (Srini, 28 Dec 2026): one open register per class at a time. If the class already has an open register for
     * these hours, the facilitator chooses: use it (error "already_open:<id>") or close it and start this one (replace).
     *
     * @param  array{starts_at: string, ends_at: string, place?: string, title?: string|null, grace_minutes?: int, selfie?: bool, replace?: bool, latitude?: float|null, longitude?: float|null, accuracy?: float|null, location?: string|null}  $data
     */
    public function open(Cohort $cohort, array $data, User $by, ?Request $request = null): AttendanceSession
    {
        $starts = CarbonImmutable::parse($data['starts_at'])->utc();
        $ends = CarbonImmutable::parse($data['ends_at'])->utc();
        $clashes = AttendanceSession::query()->where('cohort_id', $cohort->id)->whereNull('closed_at')->where('ends_at', '>', CarbonImmutable::now())
            ->where('starts_at', '<', $ends)->where('ends_at', '>', $starts)->orderBy('starts_at')->get();
        if ($clashes->isNotEmpty()) {
            if (! ($data['replace'] ?? false)) {
                throw ValidationException::withMessages(['open' => 'already_open:'.$clashes->firstOrFail()->id]);
            }
            foreach ($clashes as $clash) {
                $this->close($clash, $by);
            }
        }
        $place = ($data['place'] ?? 'centre') === 'online' ? 'online' : 'centre';
        $session = AttendanceSession::query()->create([
            'cohort_id' => $cohort->id, 'centre_id' => $place === 'centre' ? $cohort->centre_id : null, 'place' => $place,
            'title' => $data['title'] ?? null, 'starts_at' => CarbonImmutable::parse($data['starts_at'])->utc(), 'ends_at' => CarbonImmutable::parse($data['ends_at'])->utc(),
            'grace_minutes' => $data['grace_minutes'] ?? 15, 'secret' => bin2hex(random_bytes(32)), 'opened_by' => $by->id,
            // W6.3: the facilitator may switch the selfie off for this register only (null keeps the provider's setting).
            'selfie' => isset($data['selfie']) && $data['selfie'] === false ? false : null,
            // 5c-4: where the facilitator stood when opening (a record, and the fence when the centre has no location).
            'opened_evidence' => SigningEvidence::capture($request, $data, 'signed_in', SigningEvidence::who($by)),
        ]);
        $centre = $session->centre;
        $ev = $session->opened_evidence;
        if ($centre !== null && $centre->latitude !== null && $centre->longitude !== null && isset($ev['lat'], $ev['lng'])) {
            $session->update(['opener_distance_m' => self::metres((float) $ev['lat'], (float) $ev['lng'], (float) $centre->latitude, (float) $centre->longitude)]);
        }
        $this->audit->record('attendance.opened', $session, null, ['cohort' => $cohort->id], $by);

        return $session;
    }

    /** The code on screen at a moment. */
    public static function code(AttendanceSession $s, ?CarbonImmutable $at = null): string
    {
        $window = intdiv(($at ?? CarbonImmutable::now())->getTimestamp(), self::WINDOW);
        $n = hexdec(substr(hash_hmac('sha256', (string) $window, $s->secret), 0, 8)) % 1000000;

        return str_pad((string) $n, 6, '0', STR_PAD_LEFT);
    }

    /**
     * Whether a code was on screen at a moment, or in the windows before it: one for the phone (scan and send), more for
     * a learner who types the code and then takes a selfie (Varad, 28 Dec 2026: 2 minutes).
     */
    public static function valid(AttendanceSession $s, string $code, CarbonImmutable $at, int $windowsBack = 1): bool
    {
        for ($i = 0; $i <= $windowsBack; $i++) {
            if (hash_equals(self::code($s, $at->subSeconds($i * self::WINDOW)), $code)) {
                return true;
            }
        }

        return false;
    }

    /** A typed code is accepted this many windows back (4 × 30 s = 2 minutes). */
    public const TYPED_WINDOWS_BACK = 4;

    /** Why a code was refused, most useful first (the controller shows the best one across a learner's classes). */
    public const CODE_CLOSED = 'This register is closed. Ask your facilitator.';

    public const CODE_CHANGED = 'That code has changed. Type the code on the screen now.';

    public const CODE_WRONG = 'That code is not right. Check the code on the screen and try again.';

    public const CODE_NO_REGISTER = 'Your class has no open register right now. Ask your facilitator to open it.';

    /** @return array{code: string, qr: string, seconds_left: int} */
    public static function current(AttendanceSession $s): array
    {
        $now = CarbonImmutable::now();
        $code = self::code($s, $now);

        return ['code' => $code, 'qr' => "simuwork:attend:{$s->id}:{$code}", 'seconds_left' => self::WINDOW - ($now->getTimestamp() % self::WINDOW)];
    }

    /** Distance in metres between two points (haversine). */
    public static function metres(float $lat1, float $lng1, float $lat2, float $lng2): int
    {
        $r = 6371000;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return (int) round(2 * $r * asin(min(1, sqrt($a))));
    }

    /**
     * A learner checks in. Safe to send twice (the phone's client id). The code is checked for the moment of the
     * check-in: now, or when it was made offline (within the session, never in the future).
     *
     * @param  array{client_id: string, code: string, session_id?: string|null, at?: string|null, offline?: bool, latitude?: float|null, longitude?: float|null, accuracy_m?: int|null, consent?: bool}  $data
     */
    public function checkIn(Enrolment $enrolment, User $user, array $data, ?UploadedFile $selfie): AttendanceMark
    {
        $existing = AttendanceMark::query()->where('client_id', $data['client_id'])->first();
        if ($existing !== null) {
            if ($existing->enrolment_id !== $enrolment->id) {
                throw ValidationException::withMessages(['client_id' => 'This check-in id is already used.']);
            }

            return $existing;
        }
        $now = CarbonImmutable::now();
        $offline = (bool) ($data['offline'] ?? false);
        $at = $offline && isset($data['at']) ? CarbonImmutable::parse($data['at'])->utc() : $now;
        if ($at > $now) {
            $at = $now;
        }
        $code = preg_replace('/\D/', '', $data['code']) ?? '';
        $sessions = AttendanceSession::query()->where('cohort_id', $enrolment->cohort_id)
            ->when($data['session_id'] ?? null, fn ($q, $id) => $q->whereKey($id))
            ->where('starts_at', '<=', $at->addMinutes(30))->where('ends_at', '>=', $at->subMinutes(60))->get();
        $session = $sessions->first(fn (AttendanceSession $s) => ($s->closed_at === null || $offline) && self::valid($s, $code, $at, self::TYPED_WINDOWS_BACK));
        if ($session === null) {
            // OB-17 (Varad #8): a right code for another class gets its own message, so the learner knows why.
            $other = AttendanceSession::query()->with('cohort:id,name')->where('cohort_id', '!=', $enrolment->cohort_id)->whereNull('closed_at')
                ->where('starts_at', '<=', $at->addMinutes(30))->where('ends_at', '>=', $at->subMinutes(60))->get()
                ->first(fn (AttendanceSession $s) => self::valid($s, $code, $at));
            if ($other !== null) {
                throw ValidationException::withMessages(['code' => 'That code is for another class ('.($other->cohort->name ?? 'not yours').'). Check in at your own class: '.($enrolment->cohort->name ?? '').'.']);
            }
            // Varad, 28 Dec 2026: say exactly why, so the learner knows what to do.
            $recent = $sessions->first(fn (AttendanceSession $s) => self::valid($s, $code, $at, 20)); // shown in the last 10 minutes
            if ($recent !== null) {
                throw ValidationException::withMessages(['code' => $recent->closed_at !== null ? self::CODE_CLOSED : self::CODE_CHANGED]);
            }
            throw ValidationException::withMessages(['code' => $sessions->contains(fn (AttendanceSession $s) => $s->closed_at === null) ? self::CODE_WRONG : self::CODE_NO_REGISTER]);
        }
        if ($selfie === null && self::selfieRequired(null, $session)) {
            throw ValidationException::withMessages(['selfie' => 'selfie_required']);
        }
        if ($selfie !== null && ! ($data['consent'] ?? false) && ! $this->agreed($user)) {
            throw ValidationException::withMessages(['consent' => 'consent_required']);
        }
        if ($selfie !== null && ($data['consent'] ?? false) && ! $this->agreed($user)) {
            $this->consents->record($user, self::CONSENT, true);
        }

        $flags = [];
        $distance = null;
        $lat = isset($data['latitude']) ? (float) $data['latitude'] : null;
        $lng = isset($data['longitude']) ? (float) $data['longitude'] : null;
        $centre = $session->place === 'centre' ? $session->centre : null;
        if ($session->place === 'centre') {
            if ($lat === null || $lng === null) {
                $flags[] = 'no_location';
            } elseif ($centre !== null && $centre->latitude !== null && $centre->longitude !== null) {
                $distance = self::metres($lat, $lng, (float) $centre->latitude, (float) $centre->longitude);
                // Outside only if even the phone's accuracy cannot place it inside the fence.
                if ($distance - (int) ($data['accuracy_m'] ?? 0) > max(50, (int) $centre->geofence_radius_m)) {
                    $flags[] = 'outside';
                }
            }
        }
        $offline && $flags[] = 'offline';
        // 5c-4: at the centre, a check-in by signing in instead of with the registered phone is shown to the facilitator.
        if ($session->place === 'centre' && ! AttendanceDevice::query()->where('learner_id', $enrolment->learner_id)->where('status', AttendanceDevice::ACTIVE)->exists()) {
            $flags[] = 'not_registered';
        }
        $late = $at > CarbonImmutable::parse($session->starts_at)->addMinutes($session->grace_minutes);

        return DB::transaction(function () use ($session, $enrolment, $data, $flags, $at, $late, $lat, $lng, $distance, $selfie): AttendanceMark {
            $mark = AttendanceMark::query()->where('session_id', $session->id)->where('enrolment_id', $enrolment->id)->lockForUpdate()->first();
            if ($mark !== null && $mark->source === 'learner') {
                $this->oneClass->comeBack($mark); // ONE-1: back from another class

                return $mark; // already checked in
            }
            $values = [
                'client_id' => $data['client_id'], 'status' => $late ? 'late' : 'present', 'flags' => $flags, 'source' => 'learner',
                'checked_in_at' => $at, 'latitude' => $lat, 'longitude' => $lng, 'accuracy_m' => isset($data['accuracy_m']) ? (int) $data['accuracy_m'] : null,
                'distance_m' => $distance, 'reason' => null, 'marked_by' => null, 'method' => 'code',
            ];
            $mark === null
                ? $mark = AttendanceMark::query()->create($values + ['session_id' => $session->id, 'enrolment_id' => $enrolment->id])
                : $mark->update($values);
            if ($selfie !== null) {
                $this->storeSelfie($mark, $selfie);
            }

            return $mark;
        });
    }

    /** A selfie with the GPS stamp is on by default; a provider can switch it off (decided with Srini, Nov 2026). */
    public static function selfieRequired(?Tenant $tenant = null, ?AttendanceSession $session = null): bool
    {
        if ($session?->selfie === false) {
            return false; // switched off for this register (W6.3)
        }
        $tenant ??= app(TenantContext::class)->tenant();

        return (bool) ($tenant?->settings['attendance']['selfie'] ?? true);
    }

    /** The provider's attendance settings: selfie on or off, and how many days selfies are kept (audited). */
    public function configure(Tenant $tenant, ?bool $selfie, ?int $days, User $by): void
    {
        $before = ['selfie' => self::selfieRequired($tenant), 'selfie_days' => (int) $tenant->selfie_days];
        $settings = $tenant->settings;
        if ($selfie !== null) {
            $settings['attendance'] = ['selfie' => $selfie] + ($settings['attendance'] ?? []);
        }
        $tenant->forceFill(['settings' => $settings] + ($days !== null ? ['selfie_days' => $days] : []))->save();
        $this->audit->record('attendance.settings_changed', $tenant, ['before' => $before, 'after' => ['selfie' => self::selfieRequired($tenant), 'selfie_days' => (int) $tenant->selfie_days]], [], $by);
    }

    private function agreed(User $user): bool
    {
        return DB::table('user_consents')->where('user_id', $user->id)->where('purpose', self::CONSENT)->where('granted', true)->exists();
    }

    private function storeSelfie(AttendanceMark $mark, UploadedFile $file): void
    {
        $mime = (string) $file->getMimeType();
        if (! in_array($mime, ['image/jpeg', 'image/webp'], true) || (int) $file->getSize() > self::SELFIE_BYTES) {
            throw ValidationException::withMessages(['selfie' => 'Send a JPEG or WebP photo of 150 KB or less.']);
        }
        $path = $file->storeAs("attendance/{$mark->tenant_id}/{$mark->session_id}", $mark->enrolment_id.'-'.Str::lower(Str::random(6)).($mime === 'image/webp' ? '.webp' : '.jpg'), 'local');
        $mark->update(['selfie_path' => $path, 'selfie_bytes' => (int) $file->getSize()]);
    }

    /** A facilitator marks a learner by hand, with a reason (audited). */
    public function mark(AttendanceSession $session, Enrolment $enrolment, string $status, string $reason, User $by): AttendanceMark
    {
        if ($enrolment->cohort_id !== $session->cohort_id) {
            throw ValidationException::withMessages(['enrolment_id' => 'This learner is not in this class.']);
        }
        $mark = AttendanceMark::query()->updateOrCreate(['session_id' => $session->id, 'enrolment_id' => $enrolment->id], [
            'status' => $status, 'source' => 'manual', 'method' => 'manual', 'reason' => $reason, 'marked_by' => $by->id,
            'checked_in_at' => $status === 'absent' ? null : CarbonImmutable::now(),
        ]);
        $this->audit->record('attendance.marked', $mark, null, ['status' => $status, 'reason' => $reason], $by);
        if ($status !== 'absent') { // ONE-1: present here means not in another class
            $this->oneClass->comeBack($mark);
            $this->oneClass->leaveOthers($mark, $by);
        }

        return $mark;
    }

    /** ONE-1: a register still open this long after its end time is closed automatically. */
    public const AUTO_CLOSE_AFTER_MINUTES = 30;

    /** Close the register: everyone without a mark is absent. $by null: closed automatically (ONE-1). */
    public function close(AttendanceSession $session, ?User $by): AttendanceSession
    {
        DB::transaction(function () use ($session, $by): void {
            $marked = AttendanceMark::query()->where('session_id', $session->id)->pluck('enrolment_id')->all();
            foreach (self::roll($session)->whereNotIn('id', $marked) as $e) {
                AttendanceMark::query()->create(['session_id' => $session->id, 'enrolment_id' => $e->id, 'status' => 'absent', 'flags' => [], 'source' => 'manual', 'method' => 'manual',
                    'reason' => $by === null ? 'Did not check in (register closed automatically)' : 'Did not check in', 'marked_by' => $by?->id]);
            }
            $session->update(['closed_at' => CarbonImmutable::now(), 'auto_closed' => $by === null]);
        });
        $this->audit->record('attendance.closed', $session, null, ['automatically' => $by === null], $by);

        return $session;
    }

    /**
     * The class list for a register: learners enrolled or active.
     *
     * @return Collection<int, Enrolment>
     */
    public static function roll(AttendanceSession $session): Collection
    {
        return Enrolment::query()->where('cohort_id', $session->cohort_id)->whereIn('status', [Enrolment::ENROLLED, Enrolment::ACTIVE])
            ->with('learner:id,first_names,surname')->get();
    }

    /** @return array<string, mixed> */
    public static function register(AttendanceSession $session): array
    {
        $marks = AttendanceMark::query()->where('session_id', $session->id)->get()->keyBy('enrolment_id');
        $roll = self::roll($session);
        $phones = AttendanceDevice::query()->whereIn('learner_id', $roll->pluck('learner_id'))->whereIn('status', [AttendanceDevice::ACTIVE, AttendanceDevice::PENDING])->get();
        $ends = CarbonImmutable::parse($session->ends_at);
        // PUSH-1: who turned notifications on, and how each was reached for the latest check.
        $notified = PushSubscription::query()->whereIn('learner_id', $roll->pluck('learner_id'))->distinct()->pluck('learner_id')->flip();
        $pings = $session->pings;
        $lastPing = $pings === [] ? null : (string) $pings[array_key_last($pings)]['id'];
        $rows = $roll->map(function (Enrolment $e) use ($marks, $session, $phones, $ends, $notified, $lastPing): array {
            $m = $marks->get($e->id);
            $flags = $m->flags ?? [];
            $missed = PhoneAttendance::missed($session, $m);
            $missed > 0 && $flags[] = 'missed_check';
            $m?->checked_out_at !== null && $m->checked_out_at < $ends->subMinutes(15) && $flags[] = 'left_early';
            $active = $phones->where('learner_id', $e->learner_id)->firstWhere('status', AttendanceDevice::ACTIVE);
            $asked = $phones->where('learner_id', $e->learner_id)->firstWhere('status', AttendanceDevice::PENDING);

            return ['enrolment_id' => $e->id, 'name' => trim($e->learner->first_names.' '.$e->learner->surname),
                'status' => $m->status ?? 'waiting', 'flags' => array_values(array_unique($flags)), 'source' => $m?->source,
                'checked_in_at' => $m?->checked_in_at?->toIso8601String(), 'distance_m' => $m?->distance_m, 'reason' => $m?->reason,
                'mark_id' => $m?->id, 'selfie' => $m?->selfie_path !== null,
                // 5c-4
                'method' => $m?->method, 'checked_out_at' => $m?->checked_out_at?->toIso8601String(), 'missed' => $missed,
                'phone' => $active !== null ? 'active' : ($asked !== null ? 'pending' : null),
                'help' => ClassHelp::open($m), 'help_count' => $m->help_count ?? 0, // HELP-1
                'notifications' => $notified->has($e->learner_id), 'reached' => $lastPing === null ? [] : (($m->reach ?? [])[$lastPing] ?? []),
                'phone_request' => $asked === null ? null : ['id' => $asked->id, 'label' => $asked->label, 'at' => $asked->created_at->toIso8601String(), 'replaces' => $active !== null]];
        })->sortBy('name')->values();
        $ping = PhoneAttendance::openPing($session);
        $attended = $rows->whereIn('status', ['present', 'late'])->count();

        return [
            'id' => $session->id, 'cohort' => ['id' => $session->cohort_id, 'name' => $session->cohort->name], 'title' => $session->title,
            'place' => $session->place, 'starts_at' => $session->starts_at->toIso8601String(), 'ends_at' => $session->ends_at->toIso8601String(),
            'grace_minutes' => $session->grace_minutes, 'closed' => $session->closed_at !== null, 'auto_closed' => (bool) $session->auto_closed, 'closed_at' => $session->closed_at?->toIso8601String(), 'selfie' => self::selfieRequired(null, $session),
            'counts' => ['present' => $rows->where('status', 'present')->count(), 'late' => $rows->where('status', 'late')->count(),
                'absent' => $rows->where('status', 'absent')->count(), 'waiting' => $rows->where('status', 'waiting')->count(),
                'flagged' => $rows->filter(fn ($r) => array_diff($r['flags'], ['offline', 'not_registered']) !== [])->count()],
            'rows' => $rows->all(),
            // 5c-4: headcount against check-ins, the open "I'm still here" check, the facilitator's distance when opening.
            'headcount' => $session->headcount, 'headcount_at' => $session->headcount_at?->toIso8601String(), 'over_headcount' => $session->headcount !== null && $attended > $session->headcount,
            'ping' => $ping === null ? null : ['until' => $ping['until'], 'answered' => $rows->filter(fn ($r) => $marks->get($r['enrolment_id']) !== null && in_array($ping['id'], $marks->get($r['enrolment_id'])->confirmations, true))->count()],
            'still_here_fallback' => StillHereNotices::fallbackOn(Tenant::query()->find($session->tenant_id)), 'notifications_ready' => app(PushSender::class)->configured(),
            'pings' => count($session->pings), 'opener_distance_m' => $session->opener_distance_m, 'opener_located' => isset($session->opened_evidence['lat']),
            'phone_requests' => $rows->filter(fn ($r) => $r['phone_request'] !== null)->count(), 'phones' => $rows->where('phone', AttendanceDevice::ACTIVE)->count(),
        ];
    }

    /** A learner's attendance: closed sessions attended (present or late) out of closed sessions. */
    public static function rate(Enrolment $e): ?int
    {
        $closed = AttendanceSession::query()->where('cohort_id', $e->cohort_id)->whereNotNull('closed_at')->pluck('id');
        if ($closed->isEmpty()) {
            return null;
        }
        $attended = AttendanceMark::query()->where('enrolment_id', $e->id)->whereIn('session_id', $closed)->whereIn('status', ['present', 'late'])->count();

        return (int) round(100 * $attended / $closed->count());
    }

    /** Delete selfies older than each provider's retention period (POPIA: kept only as long as needed). */
    public static function purgeSelfies(): int
    {
        $n = 0;
        $old = collect();
        foreach (DB::table('tenants')->get(['id', 'selfie_days']) as $t) {
            $old = $old->merge(AttendanceMark::query()->where('tenant_id', $t->id)->whereNotNull('selfie_path')
                ->where('created_at', '<', CarbonImmutable::now()->subDays((int) $t->selfie_days))->get(['id', 'selfie_path']));
        }
        foreach ($old as $m) {
            Storage::disk('local')->delete((string) $m->selfie_path);
            AttendanceMark::query()->whereKey($m->id)->update(['selfie_path' => null, 'selfie_bytes' => null]);
            $n++;
        }

        return $n;
    }
}
