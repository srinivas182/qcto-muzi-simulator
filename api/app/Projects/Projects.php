<?php

declare(strict_types=1);

namespace App\Projects;

use App\Audit\AuditLogger;
use App\Models\Centre;
use App\Models\Cohort;
use App\Models\DocumentTemplate;
use App\Models\DocumentTemplateVersion;
use App\Models\Enrolment;
use App\Models\GeneratedDocument;
use App\Models\LogbookEntry;
use App\Models\Programme;
use App\Models\Project;
use App\Models\ProjectTranche;
use App\Models\User;
use App\Models\Workplace;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * U7-2a (Srini, 18 Dec 2026): SETA contracts. A project holds the funder, the intake target, the centres taking
 * part, the SETA's dates (SLA) and the tranches it pays against evidence. Its board shows, per project, what is
 * on track and what needs attention, so nothing reaches the SETA late or incomplete.
 */
final class Projects
{
    public const TYPES = ['learnership', 'skills_programme', 'internship'];

    /** Evidence a SETA asks for before paying a tranche. "Counted" ones are read from the records. */
    public const EVIDENCE = ['agreements', 'registration', 'registers', 'stipend_proof', 'progress_report', 'results', 'exit_verification'];

    public const COUNTED = ['agreements', 'registration', 'results', 'registers', 'stipend_proof']; // U7-4b: registers and stipend proof counted by month

    public const SOON_DAYS = 14;

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Starting tranches by contract type (MICT SETA: 3 for internships / WIL, 5 for learnerships and skills
     * programmes). Amounts are left for the provider to enter from its contract.
     *
     * @return list<array{name: string, evidence: list<string>, due_on: string}>
     */
    public static function defaultTranches(string $type, Carbon $start, Carbon $end): array
    {
        $at = fn (float $share) => $start->copy()->addDays((int) round($start->diffInDays($end) * $share))->toDateString();
        if ($type === 'internship') {
            return [
                ['name' => 'Tranche 1: learners registered and contracted', 'evidence' => ['agreements', 'registration'], 'due_on' => $start->copy()->addMonth()->toDateString()],
                ['name' => 'Tranche 2: mid-term progress', 'evidence' => ['registers', 'stipend_proof', 'progress_report'], 'due_on' => $at(0.5)],
                ['name' => 'Tranche 3: completion and exit', 'evidence' => ['registers', 'stipend_proof', 'results', 'exit_verification'], 'due_on' => $end->toDateString()],
            ];
        }

        return [
            ['name' => 'Tranche 1: learners registered and contracted', 'evidence' => ['agreements', 'registration'], 'due_on' => $start->copy()->addMonth()->toDateString()],
            ['name' => 'Tranche 2: first progress report', 'evidence' => ['registers', 'stipend_proof', 'progress_report'], 'due_on' => $at(0.25)],
            ['name' => 'Tranche 3: second progress report', 'evidence' => ['registers', 'stipend_proof', 'progress_report'], 'due_on' => $at(0.5)],
            ['name' => 'Tranche 4: third progress report', 'evidence' => ['registers', 'stipend_proof', 'progress_report'], 'due_on' => $at(0.75)],
            ['name' => 'Tranche 5: completion and exit', 'evidence' => ['registers', 'stipend_proof', 'results', 'exit_verification'], 'due_on' => $end->toDateString()],
        ];
    }

    /**
     * The SETA's dates: registration a month in, a report every quarter, and exit two months after the end.
     *
     * @return list<array{key: string, label: string, due_on: string, done_on: null}>
     */
    public static function defaultSla(Carbon $start, Carbon $end): array
    {
        $sla = [['key' => 'registration', 'label' => 'Learner registration with the SETA', 'due_on' => $start->copy()->addDays(30)->toDateString(), 'done_on' => null]];
        $n = 1;
        for ($q = $start->copy()->addMonths(3); $q->lte($end); $q->addMonths(3)) {
            $sla[] = ['key' => "report_{$n}", 'label' => "Quarterly report {$n}", 'due_on' => $q->copy()->addDays(15)->toDateString(), 'done_on' => null];
            $n++;
        }
        $sla[] = ['key' => 'exit', 'label' => 'Exit verification submitted', 'due_on' => $end->copy()->addMonths(2)->toDateString(), 'done_on' => null];

        return $sla;
    }

