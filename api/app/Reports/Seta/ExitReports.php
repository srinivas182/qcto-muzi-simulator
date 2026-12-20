<?php

declare(strict_types=1);

namespace App\Reports\Seta;

use App\Audit\AuditLogger;
use App\Documents\DocumentRegister;
use App\Documents\Letterhead;
use App\Documents\PdfDocument;
use App\Models\AssessmentDecision;
use App\Models\AssessmentTask;
use App\Models\Cohort;
use App\Models\Enrolment;
use App\Models\Moderation;
use App\Models\Tenant;
use App\Models\User;
use App\Verification\VerificationDocuments;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * SF-4a-4b: the class's assessment report and internal moderation report, as numbered PDFs on the letterhead, for the
 * SETA's exit verification upload (MICT items 6 and 7). Both are built from the decisions and moderations recorded;
 * nothing is inferred. Learner ID numbers are not printed (the learner list in the verification report has them).
 */
final class ExitReports
{
    public function __construct(private readonly DocumentRegister $register, private readonly AuditLogger $audit) {}

    /** @return array{learners: int, competent: int, not_yet: int, in_progress: int, moderated: int, sample_met: bool, open: int} */
    public function summary(Cohort $cohort): array
    {
        $a = $this->assessment($cohort);
        $m = $this->moderation($cohort, $a['enrolments']);

        return ['learners' => count($a['rows']), 'competent' => $a['totals']['C'], 'not_yet' => $a['totals']['NYC'], 'in_progress' => $a['totals']['IP'],
            'moderated' => $m['moderated'], 'sample_met' => $m['sample_met'], 'open' => $m['open']];
    }

    public function assessmentPdf(Tenant $tenant, Cohort $cohort, User $actor): string
    {
        $cohort->loadMissing(['centre', 'programme']);
        $a = $this->assessment($cohort);

        return $this->pdf($tenant, $cohort, $actor, 'assessment_report', 'Assessment report', 'documents.assessment-report', ['a' => $a]);
    }

    public function moderationPdf(Tenant $tenant, Cohort $cohort, User $actor): string
    {
        $cohort->loadMissing(['centre', 'programme']);
        $a = $this->assessment($cohort);

        return $this->pdf($tenant, $cohort, $actor, 'moderation_report', 'Internal moderation report', 'documents.moderation-report', ['m' => $this->moderation($cohort, $a['enrolments'])]);
    }

    /** @param array<string, mixed> $data */
    private function pdf(Tenant $tenant, Cohort $cohort, User $actor, string $kind, string $title, string $view, array $data): string
    {
        $doc = $this->register->reserve($tenant, $kind, "{$title}: {$cohort->name}", $cohort, $cohort->centre_id, $actor);
        $pdf = PdfDocument::render($view, $data + ['cohort' => $cohort, 'title' => $title, 'doc' => $doc, 'lh' => Letterhead::for($tenant, $cohort->centre),
            'qr' => DocumentRegister::qr(DocumentRegister::checkUrl($tenant, $doc)), 'today' => $this->day(now())]);
        $this->register->seal($doc, $pdf, $actor);
        $this->audit->record("seta.{$kind}_printed", $cohort, null, ['document' => $doc->number], $actor);

        return $pdf;
    }

