<?php

declare(strict_types=1);

namespace App\Attendance;

use App\Audit\AuditLogger;
use App\Messaging\TextMessages;
use App\Models\AttendanceDevice;
use App\Models\AttendanceMark;
use App\Models\AttendanceSession;
use App\Models\Learner;
use App\Models\PushSubscription;
use App\Models\Tenant;
use App\Models\User;
use App\Notify\PushAddress;
use App\Notify\PushSender;
use App\Tenancy\DomainService;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * PUSH-1 (Srini, 28 Dec 2026): the facilitator's "Are you still here?" reaches learners who closed the page.
 *  1. Web push (no app) to every browser the learner turned notifications on in;
 *  2. after a minute, for learners who have not answered, WhatsApp or SMS, if the academy turned that on (it costs);
 *  3. how each learner was reached is kept on the mark, for the register.
 * The notification holds no personal details (no name, no class).
 */
final class StillHereNotices
{
    public const FALLBACK_SECONDS = 60;

    /** Without any personal details: it shows on a lock screen. */
    private const TEXT = [
        'en' => ['Are you still here?', 'Your facilitator asks: are you still here? Tap to answer.'],
        'af' => ['Is jy nog hier?', 'Jou fasiliteerder vra: is jy nog hier? Tik om te antwoord.'],
        'zu' => ['Usekhona yini?', 'Umqondisi wakho uyabuza: usekhona yini? Thepha ukuze uphendule.'],
        'xh' => ['Usekhona na?', 'Umququzeleli wakho uyabuza: usekhona na? Cofa ukuze uphendule.'],
    ];

    private const SMS = [
        'en' => '{academy}: your facilitator asks: are you still here? Answer within 2 minutes: {url}',
        'af' => '{academy}: jou fasiliteerder vra: is jy nog hier? Antwoord binne 2 minute: {url}',
        'zu' => '{academy}: umqondisi wakho uyabuza: usekhona yini? Phendula emizuzwini emi-2: {url}',
        'xh' => '{academy}: umququzeleli wakho uyabuza: usekhona na? Phendula kwimizuzu emi-2: {url}',
    ];

    public function __construct(private readonly PushSender $push, private readonly TextMessages $texts, private readonly AuditLogger $audit) {}

    /** May this academy send WhatsApp or SMS to learners who did not answer? (Off by default: each message costs.) */
    public static function fallbackOn(?Tenant $tenant): bool
    {
        return (bool) ($tenant?->settings['attendance']['still_here_fallback'] ?? false);
    }

    public function setFallback(Tenant $tenant, bool $on, User $by): void
    {
        $settings = (array) $tenant->settings;
        $settings['attendance'] = ['still_here_fallback' => $on] + (array) ($settings['attendance'] ?? []);
        $tenant->forceFill(['settings' => $settings])->save();
        $this->audit->record('attendance.still_here_fallback', $tenant, null, ['on' => $on], $by);
    }

    /**
     * Turn notifications on for this browser (consent): a new address replaces nothing else the learner has.
     *
     * @param  array{endpoint: string, keys: array{p256dh: string, auth: string}}  $sub
     */
    public function subscribe(Learner $learner, array $sub, ?User $user = null, ?AttendanceDevice $device = null): PushSubscription
    {
        if (! PushAddress::allowed($sub['endpoint'])) {
            throw ValidationException::withMessages(['endpoint' => 'This browser\'s notification service is not supported.']);
        }
        $row = PushSubscription::query()->updateOrCreate(['endpoint_hash' => hash('sha256', $sub['endpoint'])], [
            'learner_id' => $learner->id, 'user_id' => $user?->id, 'device_id' => $device?->id,
            'endpoint' => $sub['endpoint'], 'p256dh' => $sub['keys']['p256dh'], 'auth' => $sub['keys']['auth'],
        ]);
        $this->audit->record('push.subscribed', $learner, null, ['from' => $device !== null ? 'check-in phone' : 'signed in'], $user);

        return $row;
    }

    /** Turn notifications off for this browser: the address is deleted. */
    public function unsubscribe(Learner $learner, string $endpoint): void
    {
        PushSubscription::query()->where('learner_id', $learner->id)->where('endpoint_hash', hash('sha256', $endpoint))->delete();
    }

