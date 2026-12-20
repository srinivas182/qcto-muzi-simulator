<?php

declare(strict_types=1);

namespace App\Apply;

use App\Audit\AuditLogger;
use App\Identity\Messaging\SmsChannel;
use App\Identity\OtpService;
use App\Mail\MailBrand;
use App\Models\Application;
use App\Models\Company;
use App\Models\Interview;
use App\Models\InterviewNote;
use App\Models\InterviewSlot;
use App\Models\Project;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\PlatformMessage;
use App\Tenancy\DomainService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * U7-3b (Srini, 18 Dec 2026): invite-only interviews. The link opens only with a one-time code sent to the
 * applicant's own phone, so a forwarded link shows nothing. The applicant books a slot (and answers the project's
 * screening test, if any); the company or the provider records the outcome in one tap.
 */
final class Interviews
{
    public const LINK_DAYS = 30;

    public const SESSION_HOURS = 2;

    public const OUTCOMES = ['appointed', 'reserve', 'declined', 'no_show'];

    public function __construct(
        private readonly OtpService $otp,
        private readonly SmsChannel $sms,
        private readonly AuditLogger $audit,
    ) {}

    /** @return array{interview: Interview, url: string, channel: string} */
    public function invite(Tenant $tenant, Application $application, ?Project $project, ?Company $company, User $actor): array
    {
        if ($application->phone === '') {
            throw ValidationException::withMessages(['application' => 'This applicant has no cell number for the code.']);
        }
        if ($company !== null && ($project === null || ! $project->companies()->where('companies.id', $company->id)->exists())) {
            throw ValidationException::withMessages(['company_id' => 'Choose a company that is part of the project.']);
        }
        $token = Str::random(40);
        $interview = DB::transaction(function () use ($application, $project, $company, $actor, $token): Interview {
            Interview::query()->where('application_id', $application->id)->whereIn('status', ['invited', 'booked'])->update(['status' => 'cancelled']);

            return Interview::query()->create(['application_id' => $application->id, 'project_id' => $project?->id, 'company_id' => $company?->id,
                'token_hash' => hash('sha256', $token), 'status' => 'invited', 'expires_at' => now()->addDays(self::LINK_DAYS), 'invited_by' => $actor->id]);
        });
        $url = 'https://'.DomainService::primaryHost($tenant).'/interview/'.$token;
        $first = trim((string) (preg_split('/\s+/', $application->first_names)[0] ?? ''));
        $channel = $this->tell($tenant, $application, "{$tenant->name}: hi {$first}, you are invited to an interview for {$application->programme->title}. Choose a time here: {$url} (a code will be sent to this phone).",
            new PlatformMessage("{$first}, choose your interview time for {$application->programme->title}", "Hi {$first},",
                ["Thank you for applying to **{$tenant->name}**. We would like to meet you for a short interview for **{$application->programme->title}**.", 'Choose a time that suits you. When you open the link, we send a code to your phone, so only you can open it.'],
                'Choose my interview time', $url, ['The link works for '.self::LINK_DAYS.' days. We look forward to meeting you.']));
        if ($application->status === 'new') {
            $application->update(['status' => 'contacted']);
        }
        $this->audit->record('interview.invited', $interview, null, ['channel' => $channel, 'company' => $company?->id], $actor);

        return ['interview' => $interview, 'url' => $url, 'channel' => $channel];
    }

    public function link(string $token): ?Interview
    {
        if (preg_match('/^[A-Za-z0-9]{40}$/', $token) !== 1) {
            return null;
        }
        $i = Interview::query()->with(['application.programme', 'slot', 'project', 'company'])->where('token_hash', hash('sha256', $token))->first();

        return $i === null || $i->status === 'cancelled' || $i->expires_at->isPast() ? null : $i;
    }

    /** The code goes only to the applicant's own phone. */
    public function sendCode(Interview $i): void
    {
        $this->otp->send($i->application->phone, 'interview:'.$i->id);
    }

