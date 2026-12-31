<?php

declare(strict_types=1);

namespace App\Workplace;

use App\Audit\AuditLogger;
use App\Billing\UsageMeter;
use App\Identity\OtpService;
use App\Learning\LearnerNotices;
use App\Messaging\TextMessages;
use App\Models\Enrolment;
use App\Models\LogbookEntry;
use App\Models\MentorLink;
use App\Models\Outcome;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workplace;
use App\Notifications\EmailCode;
use App\Notifications\MentorLinkMail;
use App\Tenancy\DomainService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Workplace mentors confirm a learner's days (Sprint 5.3b), in one of two ways the provider chooses:
 * - link: a WhatsApp/SMS link plus a one-time code to the mentor's phone (no account, no password);
 * - account: a mentor account, signed in as usual.
 * Either way the mentor confirms or queries each submitted day, and every decision is audited.
 */
final class MentorConfirmations
{
    public const LINK_DAYS = 30;

    public const SESSION_HOURS = 12;

    public function __construct(
        private readonly TextMessages $messages,
        private readonly OtpService $otp,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Make a new link (stopping any earlier one) and send it to the mentor. Returns the channel used.
     * SF-4e-1: $purpose 'statement' asks the mentor to sign the Statement of Work Experience.
     */
    public function sendLink(Tenant $tenant, Workplace $w, ?User $actor, string $purpose = 'days'): string
    {
        $token = Str::random(40);
        MentorLink::query()->where('workplace_id', $w->id)->whereNull('revoked_at')->update(['revoked_at' => now()]);
        $link = MentorLink::query()->create(['workplace_id' => $w->id, 'token_hash' => hash('sha256', $token), 'expires_at' => now()->addDays(self::LINK_DAYS), 'created_by' => $actor?->id]);
        $learner = $w->enrolment->learner;
        $ask = $purpose === 'statement' ? 'please sign the Statement of Work Experience of' : 'please confirm the workplace days of';
        $url = 'https://'.DomainService::primaryHost($tenant).'/m/'.$token;
        $text = sprintf('%s: %s %s at %s. Open %s — a code will be sent to this phone.', $tenant->name, $ask, $learner->first_names, $w->employer, $url);
        $channel = $this->messages->send($w->mentor_phone, $text, 'en');
        if (filled($w->mentor_email)) { // MENTOR-1: the same link by email
            Notification::route('mail', (string) $w->mentor_email)->notify(new MentorLinkMail($tenant->name, $ask, (string) $learner->first_names, $w->employer, $url));
            $channel .= '+email';
        }
        $link->update(['channel' => $channel]);
        $this->audit->record('workplace.mentor_link_sent', $w, null, ['channel' => $channel, 'purpose' => $purpose], $actor);

        return $channel;
    }

    /**
     * U7-4b: days waiting more than a week get the mentor a fresh link (once a week per workplace).
     *
     * @return int links sent
     */
    public function nudgeOverdue(Tenant $tenant): int
    {
        $sent = 0;
        $waiting = LogbookEntry::query()->where('status', 'submitted')->where('created_at', '<', now()->subDays(7))->distinct()->pluck('workplace_id');
        foreach (Workplace::query()->with('enrolment.learner')->whereIn('id', $waiting)->get() as $w) {
            if ($w->confirm_by !== 'link' || MentorLink::query()->where('workplace_id', $w->id)->where('created_at', '>', now()->subDays(7))->exists()) {
                continue;
            }
            $this->sendLink($tenant, $w, null);
            $sent++;
        }

        return $sent;
    }

    public function link(string $token): ?MentorLink
    {
        if (preg_match('/^[A-Za-z0-9]{40}$/', $token) !== 1) {
            return null;
        }
        $link = MentorLink::query()->with('workplace.enrolment.learner')->where('token_hash', hash('sha256', $token))->first();

        return $link === null || $link->revoked_at !== null || $link->expires_at->isPast() ? null : $link;
    }

    /** Send the one-time code to the mentor's phone, and (MENTOR-1) their email: never to anyone else. */
    public function sendCode(MentorLink $link): string
    {
        $w = $link->workplace;
        if (blank($w->mentor_email)) {
            return $this->otp->send($w->mentor_phone, 'mentor:'.$link->workplace_id);
        }
        $minutes = (int) config('identity.otp.ttl_minutes');

        return $this->otp->send($w->mentor_phone, 'mentor:'.$link->workplace_id, function (string $code) use ($w, $minutes): void {
            Notification::route('mail', (string) $w->mentor_email)->notify(new EmailCode($code, $minutes));
            $channel = $this->messages->send($w->mentor_phone, "{$code} is your code to confirm workplace days. It expires in {$minutes} minutes.", 'en');
            app(UsageMeter::class)->record($channel, 'code');
        }) === 'test' ? 'test' : 'phone+email';
    }

    /** Check the code; returns a short-lived session for this link only. */
    public function verify(MentorLink $link, string $code): string
    {
        if (! $this->otp->verify($link->workplace->mentor_phone, 'mentor:'.$link->workplace_id, $code)) {
            throw ValidationException::withMessages(['code' => 'That code is not right, or it has expired. Ask for a new one.']);
        }
        $session = Str::random(48);
        Cache::put('mentor-session:'.hash('sha256', $session), $link->id, now()->addHours(self::SESSION_HOURS));
        $link->update(['last_used_at' => now()]);

        return $session;
    }

    public function sessionValid(MentorLink $link, ?string $session): bool
    {
        return $session !== null && $session !== '' && Cache::get('mentor-session:'.hash('sha256', $session)) === $link->id;
    }

    /**
     * Confirm or query days of the mentor's workplaces.
     *
     * @param  list<string>  $workplaceIds  the workplaces this mentor may confirm
     *                                      Varad, 30 Dec 2026: a confirm may list only the tasks the mentor saw ("outcomes"); the others come off the day,
     *                                      and the learner hears about it (the bell), as they do when the mentor asks about a day.
     * @param  list<array{id: string, action: string, note?: string|null, outcomes?: list<string>|null}>  $decisions
     * @return array{confirmed: int, queried: int}
     */
    public function decide(array $workplaceIds, array $decisions, string $via, string $name, ?User $actor): array
    {
        $done = ['confirmed' => 0, 'queried' => 0];
        DB::transaction(function () use ($workplaceIds, $decisions, $via, $name, $actor, &$done): void {
            foreach (array_slice($decisions, 0, 100) as $d) {
                $entry = LogbookEntry::query()->whereKey($d['id'])->whereIn('workplace_id', $workplaceIds)->where('status', 'submitted')->lockForUpdate()->first();
                if ($entry === null) {
                    continue; // not this mentor's, or already decided
                }
                $note = trim((string) ($d['note'] ?? ''));
                if ($d['action'] === 'query' && $note === '') {
                    throw ValidationException::withMessages(['note' => 'Say what is wrong so the learner can fix it.']);
                }
                $sent = $entry->outcomes;
                $kept = $sent;
                if ($d['action'] === 'confirm' && isset($d['outcomes'])) {
                    $kept = array_values(array_intersect($sent, $d['outcomes']));
                    if ($kept === []) {
                        throw ValidationException::withMessages(['outcomes' => 'Tick at least one task you saw, or ask about the day.']);
                    }
                }
                $removed = array_values(array_diff($sent, $kept));
                if ($removed !== [] && $note === '') {
                    $note = count($removed) === 1 ? 'Confirmed without 1 task I did not see.' : 'Confirmed without '.count($removed).' tasks I did not see.';
                }
                $entry->update($d['action'] === 'confirm'
                    ? ['status' => 'confirmed', 'outcomes' => $kept, 'mentor_removed' => $removed === [] ? null : $removed, 'confirmed_at' => now(), 'confirmed_via' => $via, 'confirmed_name' => mb_substr($name, 0, 80), 'mentor_note' => $note === '' ? null : mb_substr($note, 0, 300)]
                    : ['status' => 'queried', 'mentor_note' => mb_substr($note, 0, 300)]);
                $this->audit->record($d['action'] === 'confirm' ? 'workplace.day_confirmed' : 'workplace.day_queried', $entry, null,
                    ['day' => $entry->day->toDateString(), 'via' => $via, 'mentor' => $name] + ($removed !== [] ? ['tasks_not_confirmed' => $removed] : []), $actor);
                $done[$d['action'] === 'confirm' ? 'confirmed' : 'queried']++;
                if ($d['action'] === 'query' || $removed !== []) {
                    $enrolment = Enrolment::query()->with('learner.user')->find($entry->enrolment_id);
                    if ($enrolment !== null) {
                        LearnerNotices::bell($enrolment, $d['action'] === 'query' ? 'workplace_queried' : 'workplace_part_confirmed', $actor,
                            ['day' => $entry->day->format('j M'), 'note' => mb_substr($note, 0, 120)]);
                    }
                }
            }
        });

        return $done;
    }

    /**
     * SF-4b: placements whose Statement of Work Experience the mentor can sign (at least one confirmed day).
     *
     * @param  list<string>  $workplaceIds
     * @return list<array<string, mixed>>
     */
    public static function statements(array $workplaceIds): array
    {
        return Workplace::query()->with('enrolment.learner')->whereIn('id', $workplaceIds)->get()->map(function (Workplace $w): ?array {
            $confirmed = LogbookEntry::query()->where('workplace_id', $w->id)->where('status', 'confirmed');
            $days = (clone $confirmed)->count();

            return $days === 0 ? null : ['workplace_id' => $w->id, 'learner' => $w->enrolment->learner->fullName(), 'employer' => $w->employer,
                'confirmed_days' => $days, 'confirmed_hours' => (float) (clone $confirmed)->sum('hours'),
                'signed_at' => $w->mentor_signed_at?->toIso8601String(), 'signed_days' => $w->mentor_signed_days, 'sign_as' => $w->mentor_name];
        })->filter()->values()->all();
    }

    /** SF-4b: the mentor signs the statement by typing their name; it covers the days confirmed so far. */
    /** @param array<string, mixed>|null $evidence 5c-S: the signing record */
    public function signStatement(Workplace $w, string $name, string $via, ?User $actor, ?array $evidence = null): void
    {
        $name = trim(preg_replace('/\s+/', ' ', $name) ?? '');
        if (mb_strlen($name) < 3) {
            throw ValidationException::withMessages(['name' => 'Type your full name to sign.']);
        }
        // Varad, 30 Dec 2026: the mentor signs with their own name, as the academy has it (or their account name).
        $own = array_filter([self::sameName($w->mentor_name), self::sameName($actor?->name)]);
        if ($own !== [] && ! in_array(self::sameName($name), $own, true)) {
            throw ValidationException::withMessages(['name' => sprintf('Sign with your own name as the academy has it: %s. If that is wrong, ask the academy to correct it.', $w->mentor_name)]);
        }
        $days = LogbookEntry::query()->where('workplace_id', $w->id)->where('status', 'confirmed')->count();
        if ($days === 0) {
            throw ValidationException::withMessages(['name' => 'Confirm at least one day before you sign the statement.']);
        }
        $w->fill(['mentor_signed_name' => mb_substr($name, 0, 160), 'mentor_signed_at' => now(), 'mentor_signed_via' => $via, 'mentor_signed_days' => $days, 'mentor_evidence' => $evidence])->save();
        $this->audit->record('workplace.statement_signed_by_mentor', $w, null, ['days' => $days, 'via' => $via, 'mentor' => $name], $actor);
    }

    /** A name for comparing: lower case, single spaces, no dots or commas. */
    private static function sameName(?string $name): string
    {
        return trim((string) preg_replace('/\s+/', ' ', mb_strtolower(str_replace(['.', ','], ' ', (string) $name))));
    }

    /**
     * What the mentor sees: days waiting, and the last confirmed ones.
     *
     * @param  list<string>  $workplaceIds
     * @return list<array<string, mixed>>
     */
    public static function days(array $workplaceIds): array
    {
        $places = Workplace::query()->with('enrolment.learner')->whereIn('id', $workplaceIds)->get()->keyBy('id');
        $labels = Outcome::query()->whereIn('programme_version_id', $places->map(fn (Workplace $w) => $w->enrolment->programme_version_id)->unique()->values()->all())
            ->get(['code', 'statement', 'plain_words'])->mapWithKeys(fn (Outcome $o) => [$o->code => (string) ($o->plain_words ?: $o->statement)]);

        return LogbookEntry::query()->whereIn('workplace_id', $workplaceIds)
            ->where(fn ($q) => $q->where('status', 'submitted')->orWhere('confirmed_at', '>', now()->subDays(14)))
            ->orderBy('day')->limit(200)->get()
            ->map(fn (LogbookEntry $x) => Logbook::entryOut($x) + ['learner' => $places[$x->workplace_id]->enrolment->learner->fullName(), 'employer' => $places[$x->workplace_id]->employer,
                'outcome_labels' => array_values(array_filter(array_map(fn (string $c) => $labels->get($c), $x->outcomes))),
                // Varad, 30 Dec 2026: the mentor can confirm only the tasks they saw.
                'outcome_items' => array_map(fn (string $c) => ['code' => $c, 'label' => (string) ($labels->get($c) ?? $c)], $x->outcomes)])
            ->values()->all();
    }
}
