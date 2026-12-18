<?php

declare(strict_types=1);

namespace App\Apply;

use App\Audit\AuditLogger;
use App\Identity\Messaging\SmsChannel;
use App\Identity\OtpService;
use App\Models\Application;
use App\Models\Company;
use App\Models\Interview;
use App\Models\InterviewSlot;
use App\Models\Project;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\DomainService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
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
        $channel = $this->tell($tenant, $application, "{$tenant->name}: you are invited to an interview for {$application->programme->title}. Choose a time here: {$url} (a code will be sent to this phone).");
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
            'booked' => $i->slot !== null ? self::slot($i->slot) : null,
            'slots' => $i->status === 'invited' ? $this->open($i)->map(fn (InterviewSlot $s) => self::slot($s))->values()->all() : [],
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
        $starts = Carbon::parse($data['starts_at']);
        if ($starts->isPast()) {
            throw ValidationException::withMessages(['starts_at' => 'Choose a time in the future.']);
        }

        return InterviewSlot::query()->create(['project_id' => $data['project_id'] ?? null, 'company_id' => $data['company_id'] ?? null, 'starts_at' => $starts,
            'minutes' => (int) ($data['minutes'] ?? 30), 'place' => trim($data['place']), 'capacity' => (int) ($data['capacity'] ?? 1), 'created_by' => $actor->id]);
    }

    public function removeSlot(InterviewSlot $slot): void
    {
        if (Interview::query()->where('slot_id', $slot->id)->where('status', 'booked')->exists()) {
            throw ValidationException::withMessages(['slot' => 'Someone has booked this time. Record their outcome or move them first.']);
        }
        $slot->delete();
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
            $this->tell($tenant, $i->application, "{$tenant->name}: reminder: your interview is tomorrow at {$i->slot->starts_at->format('H:i')}, {$i->slot->place}.");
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
            ->when($i->project_id !== null, fn ($q) => $q->where(fn ($w) => $w->where('project_id', $i->project_id)->orWhereNull('project_id')))
            ->where(fn ($q) => $i->company_id !== null ? $q->where('company_id', $i->company_id) : $q->whereNull('company_id'))
            ->orderBy('starts_at')->limit(60)->get()->filter(fn (InterviewSlot $s) => (int) ($booked[$s->id] ?? 0) < $s->capacity)->values();
    }

    /** @return array{id: string, starts_at: string, minutes: int, place: string} */
    public static function slot(InterviewSlot $s): array
    {
        return ['id' => $s->id, 'starts_at' => $s->starts_at->toIso8601String(), 'minutes' => $s->minutes, 'place' => $s->place];
    }

    private function tell(Tenant $tenant, Application $a, string $text): string
    {
        try {
            if ($this->sms->isConfigured()) {
                $this->sms->sendText($a->phone, $text);

                return 'sms';
            }
            if ($a->email !== null) {
                Mail::raw($text."\n\nDeveloped and Maintained by Mayura Consultancy Services", fn ($m) => $m->to((string) $a->email)->subject("{$tenant->name}: your interview"));

                return 'email';
            }
        } catch (Throwable $e) {
            report($e);
        }

        return 'link';
    }
}
