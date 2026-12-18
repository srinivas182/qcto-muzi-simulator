<?php

declare(strict_types=1);

namespace App\Exit;

use App\Assessment\Readiness;
use App\Audit\AuditLogger;
use App\Documents\GeneratedDocuments;
use App\Learners\IdNumbers;
use App\Models\AssessmentTask;
use App\Models\Cohort;
use App\Models\DocumentTemplate;
use App\Models\DocumentTemplateVersion;
use App\Models\Enrolment;
use App\Models\ExitStep;
use App\Models\GeneratedDocument;
use App\Models\Project;
use App\Models\SetaQuery;
use App\Models\StipendProof;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * U7-5b: exit by route. Whether each learner's file is complete, and the steps after it.
 *
 * The file is complete when every one of these holds:
 * - results: every required task is competent;
 * - workplace: the workplace component is done;
 * - moderation: nothing is still open;
 * - details: the QCTO learner details are filled in;
 * - agreement (project classes): a final learnership agreement;
 * - stipends (projects with an allowance): proof for every completed month;
 * - queries: no SETA query is still open for the learner.
 *
 * Exit steps can only start once the file is complete, and run in order. A learner who left needs a termination
 * report instead.
 */
final class ExitFiles
{
    public const STEPS = [
        'qcto' => ['sor', 'sowe', 'eisa_registration', 'eisa_result', 'certificate'],
        'legacy' => ['exit_verification', 'seta_outcome', 'certificate'],
    ];

    public const ITEMS = ['results', 'workplace', 'moderation', 'details', 'agreement', 'stipends', 'queries'];

    public function __construct(private readonly AuditLogger $audit, private readonly GeneratedDocuments $documents) {}

    /**
     * Every learner of a class with their file, their steps, and the class's counts.
     *
     * @return array{route: string|null, ready: int, blocked: int, exited: int, left: int, learners: list<array<string, mixed>>}
     */
    public function cohort(Cohort $cohort): array
    {
        $enrolments = Enrolment::query()->with(['learner', 'cohort.project', 'programme'])->where('cohort_id', $cohort->id)->where('status', '!=', Enrolment::NO_SHOW)->get();
        $rows = $this->many($enrolments);
        $route = $cohort->programme->route;

        return [
            'route' => $route, 'ready' => collect($rows)->where('state', 'ready')->count(), 'blocked' => collect($rows)->where('state', 'blocked')->count(),
            'exited' => collect($rows)->where('state', 'exited')->count(), 'left' => collect($rows)->where('state', 'left')->count(), 'learners' => $rows,
        ];
    }

    /** @return array<string, mixed> */
    public function of(Enrolment $e): array
    {
        return $this->many(collect([$e->loadMissing(['learner', 'cohort.project', 'programme'])]))[0];
    }

    /**
     * Record one exit step. The first step needs a complete file; each later step needs the one before it.
     */
    public function record(Enrolment $e, string $key, string $doneOn, ?string $reference, ?string $note, User $actor): ExitStep
    {
        $file = $this->of($e);
        $steps = self::STEPS[$file['route'] ?? ''] ?? null;
        if ($steps === null) {
            throw ValidationException::withMessages(['key' => 'HQ has not set this programme\'s route to certification yet.']);
        }
        $at = array_search($key, $steps, true);
        if ($at === false) {
            throw ValidationException::withMessages(['key' => 'This step is not part of this programme\'s route.']);
        }
        if ($key === 'sor') {
            throw ValidationException::withMessages(['key' => 'Issue the Statement of Results from Results; it is recorded here by itself.']);
        }
        if (! $file['complete']) {
            throw ValidationException::withMessages(['file' => $file['missing']]);
        }
        /** @var list<array{key: string, done: bool}> $fileSteps */
        $fileSteps = $file['steps'];
        $before = $at > 0 ? array_values(array_filter($fileSteps, fn (array $s) => $s['key'] === $steps[$at - 1]))[0] ?? null : null;
        if ($before !== null && ! $before['done']) {
            throw ValidationException::withMessages(['key' => 'Record the step before this one first.']);
        }
        $date = Carbon::parse($doneOn);
        if ($date->isFuture()) {
            throw ValidationException::withMessages(['done_on' => 'The date cannot be in the future.']);
        }
        $step = ExitStep::query()->updateOrCreate(['enrolment_id' => $e->id, 'key' => $key], [
            'done_on' => $date->toDateString(), 'reference' => $reference !== null ? mb_substr(trim($reference), 0, 120) : null,
            'note' => $note !== null ? mb_substr(trim($note), 0, 500) : null, 'recorded_by' => $actor->id,
        ]);
        $this->audit->record('exit.step_recorded', $e, null, ['step' => $key], $actor);

        return $step;
    }