    /** @param array<string, mixed> $data */
    public function create(array $data, User $actor): Project
    {
        $this->checkProgrammes($data['programme_ids']);
        $centres = $this->checkCentres($data['centre_ids']);
        $start = Carbon::parse((string) $data['starts_on']);
        $end = Carbon::parse((string) $data['ends_on']);

        return DB::transaction(function () use ($data, $actor, $centres, $start, $end): Project {
            $project = Project::query()->create([
                'name' => trim((string) $data['name']), 'funding_seta' => trim((string) $data['funding_seta']), 'contract_number' => $data['contract_number'] ?? null,
                'type' => $data['type'], 'programme_ids' => array_values($data['programme_ids']), 'intake_target' => (int) $data['intake_target'],
                'starts_on' => $start, 'ends_on' => $end, 'allowance_cents' => isset($data['allowance']) ? (int) round(((float) $data['allowance']) * 100) : null,
                'mentor_ratio' => (int) ($data['mentor_ratio'] ?? 5), 'sla' => self::defaultSla($start, $end), 'created_by' => $actor->id,
            ]);
            $project->centres()->sync(array_fill_keys($centres, ['tenant_id' => $project->tenant_id]));
            foreach (self::defaultTranches((string) $data['type'], $start, $end) as $i => $t) {
                ProjectTranche::query()->create(['project_id' => $project->id, 'position' => $i, 'name' => $t['name'], 'due_on' => $t['due_on'], 'evidence' => $t['evidence'], 'evidence_done' => []]);
            }
            $this->audit->record('project.created', $project, null, ['name' => $project->name, 'funding_seta' => $project->funding_seta], $actor);

            return $project->refresh();
        });
    }

    /** @param array<string, mixed> $data */
    public function update(Project $project, array $data, User $actor): Project
    {
        $fields = array_intersect_key($data, array_flip(['name', 'funding_seta', 'contract_number', 'intake_target', 'starts_on', 'ends_on', 'mentor_ratio', 'status', 'screening']));
        if (array_key_exists('allowance', $data)) {
            $fields['allowance_cents'] = $data['allowance'] !== null ? (int) round(((float) $data['allowance']) * 100) : null;
        }
        if (isset($data['programme_ids'])) {
            $this->checkProgrammes($data['programme_ids']);
            $fields['programme_ids'] = array_values($data['programme_ids']);
        }
        if (isset($data['sla'])) {
            $fields['sla'] = array_map(fn (array $s, int $i) => [
                'key' => (string) ($s['key'] ?? 'sla_'.$i), 'label' => trim((string) $s['label']), 'due_on' => (string) $s['due_on'], 'done_on' => $s['done_on'] ?? null,
            ], $data['sla'], array_keys($data['sla']));
        }
        DB::transaction(function () use ($project, $fields, $data): void {
            $project->update($fields);
            if (isset($data['centre_ids'])) {
                $project->centres()->sync(array_fill_keys($this->checkCentres($data['centre_ids']), ['tenant_id' => $project->tenant_id]));
            }
        });
        $this->audit->record('project.updated', $project, null, ['fields' => array_keys($data)], $actor);

        return $project->refresh();
    }