    public function verify(Interview $i, string $code): string
    {
        if (! $this->otp->verify($i->application->phone, 'interview:'.$i->id, $code)) {
            throw ValidationException::withMessages(['code' => 'That code is not right, or it has expired. Ask for a new one.']);
        }
        $session = Str::random(48);
        Cache::put('interview-session:'.hash('sha256', $session), $i->id, now()->addHours(self::SESSION_HOURS));
        $i->update(['verified_at' => $i->verified_at ?? now()]);
        $this->audit->record('interview.opened', $i, null, []);

        return $session;
    }

    public function sessionValid(Interview $i, ?string $session): bool
    {
        return $session !== null && $session !== '' && Cache::get('interview-session:'.hash('sha256', $session)) === $i->id;
    }

    /** @return array<string, mixed> what the applicant sees once the code is right */
    public function view(Interview $i): array
    {
        $questions = array_map(fn (array $q) => ['question' => $q['question'], 'options' => $q['options']], $i->project->screening ?? []);

        return [
            'status' => $i->status, 'outcome' => $i->outcome, 'with' => $i->company->name ?? null,
            // OB-5: academy (admission), project (a SETA learnership) or company (a host employer).
            'kind' => $i->company_id !== null ? 'company' : ($i->project_id !== null ? 'project' : 'academy'), 'project' => $i->project?->name,
            'booked' => $i->slot !== null ? self::slot($i->slot) : null,
            // An online meeting link is shown only once the time is booked.
            'slots' => $i->status === 'invited' ? $this->open($i)->map(fn (InterviewSlot $s) => self::slot($s, false))->values()->all() : [],
            'screening' => $i->status === 'invited' && $i->screening === null ? $questions : [],
        ];
    }

    /**
     * Book a slot (once); answers to the screening test are scored and kept for the interviewer.
     *
     * @param  list<int>  $answers
     */
    public function book(Interview $i, string $slotId, array $answers): Interview
    {
        if ($i->status !== 'invited') {
            throw ValidationException::withMessages(['slot_id' => 'This interview is already booked. Ask the provider to change it.']);
        }
        $questions = $i->project->screening ?? [];
        if ($questions !== [] && count($answers) !== count($questions)) {
            throw ValidationException::withMessages(['answers' => 'Answer every question first.']);
        }

        return DB::transaction(function () use ($i, $slotId, $answers, $questions): Interview {
            $slot = $this->open($i)->firstWhere('id', $slotId) ?? throw ValidationException::withMessages(['slot_id' => 'That time is no longer free. Choose another.']);
            InterviewSlot::query()->whereKey($slot->id)->lockForUpdate()->first();
            if (Interview::query()->where('slot_id', $slot->id)->where('status', 'booked')->count() >= $slot->capacity) {
                throw ValidationException::withMessages(['slot_id' => 'That time is no longer free. Choose another.']);
            }
            $score = 0;
            foreach ($questions as $n => $q) {
                $score += (int) (($answers[$n] ?? -1) === (int) $q['answer']);
            }
            $i->update(['slot_id' => $slot->id, 'status' => 'booked', 'booked_at' => now(),
                'screening' => $questions === [] ? null : ['score' => $score, 'of' => count($questions), 'answers' => $answers]]);
            $this->audit->record('interview.booked', $i, null, ['slot' => $slot->id]);

            return $i->refresh();
        });
    }

    public function outcome(Interview $i, string $outcome, ?string $note, User $actor): Interview
    {
        if (! in_array($outcome, self::OUTCOMES, true) || $i->status === 'cancelled') {
            throw ValidationException::withMessages(['outcome' => 'Choose appointed, reserve, declined or did not come.']);
        }
        $i->update(['outcome' => $outcome, 'outcome_note' => $note, 'outcome_by' => $actor->id, 'status' => 'done']);
        $status = ['declined' => 'declined', 'no_show' => 'declined', 'reserve' => 'waitlist'][$outcome] ?? null;
        if ($status !== null && $i->application->status !== 'accepted') {
            $i->application->update(['status' => $status]);
        }
        $this->audit->record('interview.outcome', $i, null, ['outcome' => $outcome], $actor);

        return $i;
    }