    /**
     * Legacy route: the exit verification application for a class (ETQA-EX02 layout), with the achievement matrix
     * (learner by task) as an annex. Only learners whose file is complete are listed.
     */
    public function verification(Cohort $cohort, User $actor): GeneratedDocument
    {
        if ($cohort->programme->route !== 'legacy') {
            throw ValidationException::withMessages(['route' => 'Exit verification is for legacy (SETA) programmes. QCTO programmes end with the EISA.']);
        }
        $data = $this->cohort($cohort);
        $ready = collect($data['learners'])->whereIn('state', ['ready', 'exited'])->pluck('enrolment_id');
        if ($ready->isEmpty()) {
            throw ValidationException::withMessages(['file' => 'No learner in this class has a complete file yet.']);
        }
        $enrolments = Enrolment::query()->with(['learner', 'cohort.centre', 'programme', 'cohort.version'])->whereIn('id', $ready)->get()->sortBy(fn (Enrolment $e) => $e->learner->surname)->values();
        $tasks = AssessmentTask::query()->where('programme_version_id', $cohort->programme_version_id)->where('status', 'published')->where('required', true)->orderBy('position')->get(['id', 'code']);
        $results = [];
        foreach (Readiness::many($enrolments) as $r) {
            /** @var list<array{id: string, status: string}> $rows */
            $rows = $r['tasks'];
            $results[(string) $r['enrolment_id']] = array_values(array_map(fn (array $x) => $x['id'], array_filter($rows, fn (array $x) => $x['status'] === 'competent')));
        }
        $annex = [];
        foreach ($tasks->chunk(8) as $i => $chunk) {
            $annex[] = ['title' => 'Achievement matrix'.($tasks->count() > 8 ? ' (part '.($i + 1).')' : ''),
                'columns' => ['Learner', 'ID number', ...$chunk->pluck('code')->values()->all()],
                'rows' => $enrolments->map(fn (Enrolment $e) => [$e->learner->fullName(), IdNumbers::reveal($e->learner->id_number_encrypted),
                    ...$chunk->map(fn (AssessmentTask $t) => in_array($t->id, $results[$e->id], true) ? 'C' : 'NYC')->values()->all()])->values()->all()];
        }

        return $this->documents->make('exit_verification', null, $enrolments->first(), [], false, $actor, ['class.learner_count' => (string) $enrolments->count()], $annex);
    }