    /**
     * Replace the tranche schedule. Tranches already claimed or paid cannot be removed.
     *
     * @param  list<array<string, mixed>>  $rows
     */
    public function tranches(Project $project, array $rows, User $actor): void
    {
        DB::transaction(function () use ($project, $rows): void {
            $keep = [];
            foreach ($rows as $i => $r) {
                $evidence = array_values(array_intersect(self::EVIDENCE, (array) ($r['evidence'] ?? [])));
                $values = [
                    'position' => $i, 'name' => trim((string) $r['name']), 'percent' => $r['percent'] ?? null,
                    'amount_cents' => isset($r['amount']) ? (int) round(((float) $r['amount']) * 100) : null, 'due_on' => $r['due_on'] ?? null,
                    'evidence' => $evidence, 'evidence_done' => array_values(array_intersect($evidence, (array) ($r['evidence_done'] ?? []))),
                    'status' => in_array($r['status'] ?? 'open', ['open', 'claimed', 'paid'], true) ? ($r['status'] ?? 'open') : 'open',
                ];
                $values['claimed_on'] = $values['status'] !== 'open' ? ($r['claimed_on'] ?? today()->toDateString()) : null;
                $values['paid_on'] = $values['status'] === 'paid' ? ($r['paid_on'] ?? today()->toDateString()) : null;
                $tranche = isset($r['id']) ? ProjectTranche::query()->where('project_id', $project->id)->whereKey($r['id'])->first() : null;
                if ($tranche !== null) {
                    $tranche->update($values);
                } else {
                    $tranche = ProjectTranche::query()->create($values + ['project_id' => $project->id]);
                }
                $keep[] = $tranche->id;
            }
            $locked = ProjectTranche::query()->where('project_id', $project->id)->whereNotIn('id', $keep)->where('status', '!=', 'open')->exists();
            if ($locked) {
                throw ValidationException::withMessages(['tranches' => 'A tranche that was claimed or paid cannot be removed.']);
            }
            ProjectTranche::query()->where('project_id', $project->id)->whereNotIn('id', $keep)->delete();
        });
        $this->audit->record('project.tranches_updated', $project, null, ['count' => count($rows)], $actor);
    }

    /** Put a class in a project (or take it out). The class's programme and centre must be part of the project. */
    public function assignClass(Cohort $cohort, ?Project $project, User $actor): Cohort
    {
        if ($project !== null) {
            if (! in_array($cohort->programme_id, $project->programme_ids, true)) {
                throw ValidationException::withMessages(['project_id' => 'This class\'s programme is not part of the project.']);
            }
            if (! $project->centres()->where('centres.id', $cohort->centre_id)->exists()) {
                throw ValidationException::withMessages(['project_id' => 'This class\'s centre is not part of the project. Add the centre to the project first.']);
            }
        }
        $cohort->update(['project_id' => $project?->id]);
        $this->audit->record('project.class_assigned', $cohort, null, ['project' => $project?->id], $actor);

        return $cohort;
    }

    /**
     * The board: one card per project, limited to the given centres for a centre manager.
     *
     * @param  list<string>|null  $centres
     * @return list<array<string, mixed>>
     */
    public function board(?array $centres): array
    {
        $projects = Project::query()->with(['centres', 'tranches'])->orderBy('status')->orderBy('ends_on')->get();
        if ($centres !== null) {
            $projects = $projects->filter(fn (Project $p) => $p->centres->pluck('id')->intersect($centres)->isNotEmpty());
        }

        return $projects->map(fn (Project $p) => $this->summary($p, $centres))->values()->all();
    }

