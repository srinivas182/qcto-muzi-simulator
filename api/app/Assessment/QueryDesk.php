<?php

declare(strict_types=1);

namespace App\Assessment;

use App\Ai\Claude;
use App\Audit\AuditLogger;
use App\Models\AssessmentDecision;
use App\Models\Enrolment;
use App\Models\LogbookEntry;
use App\Models\User;
use App\Models\Workplace;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * U7-4c: the AI query desk. An assessor or moderator asks about one learner's evidence (decisions, feedback,
 * checklist notes, logbook days). Before anything leaves the platform, the learner's and mentors' names, the
 * employer, ID numbers, phone numbers and email addresses are replaced. The AI explains and points to gaps; it is
 * told never to decide or recommend a result, and the answer is shown as help, not as a judgement.
 */
final class QueryDesk
{
    private const SYSTEM = 'You help an assessor or moderator of a South African QCTO occupational programme read one learner\'s evidence. '
        .'Explain what the evidence shows, point to gaps or inconsistencies, and say which piece of evidence you rely on. '
        .'Never decide or recommend competent or not yet competent: that judgement belongs to the assessor. '
        .'People and places were replaced with placeholders such as [LEARNER] and [MENTOR]; do not guess who they are. '
        .'Reply as {"answer": "plain words, at most 150 words", "points": ["short evidence references"]}.';

    public function __construct(private readonly Claude $ai, private readonly AuditLogger $audit) {}

    /** @return array{answer: string, points: list<string>, replaced: int} */
    public function ask(Enrolment $e, string $question, User $by): array
    {
        if (! $this->ai->configured()) {
            throw ValidationException::withMessages(['question' => 'The AI desk is not set up yet. HQ adds the AI key in Integrations.']);
        }
        $e->loadMissing('learner');
        $places = Workplace::query()->where('enrolment_id', $e->id)->get(['employer', 'mentor_name']);
        $terms = ['[LEARNER]' => [$e->learner->fullName(), $e->learner->first_names, $e->learner->surname, ...explode(' ', $e->learner->first_names)]];
        foreach ($places as $w) {
            $terms['[MENTOR]'] = [...($terms['[MENTOR]'] ?? []), (string) $w->mentor_name, ...explode(' ', (string) $w->mentor_name)];
            $terms['[WORKPLACE]'] = [...($terms['[WORKPLACE]'] ?? []), (string) $w->employer];
        }
        $redactor = new Redactor($terms);

        $evidence = $redactor->clean((string) json_encode(['decisions' => $this->decisions($e), 'logbook' => $this->logbook($e)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $asked = $redactor->clean(mb_substr(trim($question), 0, 500));
        try {
            $out = $this->ai->json(self::SYSTEM, "Evidence (JSON):\n{$evidence}\n\nQuestion: {$asked}", 1200);
        } catch (RuntimeException $ex) {
            throw ValidationException::withMessages(['question' => $ex->getMessage()]);
        }
        $this->audit->record('assessments.ai_query', $e, null, ['replaced' => $redactor->count()], $by); // never the question or the answer

        return [
            'answer' => mb_substr(trim((string) ($out['answer'] ?? '')), 0, 2000),
            'points' => array_values(array_map(fn ($p) => mb_substr((string) $p, 0, 200), array_slice(array_filter((array) ($out['points'] ?? []), 'is_string'), 0, 8))),
            'replaced' => $redactor->count(),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function decisions(Enrolment $e): array
    {
        return AssessmentDecision::query()->with('task')->where('enrolment_id', $e->id)->orderBy('created_at')->limit(40)->get()
            ->map(fn (AssessmentDecision $d) => ['task' => $d->task->title, 'round' => $d->round, 'result' => $d->result, 'feedback' => $d->feedback,
                'checklist' => $d->observation, 'on' => $d->created_at->toDateString()])->values()->all();
    }

    /** @return list<array<string, mixed>> */
    private function logbook(Enrolment $e): array
    {
        return LogbookEntry::query()->where('enrolment_id', $e->id)->orderByDesc('day')->limit(60)->get()
            ->map(fn (LogbookEntry $x) => ['day' => $x->day->toDateString(), 'hours' => $x->hours, 'outcomes' => $x->outcomes, 'note' => $x->note, 'status' => $x->status, 'mentor_note' => $x->mentor_note])
            ->values()->all();
    }
}
