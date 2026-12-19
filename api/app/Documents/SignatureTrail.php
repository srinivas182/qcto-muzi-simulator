<?php

declare(strict_types=1);

namespace App\Documents;

use App\Apply\Contracts;
use App\Audit\AuditLogger;
use App\Messaging\TextMessages;
use App\Models\Cohort;
use App\Models\Contract;
use App\Models\Enrolment;
use App\Models\InductionRecord;
use App\Models\IssuedDocument;
use App\Models\LogbookEntry;
use App\Models\SignatureReminder;
use App\Models\SignatureRequest;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workplace;
use App\Tenancy\DomainService;
use App\Workplace\MentorConfirmations;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * SF-4e-1: every signature a learner's file needs, who signed, when and how; reminders to whoever still owes one.
 *
 * Items: contract:learner, contract:employer, contract:provider (each contract signer), induction (learner),
 * countersign (academy), statement (workplace mentor), letter (acceptance letter, signed by the academy when issued).
 * States: signed · waiting (someone owes it) · outdated (statement signed before more days were confirmed) ·
 * not_started (nothing to sign yet) · na (does not apply).
 */
final class SignatureTrail
{
    /** Automatic reminders: at most weekly per item, at most this many in all. */
    public const AUTO_MAX = 4;

    public const AUTO_EVERY_DAYS = 7;

    /** Induction not signed this many days after enrolment gets an automatic reminder. */
    public const INDUCTION_AFTER_DAYS = 3;

    /** Confirmed days without the mentor's signature this long get a reminder even before the placement ends. */
    public const STATEMENT_AFTER_DAYS = 14;

    public const ITEMS = ['contract:learner', 'contract:employer', 'contract:provider', 'induction', 'countersign', 'statement', 'letter'];

    /** Wording for the printed trail (the web shows its own translations). */
    public const LABELS = ['contract:learner' => 'Contract: learner', 'contract:employer' => 'Contract: employer', 'contract:provider' => 'Contract: academy',
        'induction' => 'Induction: learner', 'countersign' => 'Induction: academy', 'statement' => 'Statement of Work Experience: mentor', 'letter' => 'Letter of registration and acceptance'];

    public const STATES = ['signed' => 'Signed', 'waiting' => 'Waiting', 'outdated' => 'Out of date', 'not_started' => 'Not started', 'na' => 'Does not apply'];

