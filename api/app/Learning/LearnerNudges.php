<?php

declare(strict_types=1);

namespace App\Learning;

use App\Audit\AuditLogger;
use App\Messaging\TextMessages;
use App\Models\Enrolment;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\DomainService;
use Throwable;

/**
 * Gentle reminders for quiet learners (Sprint 4.6b).
 *
 * Daily, inside one provider's context: a learner who is at risk (started, then quiet for 7 days) gets one short
 * message in their own language with a link back to where they left off. At most once a week and at most
 * three times in a row; any activity starts the count again, and after three the facilitator follows up in
 * person. Learners can turn reminders off. Nothing is sent to learners who have finished or withdrawn.
 *
 * Channel: WhatsApp (an approved template) when configured, otherwise SMS, otherwise the log (development).
 * Only the learner's first name, the academy, the programme title and a link are sent.
 */
final class LearnerNudges
{
    public const MAX_IN_A_ROW = 3;

    public const EVERY_DAYS = 7;

    /** Short, warm, and the same meaning in each language. {name} {academy} {programme} {url} */
    public const TEXT = [
        'en' => '{academy}: Hi {name}, your {programme} training is waiting for you. Pick up where you left off: {url} (Turn reminders off in My details.)',
        'zu' => '{academy}: Sawubona {name}, ukuqeqeshwa kwakho kwe-{programme} kusakulindile. Qhubeka lapho ugcine khona: {url} (Vala izikhumbuzo ku-Imininingwane yami.)',
        'xh' => '{academy}: Molo {name}, uqeqesho lwakho lwe-{programme} lusakulindile. Qhubeka apho uyeke khona: {url} (Cima izikhumbuzo kwi-Iinkcukacha zam.)',
        'af' => '{academy}: Hallo {name}, jou {programme}-opleiding wag vir jou. Gaan voort waar jy opgehou het: {url} (Skakel herinneringe af by My besonderhede.)',
    ];

    public function __construct(
        private readonly TextMessages $messages,
        private readonly AuditLogger $audit,
    ) {}

    /** Send today's reminders for one provider. Returns how many were sent. */
    public function run(Tenant $tenant): int
    {
        $sent = 0;
        $due = Enrolment::query()->with(['learner.user', 'programme'])
            ->whereIn('status', [Enrolment::ENROLLED, Enrolment::ACTIVE])->whereNotNull('started_at')
            ->where('reminders_sent', '<', self::MAX_IN_A_ROW)
            ->where(fn ($q) => $q->whereNull('reminded_at')->orWhere('reminded_at', '<', now()->subDays(self::EVERY_DAYS)))
            ->get();
        foreach ($due as $e) {
            if (CohortProgress::atRisk($e) && $this->send($tenant, $e, null)) {
                $sent++;
            }
        }

        return $sent;
    }

    /** Send one reminder now (also used by the facilitator's "Nudge" button). */
    /**
     * Why a nudge cannot go now (Varad, 31 Dec 2026: "Nudge failed" said nothing), or null when it can.
     */
    public static function blocked(Enrolment $e): ?string
    {
        $learner = $e->learner;

        return match (true) {
            $learner->reminders_off_at !== null => 'This learner turned reminders off.',
            $learner->phone === null => 'This learner has no cellphone number to send a reminder to.',
            $e->reminded_at !== null && $e->reminded_at->gt(now()->subDays(self::EVERY_DAYS)) => 'This learner already got a reminder in the last '.self::EVERY_DAYS.' days.',
            default => null,
        };
    }

    public function send(Tenant $tenant, Enrolment $e, ?User $actor): bool
    {
        $learner = $e->learner;
        // Off, no phone, or already reminded this week (a facilitator's Nudge too: the message says so).
        if ($learner->reminders_off_at !== null || $learner->phone === null || ($e->reminded_at !== null && $e->reminded_at->gt(now()->subDays(self::EVERY_DAYS)))) {
            return false;
        }
        $user = $learner->user;
        $locale = $user !== null && in_array($user->locale, ['zu', 'xh', 'af'], true) ? $user->locale : 'en';
        $text = strtr(self::TEXT[$locale], [
            '{academy}' => $tenant->name, '{name}' => strtok($learner->first_names, ' ') ?: $learner->first_names,
            '{programme}' => $e->programme->title, '{url}' => 'https://'.DomainService::primaryHost($tenant).'/learn',
        ]);
        try {
            $channel = $this->messages->send($learner->phone, $text, $locale);
        } catch (Throwable $ex) {
            report($ex);

            return false;
        }
        $e->update(['reminded_at' => now(), 'reminders_sent' => $e->reminders_sent + 1]);
        $this->audit->record('learning.reminder_sent', $e, null, ['channel' => $channel, 'locale' => $locale, 'by' => $actor === null ? 'schedule' : 'facilitator'], $actor);

        return true;
    }
}