    /**
     * @param  list<string>|null  $centres
     * @return array<string, mixed>
     */
    public function summary(Project $project, ?array $centres = null): array
    {
        $today = today();
        $cohorts = Cohort::query()->with('centre')->where('project_id', $project->id)
            ->when($centres !== null, fn ($q) => $q->whereIn('centre_id', $centres ?? []))->get();
        $current = Enrolment::query()->whereIn('cohort_id', $cohorts->pluck('id'))->whereIn('status', Enrolment::CURRENT);
        $enrolled = (clone $current)->count();
        $byCentre = $project->centres->filter(fn (Centre $c) => $centres === null || in_array($c->id, $centres, true))->map(fn (Centre $c) => [
            'id' => $c->id, 'name' => $c->name, 'classes' => $cohorts->where('centre_id', $c->id)->count(),
            'enrolled' => Enrolment::query()->whereIn('cohort_id', $cohorts->where('centre_id', $c->id)->pluck('id'))->whereIn('status', Enrolment::CURRENT)->count(),
        ])->values()->all();

        $sla = collect($project->sla)->sortBy('due_on')->values();
        $nextSla = $sla->first(fn (array $s) => $s['done_on'] === null);
        $evidence = $this->evidence($project, $cohorts->pluck('id')->all(), $enrolled);
        $tranches = $project->tranches->map(fn (ProjectTranche $t) => $this->presentTranche($t, $evidence))->values();
        $nextTranche = $tranches->first(fn (array $t) => $t['status'] !== 'paid');

        $flags = [];
        foreach ($sla as $s) {
            if ($s['done_on'] === null && Carbon::parse($s['due_on'])->lt($today)) {
                $flags[] = ['key' => 'sla_late', 'label' => $s['label'], 'date' => $s['due_on']];
            } elseif ($s['done_on'] === null && Carbon::parse($s['due_on'])->lte($today->copy()->addDays(self::SOON_DAYS))) {
                $flags[] = ['key' => 'sla_soon', 'label' => $s['label'], 'date' => $s['due_on']];
            }
        }
        if ($project->status === 'active' && $today->gte($project->starts_on) && $enrolled < $project->intake_target) {
            $flags[] = ['key' => 'intake_short', 'count' => $project->intake_target - $enrolled];
        }
        foreach ($this->mentorLoads($current->pluck('id')->all()) as $mentor => $n) {
            if ($n > $project->mentor_ratio) {
                $flags[] = ['key' => 'mentor_ratio', 'label' => $mentor, 'count' => $n];
            }
        }
        $overdue = LogbookEntry::query()->whereIn('enrolment_id', $current->pluck('id'))->where('status', 'submitted')->where('created_at', '<', now()->subDays(7))->distinct()->count('enrolment_id');
        if ($overdue > 0) {
            $flags[] = ['key' => 'mentor_overdue', 'count' => $overdue]; // U7-4b: days waiting more than a week for the mentor
        }
        if ($nextTranche !== null && $nextTranche['status'] === 'open' && $nextTranche['due_on'] !== null
            && Carbon::parse($nextTranche['due_on'])->lte($today->copy()->addDays(self::SOON_DAYS)) && ! $nextTranche['ready']) {
            $flags[] = ['key' => 'tranche_evidence', 'label' => $nextTranche['name'], 'date' => $nextTranche['due_on']];
        }

        return [
            'id' => $project->id, 'name' => $project->name, 'funding_seta' => $project->funding_seta, 'contract_number' => $project->contract_number,
            'type' => $project->type, 'status' => $project->status, 'programme_ids' => $project->programme_ids,
            'programmes' => Programme::query()->whereIn('id', $project->programme_ids)->orderBy('title')->get(['id', 'title', 'code'])->toArray(),
            'starts_on' => $project->starts_on->toDateString(), 'ends_on' => $project->ends_on->toDateString(),
            'intake_target' => $project->intake_target, 'enrolled' => $enrolled, 'allowance' => $project->allowance_cents !== null ? $project->allowance_cents / 100 : null,
            'mentor_ratio' => $project->mentor_ratio, 'centres' => $byCentre, 'classes' => $cohorts->map(fn (Cohort $c) => ['id' => $c->id, 'name' => $c->name, 'centre' => $c->centre->name])->values()->all(),
            'sla' => $sla->all(), 'next_sla' => $nextSla, 'screening' => $project->screening ?? [], 'tranches' => $tranches->all(), 'next_tranche' => $nextTranche, 'flags' => $flags,
        ];
    }

