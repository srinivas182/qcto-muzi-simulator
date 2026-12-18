<?php

declare(strict_types=1);

namespace App\Models;

use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * U7-2b: one company contact's access to one project, until an end date.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $company_id
 * @property string $project_id
 * @property string|null $invitation_id
 * @property string|null $user_id
 * @property string $name
 * @property Carbon $ends_on
 * @property Carbon|null $revoked_at
 * @property Carbon|null $warned_at
 * @property string|null $created_by
 * @property-read Company $company
 * @property-read Project $project
 */
final class CompanyAccess extends Model
{
    use BelongsToTenant, HasUuids;

    protected $table = 'company_access';

    protected $fillable = ['company_id', 'project_id', 'invitation_id', 'user_id', 'name', 'ends_on', 'revoked_at', 'warned_at', 'created_by'];

    protected function casts(): array
    {
        return ['ends_on' => 'date', 'revoked_at' => 'datetime', 'warned_at' => 'datetime'];
    }

    public function isOpen(): bool
    {
        return $this->revoked_at === null && $this->ends_on->gte(today());
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
