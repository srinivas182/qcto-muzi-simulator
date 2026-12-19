<?php

declare(strict_types=1);

namespace App\Documents;

use App\Models\Enrolment;
use App\Models\InductionRecord;
use App\Models\IssuedDocument;
use App\Models\Learner;
use App\Models\LogbookEntry;
use App\Models\Workplace;

/**
 * SF-4e-2: the learner's own documents, class by class: the acceptance letter, the induction checklist, the Statement
 * of Work Experience and the Statement of Results. Each says whether it is ready, waiting (and for whom) or still to sign,
 * with the download it uses (the same endpoints staff use, which only serve the learner their own documents).
 */
final class LearnerWallet
{
    /** @return list<array<string, mixed>> */
    public function for(Learner $learner): array
    {
        $enrolments = Enrolment::query()->with('cohort.programme')->where('learner_id', $learner->id)->where('status', '!=', Enrolment::NO_SHOW)->orderByDesc('created_at')->get();
        $ids = $enrolments->pluck('id')->all();
        $issued = IssuedDocument::query()->where('subject_type', 'enrolment')->whereIn('subject_id', $ids)->orderBy('issued_at')->get()->groupBy('subject_id');
        $inductions = InductionRecord::query()->whereIn('enrolment_id', $ids)->get()->keyBy('enrolment_id');
        $workplaces = Workplace::query()->whereIn('enrolment_id', $ids)->orderBy('starts_on')->get()->keyBy('enrolment_id');
        $days = LogbookEntry::query()->whereIn('enrolment_id', $ids)->where('status', 'confirmed')->selectRaw('enrolment_id, count(*) as n')->groupBy('enrolment_id')->pluck('n', 'enrolment_id');

        return $enrolments->map(function (Enrolment $e) use ($issued, $inductions, $workplaces, $days): array {
            $mine = $issued->get($e->id, collect());
            $latest = fn (string $kind) => $mine->where('kind', $kind)->whereNull('withdrawn_at')->last();
            $meta = fn (?IssuedDocument $d) => $d === null ? [] : ['number' => $d->number, 'issued_at' => $d->issued_at->toIso8601String()];
            $docs = [];

            $letter = $latest(AcceptanceLetter::KIND);
            $withdrawn = $letter === null && $mine->where('kind', AcceptanceLetter::KIND)->isNotEmpty();
            $docs[] = ['key' => 'letter', 'state' => $letter !== null ? 'ready' : ($withdrawn ? 'withdrawn' : 'waiting'), 'url' => $letter !== null ? "/enrolments/{$e->id}/acceptance-letter" : null] + $meta($letter);

            $ind = $inductions->get($e->id);
            $indDoc = $ind?->issued_document_id === null ? null : $mine->firstWhere('id', $ind->issued_document_id);
            $docs[] = ['key' => 'induction', 'state' => $ind === null ? 'to_sign' : ($indDoc !== null ? 'ready' : 'waiting'),
                'url' => $indDoc !== null ? "/enrolments/{$e->id}/induction.pdf" : null, 'sign' => $ind === null ? "/learn/enrolments/{$e->id}/induction" : null] + $meta($indDoc);

            $w = $workplaces->get($e->id);
            if ($w !== null) {
                $n = (int) ($days[$e->id] ?? 0);
                $docs[] = ['key' => 'work_experience', 'state' => $n === 0 ? 'waiting' : 'ready', 'days' => $n, 'mentor_signed' => $w->mentor_signed_at !== null,
                    'url' => $n === 0 ? null : "/enrolments/{$e->id}/work-experience"];
            }
            if ($e->sor_number !== null) {
                $docs[] = ['key' => 'sor', 'state' => 'ready', 'number' => $e->sor_number, 'issued_at' => $e->sor_issued_on?->toIso8601String(), 'url' => "/enrolments/{$e->id}/statement-of-results"];
            }

            return ['enrolment_id' => $e->id, 'programme' => $e->cohort->programme->title, 'class' => $e->cohort->name, 'status' => $e->status, 'documents' => $docs];
        })->all();
    }
}