    public static function on(Learner $learner, string $endpoint): bool
    {
        return PushSubscription::query()->where('learner_id', $learner->id)->where('endpoint_hash', hash('sha256', $endpoint))->exists();
    }

    /** Step 1: notify everyone checked in, not out, who has not answered this check yet. */
    public function notify(AttendanceSession $session, string $pingId): int
    {
        $sent = 0;
        foreach ($this->waiting($session, $pingId) as [$mark, $learner]) {
            $locale = self::locale($learner);
            $url = $this->answerUrl($session, $mark);
            $reached = false;
            foreach (PushSubscription::query()->where('learner_id', $learner->id)->get() as $sub) {
                $result = $this->push->send($sub, [
                    'title' => self::TEXT[$locale][0], 'body' => self::TEXT[$locale][1], 'url' => $url, 'tag' => 'still-here-'.$pingId,
                ]);
                if ($result === 'expired') {
                    $sub->delete(); // the browser says this address has ended

                    continue;
                }
                if ($result === 'sent') {
                    $sub->forceFill(['last_sent_at' => now()])->save();
                    $reached = true;
                }
            }
            if ($reached) {
                $this->reached($mark, $pingId, 'push');
                $sent++;
            }
        }

        return $sent;
    }

    /** Step 2, a minute later: WhatsApp or SMS to those who still have not answered (if the academy turned it on). */
    public function fallback(AttendanceSession $session, string $pingId): int
    {
        $tenant = Tenant::query()->find($session->tenant_id);
        if (! self::fallbackOn($tenant) || (PhoneAttendance::openPing($session)['id'] ?? null) !== $pingId) {
            return 0;
        }
        $sent = 0;
        foreach ($this->waiting($session, $pingId) as [$mark, $learner]) {
            if ($learner->phone === null || $learner->phone === '') {
                continue;
            }
            $locale = self::locale($learner);
            try {
                $channel = $this->texts->send($learner->phone, strtr(self::SMS[$locale], ['{academy}' => (string) $tenant?->name, '{url}' => $this->answerUrl($session, $mark)]), $locale);
            } catch (Throwable $e) {
                report($e);

                continue;
            }
            if (in_array($channel, ['whatsapp', 'sms'], true)) {
                $this->reached($mark, $pingId, $channel);
                $sent++;
            }
        }

        return $sent;
    }

    /** @return list<array{0: AttendanceMark, 1: Learner}> */
    private function waiting(AttendanceSession $session, string $pingId): array
    {
        if ($session->closed_at !== null) {
            return [];
        }
        $out = [];
        $marks = AttendanceMark::query()->where('session_id', $session->id)->whereNotNull('checked_in_at')->whereNull('checked_out_at')
            ->whereIn('status', ['present', 'late'])->with('enrolment.learner')->get();
        foreach ($marks as $mark) {
            if (! in_array($pingId, $mark->confirmations ?? [], true)) {
                $out[] = [$mark, $mark->enrolment->learner];
            }
        }

        return $out;
    }

    private function reached(AttendanceMark $mark, string $pingId, string $how): void
    {
        $reach = $mark->reach ?? [];
        $reach[$pingId] = array_values(array_unique([...($reach[$pingId] ?? []), $how]));
        $mark->forceFill(['reach' => $reach])->save();
    }

    /** The phone that checked in with its key answers on the check-in page; everyone else on Home. */
    private function answerUrl(AttendanceSession $session, AttendanceMark $mark): string
    {
        $tenant = Tenant::query()->find($session->tenant_id);
        $base = 'https://'.($tenant !== null ? DomainService::primaryHost($tenant) : (string) parse_url((string) config('app.url'), PHP_URL_HOST));

        return $mark->method === 'phone' ? $base.'/attend?s='.$session->id : $base.'/learn';
    }

    /** @return 'en'|'af'|'zu'|'xh' */
    private static function locale(Learner $learner): string
    {
        $l = $learner->user?->locale;

        return in_array($l, ['af', 'zu', 'xh'], true) ? $l : 'en';
    }
}
