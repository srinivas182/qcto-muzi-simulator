<?php

declare(strict_types=1);

namespace App\Assessment;

use App\Audit\AuditLogger;
use App\Models\AssessmentDecision;
use App\Models\Moderation;
use App\Models\Tenant;
use App\Models\TestSitting;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Internal moderation (Sprint 5.4). Judgements are sampled automatically:
 * - every not-yet-competent result (the learner is most affected),
 * - every judgement of an assessor's first NEW_ASSESSOR,
 * - and a share of the rest (the provider's rate, 10% by default), chosen by a hash so it cannot be gamed.
 * Learners may appeal a not-yet-competent result within APPEAL_DAYS. A moderator agrees, or sends the judgement
 * back: a decision is withdrawn (it stops counting as an opportunity), a test goes back for marking.
 * Nobody moderates their own judgement.
 */
final class Moderations
{
    public const NEW_ASSESSOR = 5;

    public const DEFAULT_RATE = 25; // U7-4a: SETAs expect at least a quarter of judgements moderated

    public const APPEAL_DAYS = 14;

    public function __construct(private readonly AuditLogger $audit) {}

    public static function rate(?Tenant $tenant): int
    {
        return max(self::DEFAULT_RATE, min(100, (int) ($tenant?->settings['moderation']['rate'] ?? self::DEFAULT_RATE)));
    }

    public function configure(Tenant $tenant, int $rate, User $actor): int
    {
        $rate = max(self::DEFAULT_RATE, min(100, $rate)); // U7-4a: never below 25%
        $tenant->settings = ['moderation' => ['rate' => $rate]] + $tenant->settings;
        $tenant->save();
        $this->audit->record('moderation.rate_changed', $tenant, null, ['rate' => $rate], $actor);

        return $rate;
    }

    /** Called after every assessor judgement: put it in the sample if a rule says so. */
    public function consider(Tenant $tenant, AssessmentDecision|TestSitting $subject): ?Moderation
    {
        [$type, $assessor, $result] = $subject instanceof AssessmentDecision
            ? ['decision', $subject->assessor_id, $subject->result]
            : ['sitting', $subject->marked_by, $subject->result];
        if ($assessor === null) {
            return null; // marked by the computer alone: nothing to moderate
        }
        $earlier = AssessmentDecision::query()->where('assessor_id', $assessor)->count() + TestSitting::query()->where('marked_by', $assessor)->count();
        $reason = match (true) {
            $result === 'not_yet' => 'not_yet',
            $earlier <= self::NEW_ASSESSOR => 'new_assessor',
            hexdec(substr(hash('sha256', $subject->id), 0, 6)) % 100 < self::rate($tenant) => 'random',
            default => null,
        };

        return $reason === null ? null : Moderation::query()->firstOrCreate(
            ['subject_type' => $type, 'subject_id' => $subject->id, 'reason' => $reason],
            ['enrolment_id' => $subject->enrolment_id, 'assessor_id' => $assessor],
        );
    }

    /** A learner appeals a not-yet-competent result. */
    public function appeal(AssessmentDecision|TestSitting $subject, string $text, User $learner): Moderation
    {
        $type = $subject instanceof AssessmentDecision ? 'decision' : 'sitting';
        $at = $subject instanceof AssessmentDecision ? $subject->created_at : ($subject->marked_at ?? $subject->submitted_at);
        if ($subject->result !== 'not_yet') {
            throw ValidationException::withMessages(['appeal' => 'Only a not-yet-competent result can be appealed.']);
        }
        if ($at === null || $at->lt(now()->subDays(self::APPEAL_DAYS))) {
            throw ValidationException::withMessages(['appeal' => 'Appeals must be made within '.self::APPEAL_DAYS.' days of the result.']);
        }
        if (Moderation::query()->where('subject_type', $type)->where('subject_id', $subject->id)->where('reason', 'appeal')->exists()) {
            throw ValidationException::withMessages(['appeal' => 'You have already appealed this result.']);
        }
        $m = Moderation::query()->create(['subject_type' => $type, 'subject_id' => $subject->id, 'enrolment_id' => $subject->enrolment_id,
            'assessor_id' => $subject instanceof AssessmentDecision ? $subject->assessor_id : $subject->marked_by, 'reason' => 'appeal', 'appeal_text' => mb_substr(trim($text), 0, 1000)]);
        $this->audit->record('moderation.appealed', $m, null, ['subject' => $type], $learner);

        return $m;
    }

    /** The moderator's verdict. Sending back needs a reason, which the assessor (and, for appeals, the learner) sees. */
    public function decide(Moderation $m, string $verdict, ?string $note, User $moderator): Moderation
    {
        if ($m->status !== 'open') {
            throw ValidationException::withMessages(['verdict' => 'This item is already moderated.']);
        }
        if ($m->assessor_id === $moderator->id) {
            throw ValidationException::withMessages(['verdict' => 'You cannot moderate your own judgement.']);
        }
        $note = trim((string) $note);
        if ($verdict === 'sent_back' && $note === '') {
            throw ValidationException::withMessages(['note' => 'Say what the assessor must look at again.']);
        }

        return DB::transaction(function () use ($m, $verdict, $note, $moderator): Moderation {
            if ($verdict === 'sent_back') {
                $this->sendBack($m);
                // Other open items on the same judgement are settled by this one.
                Moderation::query()->where('subject_type', $m->subject_type)->where('subject_id', $m->subject_id)->where('status', 'open')->whereKeyNot($m->id)
                    ->update(['status' => 'sent_back', 'moderator_id' => $moderator->id, 'decided_at' => now(), 'note' => $note]);
            }
            $m->update(['status' => $verdict, 'note' => $note === '' ? null : mb_substr($note, 0, 1000), 'moderator_id' => $moderator->id, 'decided_at' => now()]);
            $this->audit->record('moderation.'.$verdict, $m, null, ['subject' => $m->subject_type, 'reason' => $m->reason], $moderator);

            return $m;
        });
    }

    private function sendBack(Moderation $m): void
    {
        if ($m->subject_type === 'decision') {
            AssessmentDecision::query()->whereKey($m->subject_id)->update(['withdrawn_at' => now()]);

            return;
        }
        $s = TestSitting::query()->findOrFail($m->subject_id);
        $bank = collect((array) ($s->task->content['questions'] ?? []))->keyBy('id');
        $marks = array_filter((array) $s->marks, fn ($v, $qid) => ($bank->get($qid)['type'] ?? null) !== 'short', ARRAY_FILTER_USE_BOTH);
        $s->fill(['status' => 'submitted', 'score' => null, 'result' => null, 'marked_by' => null, 'marked_at' => null, 'marks' => $marks])->save();
    }

    /**
     * Moderation report for a period: per assessor, judgements, how many were moderated and agreed, and appeals.
     *
     * @return array{from: string, to: string, assessors: list<array<string, mixed>>, appeals: array{made: int, upheld: int, sent_back: int, open: int}}
     */
    public function report(Carbon $from, Carbon $to): array
    {
        $decisions = AssessmentDecision::query()->withoutGlobalScope('active')->whereBetween('created_at', [$from, $to])->get(['id', 'assessor_id', 'result']);
        $sittings = TestSitting::query()->whereNotNull('marked_by')->whereBetween('marked_at', [$from, $to])->get(['id', 'marked_by', 'result']);
        $mods = Moderation::query()->whereBetween('created_at', [$from, $to])->get();
        $users = User::query()->whereIn('id', $decisions->pluck('assessor_id')->merge($sittings->pluck('marked_by'))->unique()->all())->pluck('name', 'id');
        $rows = [];
        foreach ($users as $id => $name) {
            $mine = $mods->where('assessor_id', $id)->where('reason', '<>', 'appeal');
            $judged = $decisions->where('assessor_id', $id)->count() + $sittings->where('marked_by', $id)->count();
            $done = $mine->where('status', '<>', 'open');
            $rows[] = ['assessor' => $name, 'judgements' => $judged, 'not_yet' => $decisions->where('assessor_id', $id)->where('result', 'not_yet')->count() + $sittings->where('marked_by', $id)->where('result', 'not_yet')->count(),
                'sampled' => $mine->count(), 'agreed' => $done->where('status', 'agreed')->count(), 'sent_back' => $done->where('status', 'sent_back')->count(), 'open' => $mine->where('status', 'open')->count(),
                'agreement' => $done->count() === 0 ? null : (int) round(100 * $done->where('status', 'agreed')->count() / $done->count())];
        }
        usort($rows, fn ($a, $b) => strcmp((string) $a['assessor'], (string) $b['assessor']));
        $appeals = $mods->where('reason', 'appeal');

        return ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'assessors' => $rows,
            'appeals' => ['made' => $appeals->count(), 'upheld' => $appeals->where('status', 'agreed')->count(), 'sent_back' => $appeals->where('status', 'sent_back')->count(), 'open' => $appeals->where('status', 'open')->count()]];
    }
}