    /**
     * What the records already prove for the evidence that can be counted.
     *
     * @param  list<string>  $cohortIds
     * @return array<string, array{count: int, of: int}>
     */
    private function evidence(Project $project, array $cohortIds, int $enrolled): array
    {
        $enrolments = Enrolment::query()->whereIn('cohort_id', $cohortIds)->whereIn('status', Enrolment::CURRENT)->pluck('id');
        $agreementVersions = DocumentTemplateVersion::query()->whereIn('template_id', DocumentTemplate::query()->where('kind', 'learnership_agreement')->select('id'))->select('id');
        $agreements = GeneratedDocument::query()->whereIn('enrolment_id', $enrolments)->where('status', 'final')->whereIn('version_id', $agreementVersions)->distinct()->count('enrolment_id');

        return app(Stipends::class)->evidence($project) + [
            'agreements' => ['count' => $agreements, 'of' => $enrolled],
            'registration' => ['count' => Cohort::query()->whereIn('id', $cohortIds)->whereNotNull('qcto_submitted_at')->count(), 'of' => count($cohortIds)],
            'results' => ['count' => Enrolment::query()->whereIn('id', $enrolments)->whereNotNull('sor_number')->count(), 'of' => $enrolled],
        ];
    }

    /**
     * @param  array<string, array{count: int, of: int}>  $counted
     * @return array<string, mixed>
     */
    private function presentTranche(ProjectTranche $t, array $counted): array
    {
        $items = array_map(function (string $key) use ($t, $counted): array {
            if (isset($counted[$key])) {
                $c = $counted[$key];

                return ['key' => $key, 'counted' => true, 'count' => $c['count'], 'of' => $c['of'], 'done' => $c['of'] > 0 && $c['count'] >= $c['of']];
            }

            return ['key' => $key, 'counted' => false, 'done' => in_array($key, $t->evidence_done, true)];
        }, $t->evidence);

        return ['id' => $t->id, 'position' => $t->position, 'name' => $t->name, 'percent' => $t->percent !== null ? (float) $t->percent : null,
            'amount' => $t->amount_cents !== null ? $t->amount_cents / 100 : null, 'due_on' => $t->due_on?->toDateString(), 'status' => $t->status,
            'claimed_on' => $t->claimed_on?->toDateString(), 'paid_on' => $t->paid_on?->toDateString(), 'pack_downloaded_at' => $t->pack_downloaded_at?->toIso8601String(), 'evidence' => $items,
            'ready' => collect($items)->every(fn (array $i) => $i['done'])];
    }

    /**
     * Learners per mentor (by phone number, so one mentor at two sites counts once).
     *
     * @param  list<string>  $enrolments
     * @return array<string, int>
     */
    private function mentorLoads(array $enrolments): array
    {
        $rows = Workplace::query()->whereIn('enrolment_id', $enrolments)->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', today()))
            ->get(['mentor_name', 'mentor_phone', 'enrolment_id']);
        $loads = [];
        foreach ($rows->groupBy('mentor_phone') as $group) {
            $loads[(string) $group->first()?->mentor_name] = $group->pluck('enrolment_id')->unique()->count();
        }

        return $loads;
    }

    /** @param list<string> $ids */
    private function checkProgrammes(array $ids): void
    {
        if ($ids === [] || Programme::query()->whereIn('id', $ids)->count() !== count(array_unique($ids))) {
            throw ValidationException::withMessages(['programme_ids' => 'Choose the programmes this contract covers.']);
        }
    }

    /**
     * @param  list<string>  $ids
     * @return list<string>
     */
    private function checkCentres(array $ids): array
    {
        $found = Centre::query()->whereIn('id', $ids)->pluck('id')->all();
        if ($ids === [] || count($found) !== count(array_unique($ids))) {
            throw ValidationException::withMessages(['centre_ids' => 'Choose the centres taking part.']);
        }

        return array_values($found);
    }
}