    /**
     * @return array{enrolments: Collection<int, Enrolment>, rows: list<array{name: string, done: int, required: int, rounds: int, last: string, assessors: string, result: string}>,
     *   totals: array{C: int, NYC: int, IP: int}, assessors: list<array{name: string, number: string|null}>, dates: string, required: int}
     */
    private function assessment(Cohort $cohort): array
    {
        $enrolments = Enrolment::query()->with('learner')->where('cohort_id', $cohort->id)->whereNotIn('status', [Enrolment::WITHDRAWN, Enrolment::NO_SHOW])->get()
            ->sortBy(fn (Enrolment $e) => mb_strtolower($e->learner->surname.' '.$e->learner->first_names))->values();
        $required = AssessmentTask::query()->where('programme_version_id', $cohort->programme_version_id)->where('required', true)->pluck('id')->all();
        $decisions = AssessmentDecision::query()->whereIn('enrolment_id', $enrolments->pluck('id'))->whereNull('withdrawn_at')->orderBy('declared_at')->get();
        $names = User::query()->whereIn('id', $decisions->pluck('assessor_id')->unique())->pluck('name', 'id');
        $numbers = VerificationDocuments::numbers($decisions->pluck('assessor_id')->unique()->values()->all(), 'assessor');
        $totals = ['C' => 0, 'NYC' => 0, 'IP' => 0];
        $rows = [];
        foreach ($enrolments as $e) {
            $mine = $decisions->where('enrolment_id', $e->id);
            $latest = $mine->groupBy('assessment_task_id')->map(fn (Collection $c) => $c->last()); // the latest decision per task
            $done = $latest->filter(fn (AssessmentDecision $d) => $d->result === 'competent' && ($required === [] || in_array($d->assessment_task_id, $required, true)))->count();
            $result = filled($e->sor_number) || ($required !== [] && $done >= count($required)) ? 'C'
                : ($e->status === Enrolment::COMPLETED || $latest->contains(fn (AssessmentDecision $d) => $d->result === 'not_yet') ? 'NYC' : 'IP');
            $totals[$result]++;
            $last = $mine->last();
            $rows[] = ['name' => $e->learner->surname.', '.$e->learner->first_names, 'done' => $done, 'required' => count($required),
                'rounds' => (int) ($mine->max('round') ?? 0), 'last' => $last instanceof AssessmentDecision ? $this->day($last->declared_at) : '',
                'assessors' => $mine->pluck('assessor_id')->unique()->map(fn ($id) => (string) ($names[$id] ?? ''))->implode(', '), 'result' => $result];
        }

        return ['enrolments' => $enrolments, 'rows' => $rows, 'totals' => $totals, 'required' => count($required),
            'assessors' => $names->map(fn ($n, $id) => ['name' => (string) $n, 'number' => $numbers[$id] ?? null])->sortBy('name')->values()->all(),
            'dates' => $this->range($decisions->pluck('declared_at'))];
    }

    /**
     * @param  Collection<int, Enrolment>  $enrolments
     * @return array{rows: list<array{name: string, reason: string, assessor: string, moderator: string, status: string, date: string, note: string}>,
     *   moderated: int, learners: int, need: int, sample_met: bool, open: int, agreed: int, sent_back: int, moderators: list<array{name: string, number: string|null}>, dates: string}
     */
    private function moderation(Cohort $cohort, Collection $enrolments): array
    {
        $byId = $enrolments->keyBy('id');
        $mods = Moderation::query()->whereIn('enrolment_id', $byId->keys())->orderBy('created_at')->get();
        $people = User::query()->whereIn('id', $mods->pluck('moderator_id')->merge($mods->pluck('assessor_id'))->filter()->unique())->pluck('name', 'id');
        $numbers = VerificationDocuments::numbers($mods->pluck('moderator_id')->filter()->unique()->values()->all(), 'moderator');
        $moderated = $mods->whereIn('status', ['agreed', 'sent_back'])->pluck('enrolment_id')->unique()->count();
        $need = (int) ceil($enrolments->count() * MictVerificationReport::SAMPLE);
        $rows = $mods->map(function (Moderation $m) use ($byId, $people): array {
            $l = $byId->get($m->enrolment_id)?->learner;

            return ['name' => $l !== null ? $l->surname.', '.$l->first_names : '', 'reason' => $m->reason, 'assessor' => (string) ($people[$m->assessor_id] ?? ''),
                'moderator' => (string) ($people[$m->moderator_id] ?? ''), 'status' => $m->status, 'date' => $m->decided_at !== null ? $this->day($m->decided_at) : '', 'note' => (string) $m->note];
        })->values()->all();

        return ['rows' => $rows, 'moderated' => $moderated, 'learners' => $enrolments->count(), 'need' => $need, 'sample_met' => $enrolments->isNotEmpty() && $moderated >= $need,
            'open' => $mods->where('status', 'open')->count(), 'agreed' => $mods->where('status', 'agreed')->count(), 'sent_back' => $mods->where('status', 'sent_back')->count(),
            'moderators' => $mods->pluck('moderator_id')->filter()->unique()->map(fn ($id) => ['name' => (string) ($people[$id] ?? ''), 'number' => $numbers[$id] ?? null])->sortBy('name')->values()->all(),
            'dates' => $this->range($mods->pluck('decided_at'))];
    }

    private function day(mixed $d): string
    {
        return Carbon::parse($d)->timezone((string) config('app.display_timezone', 'Africa/Johannesburg'))->format('Y/m/d');
    }

    /** @param Collection<int, mixed> $dates */
    private function range(Collection $dates): string
    {
        $d = $dates->filter()->map(fn ($x) => $this->day($x))->sort()->values();

        return $d->isEmpty() ? '' : ($d->first() === $d->last() ? $d->first() : $d->first().' to '.$d->last());
    }
}
