<?php

declare(strict_types=1);

namespace App\Assessment;

use App\Audit\AuditLogger;
use App\Learning\LearnerMessages;
use App\Models\AssessmentTask;
use App\Models\Enrolment;
use App\Models\LearnerMessage;
use App\Models\LogbookEntry;
use App\Models\User;
use App\Models\Workplace;
use App\Tenancy\TenantContext;
use App\Workplace\Logbook;
use App\Workplace\MentorConfirmations;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * U7-4c: corrections go back, not only up. The assessor asks the learner for more evidence (a message the learner
 * sees under the bell) or asks the mentor to look at days again (the days reopen and the mentor gets a fresh link).
 * Every send-back carries a reason and is audited.
 */
final class SendBacks
{
    public const DAYS_BACK = 90;

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly LearnerMessages $messages,
        private readonly MentorConfirmations $mentors,
        private readonly TenantContext $context,
    ) {}

    public function toLearner(Enrolment $e, ?AssessmentTask $task, string $need, User $by): LearnerMessage
    {
        $need = trim($need);
        if (mb_strlen($need) < 5) {
            throw ValidationException::withMessages(['note' => 'Say what evidence the learner must add.']);
        }
        $m = $this->messages->send($e, $by, 'More evidence needed'.($task !== null ? ' for '.$task->title : '').': '.mb_substr($need, 0, 1000));
        $this->audit->record('assessments.sent_back', $e, null, ['to' => 'learner', 'task' => $task?->code], $by);

        return $m;
    }

    /**
     * Days the assessor may send back to the mentor: confirmed or queried in the last 90 days.
     *
     * @return list<array<string, mixed>>
     */
    public function days(Enrolment $e): array
    {
        return LogbookEntry::query()->where('enrolment_id', $e->id)->whereIn('status', ['confirmed', 'queried'])
            ->where('day', '>=', now()->subDays(self::DAYS_BACK)->toDateString())->orderByDesc('day')->limit(120)->get()
            ->map(fn (LogbookEntry $x) => Logbook::entryOut($x))->values()->all();
    }

    /**
     * Varad, 31 Dec 2026: workplace days belong to one programme. When this programme has none, say which other
     * programmes of the same learner have confirmed days, so the assessor opens the right one.
     *
     * @return list<string>
     */
    public function elsewhere(Enrolment $e): array
    {
        $others = Enrolment::query()->where('learner_id', $e->learner_id)->whereKeyNot($e->id)->pluck('id');
        if ($others->isEmpty()) {
            return [];
        }
        $with = LogbookEntry::query()->whereIn('enrolment_id', $others)->whereIn('status', ['confirmed', 'queried'])
            ->where('day', '>=', now()->subDays(self::DAYS_BACK)->toDateString())->distinct()->pluck('enrolment_id');

        return Enrolment::query()->whereIn('id', $with)->with('programme')->get()->map(fn (Enrolment $x) => (string) $x->programme->title)->filter()->unique()->values()->all();
    }

    /**
     * Reopen days for the mentor with the assessor's reason; mentors who confirm by link get a fresh one.
     *
     * @param  list<string>  $entryIds
     */
    public function toMentor(Enrolment $e, array $entryIds, string $reason, User $by): int
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 5) {
            throw ValidationException::withMessages(['note' => 'Say what the mentor must check.']);
        }
        $entries = LogbookEntry::query()->where('enrolment_id', $e->id)->whereIn('id', array_slice($entryIds, 0, 60))->whereIn('status', ['confirmed', 'queried'])->get();
        if ($entries->isEmpty()) {
            throw ValidationException::withMessages(['entry_ids' => 'Choose confirmed days to send back.']);
        }
        DB::transaction(function () use ($entries, $reason): void {
            foreach ($entries as $x) {
                // Tasks the mentor had left out come back too, for the mentor to tick again (Varad, 31 Dec 2026).
                $x->update(['status' => 'submitted', 'outcomes' => array_values(array_unique([...$x->outcomes, ...($x->mentor_removed ?? [])])), 'mentor_removed' => null,
                    'confirmed_at' => null, 'confirmed_via' => null, 'confirmed_name' => null, 'mentor_note' => mb_substr('Assessor asks: '.$reason, 0, 300)]);
            }
        });
        $this->audit->record('assessments.sent_back', $e, null, ['to' => 'mentor', 'days' => $entries->count()], $by);
        $tenant = $this->context->tenant();
        if ($tenant !== null) {
            Workplace::query()->whereIn('id', $entries->pluck('workplace_id')->unique()->values()->all())->where('confirm_by', 'link')->get()
                ->each(fn (Workplace $w) => $this->mentors->sendLink($tenant, $w, $by));
        }

        return $entries->count();
    }
}