    /**
     * @param  Collection<int, Enrolment>  $enrolments  with learner, cohort.project and programme
     * @return list<array<string, mixed>>
     */
    private function many(Collection $enrolments): array
    {
        if ($enrolments->isEmpty()) {
            return [];
        }
        $ids = $enrolments->pluck('id')->all();
        $readiness = collect(Readiness::many($enrolments))->keyBy('enrolment_id');
        $agreementVersions = DocumentTemplateVersion::query()->whereIn('template_id', DocumentTemplate::query()->whereIn('kind', ['learnership_agreement', 'termination_report'])->select('id'))->with('template:id,kind')->get(['id', 'template_id'])->mapWithKeys(fn (DocumentTemplateVersion $v) => [$v->id => $v->template->kind]);
        $docs = GeneratedDocument::query()->whereIn('enrolment_id', $ids)->where('status', 'final')->whereIn('version_id', $agreementVersions->keys())->get(['enrolment_id', 'version_id'])
            ->groupBy('enrolment_id')->map(fn (Collection $c) => $c->map(fn (GeneratedDocument $d) => $agreementVersions[$d->version_id])->unique()->values()->all());
        $queries = SetaQuery::query()->whereIn('enrolment_id', $ids)->where('status', 'open')->get(['enrolment_id'])->countBy('enrolment_id');
        $steps = ExitStep::query()->whereIn('enrolment_id', $ids)->get()->groupBy('enrolment_id');
        $proofs = StipendProof::query()->whereIn('project_id', $enrolments->pluck('cohort.project_id')->filter()->unique()->values()->all())->whereNotNull('statement_path')->get(['project_id', 'company_id', 'month']);

        return $enrolments->map(function (Enrolment $e) use ($readiness, $docs, $queries, $steps, $proofs): array {
            $r = $readiness[$e->id];
            $project = $e->cohort->project;
            $mine = $docs->get($e->id, []);
            $items = [
                'results' => collect(['knowledge', 'practical'])->every(fn ($c) => $r['components'][$c]['tasks'] === 0 || $r['components'][$c]['done']) ? 'ok' : 'missing',
                'workplace' => $r['components']['workplace']['tasks'] === 0 || $r['components']['workplace']['done'] ? 'ok' : 'missing',
                'moderation' => $r['open_moderation'] === 0 ? 'ok' : 'missing',
                'details' => $r['qcto_missing'] === [] ? 'ok' : 'missing',
                'agreement' => $project === null ? 'na' : (in_array('learnership_agreement', $mine, true) || $e->contract_status === 'signed' ? 'ok' : 'missing'),
                'stipends' => $project === null || $project->allowance_cents === null ? 'na' : ($this->stipendsCovered($e, $project, $proofs) ? 'ok' : 'missing'),
                'queries' => ($queries[$e->id] ?? 0) === 0 ? 'ok' : 'missing',
            ];
            $missing = array_keys(array_filter($items, fn ($s) => $s === 'missing'));
            $route = $e->programme->route;
            $done = $steps->get($e->id, collect())->keyBy('key');
            $list = array_map(fn (string $k) => [
                'key' => $k,
                'done' => $k === 'sor' ? $e->sor_number !== null : $done->has($k),
                'done_on' => $k === 'sor' ? $e->sor_issued_on?->toDateString() : $done->get($k)?->done_on->toDateString(),
                'reference' => $k === 'sor' ? $e->sor_number : $done->get($k)?->reference,
            ], self::STEPS[$route ?? ''] ?? []);
            $left = $e->status === Enrolment::WITHDRAWN;
            $exited = $list !== [] && collect($list)->every(fn ($s) => $s['done']);
            $state = $left ? 'left' : ($exited ? 'exited' : ($missing === [] ? 'ready' : 'blocked'));

            return [
                'enrolment_id' => $e->id, 'learner' => $e->learner->fullName(), 'status' => $e->status, 'route' => $route, 'state' => $state,
                'items' => $items, 'missing' => $missing, 'complete' => $missing === [], 'steps' => $list,
                'termination_report' => $left ? in_array('termination_report', $mine, true) : null,
            ];
        })->values()->all();
    }

    /**
     * Every completed month of the learner's time on the project has bank-statement proof from whoever pays them.
     *
     * @param  Collection<int, StipendProof>  $proofs
     */
    private function stipendsCovered(Enrolment $e, Project $project, Collection $proofs): bool
    {
        $from = ($e->started_at ?? $e->cohort->starts_on)->copy()->startOfMonth();
        $from = $from->lt($project->starts_on) ? $project->starts_on->copy()->startOfMonth() : $from;
        $last = today()->startOfMonth()->subMonth();
        $end = $e->ended_at !== null && $e->ended_at->lt($last) ? $e->ended_at->copy()->startOfMonth() : $last;
        $end = $end->gt($project->ends_on) ? $project->ends_on->copy()->startOfMonth() : $end;
        for ($m = $from->copy(); $m->lte($end); $m->addMonth()) {
            if (! $proofs->contains(fn (StipendProof $p) => $p->project_id === $project->id && $p->company_id === $e->company_id && $p->month->isSameMonth($m))) {
                return false;
            }
        }

        return true;
    }
}
