<?php

declare(strict_types=1);

namespace App\Projects;

use App\Apply\ApplyId;
use App\Audit\AuditLogger;
use App\Models\Company;
use App\Models\Enrolment;
use App\Models\Project;
use App\Models\StipendProof;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * U7-4b (Srini, 18 Dec 2026): each month of a project needs the signed register and the bank statement for the
 * stipends, from whoever pays (the provider, or each company with learners). Files are encrypted; only finance
 * (stipends.manage) and the uploading company see them. Tranches count the months covered.
 */
final class Stipends
{
    public function __construct(private readonly ApplyId $files, private readonly AuditLogger $audit) {}

    public function upload(Project $project, ?Company $company, string $month, ?UploadedFile $register, ?UploadedFile $statement, ?int $paid, ?float $amount, User $actor): StipendProof
    {
        $first = Carbon::parse($month.'-01')->startOfMonth();
        if ($first->lt($project->starts_on->copy()->startOfMonth()) || $first->gt(today()->startOfMonth()) || $first->gt($project->ends_on)) {
            throw ValidationException::withMessages(['month' => 'Choose a month of the project, up to this month.']);
        }
        foreach (['register' => $register, 'statement' => $statement] as $k => $f) {
            if ($f !== null && ApplyId::mime($f) === null) {
                throw ValidationException::withMessages([$k => 'Upload a PDF, JPEG or PNG of at most 8 MB.']);
            }
        }
        if ($register === null && $statement === null) {
            throw ValidationException::withMessages(['register' => 'Upload the signed register, the bank statement, or both.']);
        }
        $proof = StipendProof::query()->firstOrNew(['project_id' => $project->id, 'company_id' => $company?->id, 'month' => $first->toDateString()]);
        foreach (['register_path' => $register, 'statement_path' => $statement] as $col => $f) {
            if ($f !== null) {
                if ($proof->{$col} !== null) {
                    Storage::disk('local')->delete((string) $proof->{$col});
                }
                $proof->{$col} = $this->files->store($f, 'stipends');
            }
        }
        $proof->fill(['learners_paid' => $paid ?? $proof->learners_paid, 'amount_cents' => $amount !== null ? (int) round($amount * 100) : $proof->amount_cents, 'uploaded_by' => $actor->id])->save();
        $this->audit->record('stipends.uploaded', $proof, null, ['month' => $first->format('Y-m'), 'company' => $company?->id], $actor);

        return $proof;
    }

    /**
     * Month by month: who must upload and what is in.
     *
     * @return list<array{month: string, payers: list<array{company_id: string|null, name: string, register: bool, statement: bool, learners_paid: int|null, id: string|null}>}>
     */
    public function months(Project $project, ?string $onlyCompany = null): array
    {
        $payers = $this->payers($project);
        if ($onlyCompany !== null) {
            $payers = array_values(array_filter($payers, fn (array $p) => $p['company_id'] === $onlyCompany));
        }
        $proofs = StipendProof::query()->where('project_id', $project->id)->get();
        $out = [];
        foreach ($this->monthList($project) as $m) {
            $out[] = ['month' => $m->format('Y-m'), 'payers' => array_map(function (array $p) use ($proofs, $m): array {
                $proof = $proofs->first(fn (StipendProof $x) => $x->company_id === $p['company_id'] && $x->month->isSameMonth($m));

                return $p + ['register' => $proof?->register_path !== null, 'statement' => $proof?->statement_path !== null, 'learners_paid' => $proof?->learners_paid, 'id' => $proof?->id];
            }, $payers)];
        }

        return array_reverse($out);
    }

    /** @return array{registers: array{count: int, of: int}, stipend_proof: array{count: int, of: int}} for tranche evidence */
    public function evidence(Project $project): array
    {
        $months = count($this->monthList($project, true));
        $of = $months * max(1, count($this->payers($project)));
        $proofs = StipendProof::query()->where('project_id', $project->id)->where('month', '<', today()->startOfMonth())->get();

        return ['registers' => ['count' => $proofs->whereNotNull('register_path')->count(), 'of' => $of], 'stipend_proof' => ['count' => $proofs->whereNotNull('statement_path')->count(), 'of' => $of]];
    }

    /** @return list<array{company_id: string|null, name: string}> the companies with learners, or the provider */
    private function payers(Project $project): array
    {
        $ids = Enrolment::query()->whereIn('cohort_id', $project->cohorts()->select('id'))->whereIn('status', Enrolment::CURRENT)->whereNotNull('company_id')->distinct()->pluck('company_id');
        $companies = Company::query()->whereIn('id', $ids)->orderBy('name')->get();

        return $companies->isEmpty() ? [['company_id' => null, 'name' => 'Provider']] : $companies->map(fn (Company $c) => ['company_id' => $c->id, 'name' => $c->name])->values()->all();
    }

    /** @return list<Carbon> the project's months up to this month (or only completed months) */
    private function monthList(Project $project, bool $completedOnly = false): array
    {
        $out = [];
        $last = $completedOnly ? today()->startOfMonth()->subMonth() : today()->startOfMonth();
        for ($m = $project->starts_on->copy()->startOfMonth(); $m->lte($last) && $m->lte($project->ends_on); $m->addMonth()) {
            $out[] = $m->copy();
        }

        return $out;
    }
}