    public function __construct(
        private readonly Contracts $contracts,
        private readonly MentorConfirmations $mentors,
        private readonly TextMessages $messages,
        private readonly DocumentRegister $register,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @return array{learners: list<array<string, mixed>>, totals: array<string, int>}
     */
    public function for(Cohort $cohort): array
    {
        $enrolments = Enrolment::query()->with('learner')->where('cohort_id', $cohort->id)
            ->whereNotIn('status', [Enrolment::WITHDRAWN, Enrolment::NO_SHOW])->get()
            ->sortBy(fn (Enrolment $e) => mb_strtolower($e->learner->surname.' '.$e->learner->first_names))->values();
        $rows = $this->rows($enrolments);
        $totals = array_fill_keys(array_keys(self::STATES), 0);
        foreach ($rows as $r) {
            foreach ($r['items'] as $i) {
                $totals[$i['state']]++;
            }
        }

        return ['learners' => $rows, 'totals' => $totals];
    }

    /**
     * @param  Collection<int, Enrolment>  $enrolments
     * @return list<array<string, mixed>>
     */
    private function rows(Collection $enrolments): array
    {
        $ids = $enrolments->pluck('id')->all();
        $contracts = Contract::query()->with('requests')->whereIn('enrolment_id', $ids)->where('status', '!=', 'cancelled')->orderBy('created_at')->get()->keyBy('enrolment_id');
        $inductions = InductionRecord::query()->whereIn('enrolment_id', $ids)->get()->keyBy('enrolment_id');
        $workplaces = Workplace::query()->whereIn('enrolment_id', $ids)->orderBy('starts_on')->get()->keyBy('enrolment_id');
        $confirmed = LogbookEntry::query()->whereIn('workplace_id', $workplaces->pluck('id'))->where('status', 'confirmed')
            ->selectRaw('workplace_id, count(*) as n, min(updated_at) as first_at')->groupBy('workplace_id')->get()->keyBy('workplace_id');
        $letters = IssuedDocument::query()->where('kind', AcceptanceLetter::KIND)->where('subject_type', (new Enrolment)->getMorphClass())
            ->whereIn('subject_id', $ids)->orderBy('issued_at')->get()->keyBy('subject_id');
        $reminders = SignatureReminder::query()->whereIn('enrolment_id', $ids)->orderBy('sent_at')->get()->groupBy(fn (SignatureReminder $r) => $r->enrolment_id.'|'.$r->item);

        return $enrolments->map(function (Enrolment $e) use ($contracts, $inductions, $workplaces, $confirmed, $letters, $reminders): array {
            $items = [];
            $contract = $contracts->get($e->id);
            foreach (['learner', 'employer', 'provider'] as $role) {
                $items[] = $this->contractItem($contract, $role);
            }
            $ind = $inductions->get($e->id);
            $items[] = $ind === null
                ? ['key' => 'induction', 'state' => 'waiting', 'who' => $e->learner->fullName(), 'can_remind' => filled($e->learner->phone)]
                : ['key' => 'induction', 'state' => 'signed', 'who' => $e->learner->fullName(), 'name' => $ind->learner_name, 'at' => $ind->learner_signed_at->toIso8601String(), 'via' => 'app'];
            $items[] = match (true) {
                $ind === null => ['key' => 'countersign', 'state' => 'not_started'],
                $ind->staff_signed_at === null => ['key' => 'countersign', 'state' => 'waiting', 'staff_task' => true],
                default => ['key' => 'countersign', 'state' => 'signed', 'name' => $ind->staff_name, 'at' => $ind->staff_signed_at->toIso8601String(), 'via' => 'account'],
            };
            $items[] = $this->statementItem($workplaces->get($e->id), $confirmed);
            $letter = $letters->get($e->id);
            $items[] = $letter === null ? ['key' => 'letter', 'state' => 'not_started', 'staff_task' => true]
                : ['key' => 'letter', 'state' => $letter->withdrawn_at === null ? 'signed' : 'not_started', 'name' => $letter->number, 'at' => $letter->issued_at->toIso8601String(), 'via' => 'issued'];
            foreach ($items as &$item) {
                $sent = $reminders->get($e->id.'|'.$item['key']);
                $item['reminded_at'] = $sent?->last()?->sent_at->toIso8601String();
                $item['reminders'] = $sent?->count() ?? 0;
                $item['can_remind'] = ($item['can_remind'] ?? false) && in_array($item['state'], ['waiting', 'outdated'], true);
            }
            unset($item);

            return ['enrolment_id' => $e->id, 'learner' => $e->learner->fullName(), 'items' => $items,
                'missing' => count(array_filter($items, fn (array $i) => in_array($i['state'], ['waiting', 'outdated'], true)))];
        })->all();
    }

    /** @return array<string, mixed> */
    private function contractItem(?Contract $contract, string $role): array
    {
        $key = 'contract:'.$role;
        /** @var SignatureRequest|null $r */
        $r = $contract?->requests->first(fn (SignatureRequest $x) => $x->role === $role && $x->status !== 'cancelled');
        if ($contract === null) {
            return ['key' => $key, 'state' => 'not_started', 'staff_task' => true];
        }
        if ($r === null) {
            return ['key' => $key, 'state' => 'na'];
        }
        if ($r->status === 'signed' && $r->signed_at !== null) {
            return ['key' => $key, 'state' => 'signed', 'who' => $r->name, 'name' => $r->signed_name, 'at' => $r->signed_at->toIso8601String(),
                'via' => $r->confirmed_by !== null ? 'in_person' : 'link', 'flag' => $r->location_flag];
        }

        return ['key' => $key, 'state' => 'waiting', 'who' => $r->name, 'sent_at' => $r->sent_at?->toIso8601String(), 'can_remind' => true];
    }

    /**
     * @param  Collection<string, LogbookEntry>  $confirmed
     * @return array<string, mixed>
     */
    private function statementItem(?Workplace $w, Collection $confirmed): array
    {
        if ($w === null) {
            return ['key' => 'statement', 'state' => 'na'];
        }
        $days = (int) ($confirmed->get($w->id)?->getAttribute('n') ?? 0);
        $base = ['key' => 'statement', 'who' => $w->mentor_name, 'days' => $days, 'ends_on' => $w->ends_on?->toDateString()];
        if ($days === 0) {
            return [...$base, 'state' => 'not_started'];
        }
        if ($w->mentor_signed_at === null) {
            return [...$base, 'state' => 'waiting', 'can_remind' => true];
        }
        $signed = [...$base, 'name' => $w->mentor_signed_name, 'at' => $w->mentor_signed_at->toIso8601String(), 'via' => $w->mentor_signed_via, 'signed_days' => $w->mentor_signed_days];

        return (int) $w->mentor_signed_days < $days ? [...$signed, 'state' => 'outdated', 'can_remind' => true] : [...$signed, 'state' => 'signed'];
    }

    /** Remind the person who owes this signature now. At most once a day per item. */
    public function remind(Tenant $tenant, Enrolment $e, string $item, ?User $actor, bool $automatic = false): string
    {
        $last = SignatureReminder::query()->where('enrolment_id', $e->id)->where('item', $item)->max('sent_at');
        if (! $automatic && $last !== null && now()->subDay()->lt($last)) {
            throw ValidationException::withMessages(['item' => 'A reminder was already sent today. Try again tomorrow.']);
        }
        $channel = match (true) {
            str_starts_with($item, 'contract:') => $this->remindContract($tenant, $e, substr($item, 9), $actor),
            $item === 'induction' => $this->remindInduction($tenant, $e),
            $item === 'statement' => $this->remindMentor($tenant, $e, $actor),
            default => throw ValidationException::withMessages(['item' => 'This signature has no one to remind.']),
        };
        SignatureReminder::query()->create(['enrolment_id' => $e->id, 'item' => $item, 'channel' => $channel, 'automatic' => $automatic, 'sent_by' => $actor?->id, 'sent_at' => now()]);
        $this->audit->record('signatures.reminded', $e, null, ['item' => $item, 'channel' => $channel, 'automatic' => $automatic], $actor);

        return $channel;
    }

    private function remindContract(Tenant $tenant, Enrolment $e, string $role, ?User $actor): string
    {
        $r = SignatureRequest::query()->where('role', $role)->where('status', 'pending')
            ->whereIn('contract_id', Contract::query()->where('enrolment_id', $e->id)->where('status', '!=', 'cancelled')->select('id'))->latest('created_at')->first();
        if ($r === null) {
            throw ValidationException::withMessages(['item' => 'This person has already signed.']);
        }
        $this->contracts->resend($tenant, $r, $actor);

        return 'link';
    }

    private function remindInduction(Tenant $tenant, Enrolment $e): string
    {
        if (InductionRecord::query()->where('enrolment_id', $e->id)->exists()) {
            throw ValidationException::withMessages(['item' => 'The learner has already signed the induction checklist.']);
        }
        $phone = $e->learner->phone;
        if ($phone === null || $phone === '') {
            throw ValidationException::withMessages(['item' => 'The learner has no phone number to remind.']);
        }
        $url = 'https://'.DomainService::primaryHost($tenant).'/learn/enrolments/'.$e->id.'/induction';

        return $this->messages->send($phone, sprintf('%s: %s, please read and sign your induction checklist: %s', $tenant->name, $e->learner->first_names, $url), 'en');
    }

    private function remindMentor(Tenant $tenant, Enrolment $e, ?User $actor): string
    {
        $w = Workplace::query()->with('enrolment.learner')->where('enrolment_id', $e->id)->orderByDesc('starts_on')->first();
        $item = $w === null ? null : $this->statementItem($w, LogbookEntry::query()->where('workplace_id', $w->id)->where('status', 'confirmed')
            ->selectRaw('workplace_id, count(*) as n')->groupBy('workplace_id')->get()->keyBy('workplace_id'));
        if ($w === null || ! in_array($item['state'] ?? '', ['waiting', 'outdated'], true)) {
            throw ValidationException::withMessages(['item' => 'There is no statement for the mentor to sign yet.']);
        }

        return $this->mentors->sendLink($tenant, $w, $actor, 'statement');
    }

    /**
     * The daily automatic reminders (from projects:remind): weekly per item, at most AUTO_MAX in all.
     *
     * @return int reminders sent
     */
    public function autoRemind(Tenant $tenant): int
    {
        $sent = 0;
        $enrolments = Enrolment::query()->with('learner')->whereIn('status', Enrolment::CURRENT)->get();
        foreach ($enrolments->chunk(200) as $chunk) {
            foreach ($this->rows($chunk->values()) as $row) {
                /** @var Enrolment $e */
                $e = $chunk->firstWhere('id', $row['enrolment_id']);
                foreach ($row['items'] as $i) {
                    if (! $i['can_remind'] || ! $this->dueAutomatically($e, $i)) {
                        continue;
                    }
                    try {
                        $this->remind($tenant, $e, $i['key'], null, true);
                        $sent++;
                    } catch (ValidationException) {
                        // nothing to send for this one
                    }
                }
            }
        }

        return $sent;
    }

    /** @param  array<string, mixed>  $i */
    private function dueAutomatically(Enrolment $e, array $i): bool
    {
        if ($i['reminders'] >= self::AUTO_MAX || ($i['reminded_at'] !== null && now()->subDays(self::AUTO_EVERY_DAYS)->lt($i['reminded_at']))) {
            return false;
        }

        return match (true) {
            $i['key'] === 'induction' => $e->learner->reminders_off_at === null && $e->created_at->lt(now()->subDays(self::INDUCTION_AFTER_DAYS)),
            str_starts_with((string) $i['key'], 'contract:') => isset($i['sent_at']) && now()->subDays(self::AUTO_EVERY_DAYS)->gt($i['sent_at']),
            $i['key'] === 'statement' => ($i['ends_on'] !== null && $i['ends_on'] <= now()->toDateString())
                || LogbookEntry::query()->where('enrolment_id', $e->id)->where('status', 'confirmed')->where('updated_at', '<', now()->subDays(self::STATEMENT_AFTER_DAYS))->exists(),
            default => false,
        };
    }

    /** The printed trail for the verification file, on the letterhead, numbered and QR-checked. */
    public function pdf(Cohort $cohort, Tenant $tenant, User $actor): string
    {
        $cohort->loadMissing(['centre', 'programme']);
        $state = $this->for($cohort);
        $doc = $this->register->reserve($tenant, 'signature_trail', 'Signature trail: '.$cohort->name, $cohort, $cohort->centre_id, $actor);
        $pdf = PdfDocument::render('documents.signature-trail', ['state' => $state, 'cohort' => $cohort, 'labels' => self::LABELS, 'states' => self::STATES,
            'doc' => $doc, 'lh' => Letterhead::for($tenant, $cohort->centre), 'qr' => DocumentRegister::qr(DocumentRegister::checkUrl($tenant, $doc))]);
        $this->register->seal($doc, $pdf, $actor);
        $this->audit->record('signatures.trail_printed', $cohort, null, ['document' => $doc->number], $actor);

        return $pdf;
    }
}
