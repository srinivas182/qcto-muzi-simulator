<?php

declare(strict_types=1);

namespace App\Models;

use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * U7-5b: a correction or question from the SETA (or QCTO), tracked until closed with evidence.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string|null $project_id
 * @property string|null $cohort_id
 * @property string|null $enrolment_id
 * @property Carbon $raised_on
 * @property string $summary
 * @property string|null $owner_id
 * @property Carbon|null $due_on
 * @property string $status open · closed
 * @property Carbon|null $closed_on
 * @property string|null $closing_note
 * @property string|null $evidence_path
 * @property string|null $created_by
 * @property-read User|null $owner
 * @property-read Enrolment|null $enrolment
 * @property-read Cohort|null $cohort
 */
class SetaQuery extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['project_id', 'cohort_id', 'enrolment_id', 'raised_on', 'summary', 'owner_id', 'due_on', 'status', 'closed_on', 'closing_note', 'evidence_path', 'created_by'];

    protected $attributes = ['status' => 'open'];

    protected function casts(): array
    {
        return ['raised_on' => 'date', 'due_on' => 'date', 'closed_on' => 'date'];
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /** @return BelongsTo<Enrolment, $this> */
    public function enrolment(): BelongsTo
    {
        return $this->belongsTo(Enrolment::class);
    }

    /** @return BelongsTo<Cohort, $this> */
    public function cohort(): BelongsTo
    {
        return $this->belongsTo(Cohort::class);
    }
}