    /** @param array{project_id?: string|null, company_id?: string|null, starts_at: string, minutes?: int|null, place: string, capacity?: int|null} $data */
    public function addSlot(array $data, User $actor): InterviewSlot
    {
        // OB-5 fix: a time typed without a zone (the web form's date-time picker) is South African time, not UTC.
        $starts = Carbon::parse($data['starts_at'], (string) config('app.display_timezone'))->utc();
        $place = trim($data['place']);
        if (str_starts_with(strtolower($place), 'http') && ! self::isOnline($place)) {
            throw ValidationException::withMessages(['place' => 'Paste the full meeting link, starting with https://']);
        }
        if ($starts->isPast()) {
            throw ValidationException::withMessages(['starts_at' => 'Choose a time in the future.']);
        }

        return InterviewSlot::query()->create(['project_id' => $data['project_id'] ?? null, 'company_id' => $data['company_id'] ?? null, 'starts_at' => $starts,
            'minutes' => (int) ($data['minutes'] ?? 30), 'place' => $place, 'capacity' => (int) ($data['capacity'] ?? 1), 'created_by' => $actor->id]);
    }

    public function removeSlot(InterviewSlot $slot): void
    {
        if (Interview::query()->where('slot_id', $slot->id)->where('status', 'booked')->exists()) {
            throw ValidationException::withMessages(['slot' => 'Someone has booked this time. Record their outcome or move them first.']);
        }
        $slot->delete();
    }

    /**
     * OB-5: an interviewer's note and 1-5 scores. A company contact's note belongs to their company.
     *
     * @param  array<string, int>|null  $scores
     */
    public function addNote(Interview $i, ?string $body, ?array $scores, User $actor, ?string $companyId = null): InterviewNote
    {
        $body = $body !== null && trim($body) !== '' ? trim($body) : null;
        $scores = $scores !== null ? array_intersect_key(array_map('intval', $scores), array_flip(InterviewNote::CRITERIA)) : null;
        if ($body === null && ($scores === null || $scores === [])) {
            throw ValidationException::withMessages(['body' => 'Write a note or give at least one score.']);
        }
        $note = InterviewNote::query()->create(['interview_id' => $i->id, 'author_id' => $actor->id, 'company_id' => $companyId,
            'body' => $body, 'scores' => $scores === [] ? null : $scores]);
        $this->audit->record('interview.note_added', $i, null, ['note' => $note->id], $actor);

        return $note;
    }

    /** OB-5: the academy shares (or stops sharing) one of its own notes with the interviewing company. */
    public function shareNote(InterviewNote $note, bool $shared, User $actor): InterviewNote
    {
        if ($note->company_id !== null) {
            throw ValidationException::withMessages(['note' => 'This note was written by the company. It already sees it.']);
        }
        $note->update(['shared_with_company' => $shared]);
        $this->audit->record($shared ? 'interview.note_shared' : 'interview.note_unshared', $note, null, [], $actor);

        return $note;
    }

    /**
     * OB-5: the notes a viewer may see. The academy sees all; a company sees its own and the academy's shared ones.
     *
     * @return list<array{id: string, by: string|null, company: string|null, body: string|null, scores: array<string, int>|null, shared: bool, mine: bool, at: string}>
     */
    public static function notes(Interview $i, ?string $companyId, ?string $viewerId = null): array
    {
        return $i->notes->filter(fn (InterviewNote $n) => $companyId === null || $n->company_id === $companyId || ($n->company_id === null && $n->shared_with_company))
            ->map(fn (InterviewNote $n) => ['id' => $n->id, 'by' => $n->author?->name, 'company' => $n->company?->name, 'body' => $n->body, 'scores' => $n->scores,
                'shared' => $n->shared_with_company, 'mine' => $n->author_id !== null && $n->author_id === $viewerId, 'at' => $n->created_at->toIso8601String()])->values()->all();
    }

