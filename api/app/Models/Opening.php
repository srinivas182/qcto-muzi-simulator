<?php

declare(strict_types=1);

namespace App\Models;

use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A learnership opening (OB-7): an intake advertised with its own page and apply link, usually under a SETA project.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string|null $project_id
 * @property string $programme_id
 * @property string|null $centre_id
 * @property string|null $company_id
 * @property string $slug
 * @property string $title
 * @property string|null $summary
 * @property string|null $requirements
 * @property int|null $seats
 * @property Carbon|null $closes_on
 * @property string $status draft · open · closed
 * @property string|null $created_by
 * @property Carbon $created_at
 * @property-read Project|null $project
 * @property-read Programme $programme
 * @property-read Centre|null $centre
 * @property-read Company|null $company
 */
class Opening extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['project_id', 'programme_id', 'centre_id', 'company_id', 'slug', 'title', 'summary', 'requirements', 'seats', 'closes_on', 'status', 'created_by'];

    protected function casts(): array
    {
        return ['closes_on' => 'date', 'seats' => 'integer'];
    }

    /** Taking applications today (open, and not past its closing date). */
    public function taking(): bool
    {
        return $this->status === 'open' && ($this->closes_on === null || $this->closes_on->endOfDay()->isFuture());
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<Programme, $this> */
    public function programme(): BelongsTo
    {
        return $this->belongsTo(Programme::class);
    }

    /** @return BelongsTo<Centre, $this> */
    public function centre(): BelongsTo
    {
        return $this->belongsTo(Centre::class);
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
