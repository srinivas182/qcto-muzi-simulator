<?php

declare(strict_types=1);

namespace App\Models;

use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * U7-2a: one SETA contract (see App\Projects\Projects).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $name
 * @property string $funding_seta
 * @property string|null $contract_number
 * @property string $type learnership · skills_programme · internship
 * @property list<string> $programme_ids
 * @property int $intake_target
 * @property Carbon $starts_on
 * @property Carbon $ends_on
 * @property int|null $allowance_cents
 * @property int $mentor_ratio
 * @property int $replacement_months U7-3c: a learner may be replaced only this long after the class starts
 * @property list<array{key: string, label: string, due_on: string, done_on: string|null}> $sla
 * @property string $status active · closed
 * @property list<array{question: string, options: list<string>, answer: int}>|null $screening U7-3b: optional screening test
 * @property string|null $created_by
 * @property-read Collection<int, Centre> $centres
 * @property-read Collection<int, ProjectTranche> $tranches
 * @property-read Collection<int, Cohort> $cohorts
 */
final class Project extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['name', 'funding_seta', 'contract_number', 'type', 'programme_ids', 'intake_target', 'starts_on', 'ends_on',
        'allowance_cents', 'mentor_ratio', 'sla', 'status', 'created_by', 'screening', 'replacement_months'];

    protected function casts(): array
    {
        return ['programme_ids' => 'array', 'sla' => 'array', 'screening' => 'array', 'starts_on' => 'date', 'ends_on' => 'date', 'intake_target' => 'integer',
            'allowance_cents' => 'integer', 'mentor_ratio' => 'integer', 'replacement_months' => 'integer'];
    }

    /** @return BelongsToMany<Centre, $this> */
    public function centres(): BelongsToMany
    {
        return $this->belongsToMany(Centre::class, 'project_centres')->withPivot('tenant_id');
    }

    /** @return BelongsToMany<Company, $this> */
    public function companies(): BelongsToMany
    {
        return $this->belongsToMany(Company::class, 'project_companies')->withPivot('tenant_id');
    }

    /** @return HasMany<ProjectTranche, $this> */
    public function tranches(): HasMany
    {
        return $this->hasMany(ProjectTranche::class)->orderBy('position');
    }

    /** @return HasMany<Cohort, $this> */
    public function cohorts(): HasMany
    {
        return $this->hasMany(Cohort::class);
    }
}