    /** @param list<array{scores: array<string, int>|null}> $notes the average of every score given, out of 5 */
    public static function average(array $notes): ?float
    {
        $all = array_merge(...array_map(fn (array $n) => array_values($n['scores'] ?? []), $notes));

        return $all === [] ? null : round(array_sum($all) / count($all), 1);
    }

    /** Reminders the day before (SMS when set up, otherwise email). */
    public function remind(Tenant $tenant): int
    {
        $sent = 0;
        $due = Interview::query()->with(['slot', 'application'])->where('status', 'booked')->whereNull('reminded_at')
            ->whereHas('slot', fn ($q) => $q->whereDate('starts_at', today()->addDay()))->get();
        foreach ($due as $i) {
            if ($i->slot === null) {
                continue;
            }
            $first = trim((string) (preg_split('/\s+/', $i->application->first_names)[0] ?? ''));
            $when = $i->slot->starts_at->copy()->tz(config('app.display_timezone'));
            $this->tell($tenant, $i->application, "{$tenant->name}: hi {$first}, a reminder: your interview is tomorrow at {$when->format('H:i')}, {$i->slot->place}.",
                new PlatformMessage("Reminder: your interview tomorrow at {$when->format('H:i')}", "Hi {$first},",
                    ["This is a reminder of your interview with **{$tenant->name}** tomorrow, **{$when->format('l j F')} at {$when->format('H:i')}** ({$i->slot->minutes} minutes).",
                        self::isOnline($i->slot->place) ? 'It is online. Join with the button below a few minutes early, from a quiet place with good signal.' : "Where: **{$i->slot->place}**",
                        'Have your ID with you. If you cannot come, please let us know as soon as you can.'],
                    self::isOnline($i->slot->place) ? 'Join the interview' : null, self::isOnline($i->slot->place) ? $i->slot->place : null));
            $i->update(['reminded_at' => now()]);
            $sent++;
        }

        return $sent;
    }

    /** @return Collection<int, InterviewSlot> free future slots for this interview's interviewer */
    private function open(Interview $i): Collection
    {
        $booked = Interview::query()->where('status', 'booked')->whereNotNull('slot_id')->selectRaw('slot_id, count(*) as n')->groupBy('slot_id')->pluck('n', 'slot_id');

        return InterviewSlot::query()->where('starts_at', '>', now())
            // OB-5: an academy (admission) interview sees only the academy's own times, never a project's.
            ->where(fn ($w) => $i->project_id !== null ? $w->where('project_id', $i->project_id)->orWhereNull('project_id') : $w->whereNull('project_id'))
            ->where(fn ($q) => $i->company_id !== null ? $q->where('company_id', $i->company_id) : $q->whereNull('company_id'))
            ->orderBy('starts_at')->limit(60)->get()->filter(fn (InterviewSlot $s) => (int) ($booked[$s->id] ?? 0) < $s->capacity)->values();
    }

    /**
     * OB-5: a time is in person (an address) or online (a Meet, Teams or Zoom link). Before booking, the applicant sees
     * "Online" but not the link.
     *
     * @return array{id: string, starts_at: string, minutes: int, place: string, online: bool}
     */
    public static function slot(InterviewSlot $s, bool $reveal = true): array
    {
        $online = self::isOnline($s->place);

        return ['id' => $s->id, 'starts_at' => $s->starts_at->toIso8601String(), 'minutes' => $s->minutes,
            'place' => $online && ! $reveal ? '' : $s->place, 'online' => $online];
    }

    public static function isOnline(string $place): bool
    {
        return (bool) preg_match('#^https://\S+$#i', trim($place));
    }

    private function tell(Tenant $tenant, Application $a, string $text, PlatformMessage $email): string
    {
        try {
            if ($this->sms->isConfigured()) {
                $this->sms->sendText($a->phone, $text);

                return 'sms';
            }
            if ($a->email !== null) {
                MailBrand::as($tenant, fn () => Notification::route('mail', (string) $a->email)->notify($email)); // OB-5: branded and personal

                return 'email';
            }
        } catch (Throwable $e) {
            report($e);
        }

        return 'link';
    }
}
