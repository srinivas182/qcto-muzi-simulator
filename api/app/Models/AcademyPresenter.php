<?php

declare(strict_types=1);

namespace App\Models;

use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Sprint A4: one of an academy's trainers as a lesson presenter, with the trainer's signed consent.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $name
 * @property string|null $role_title
 * @property string $status pending · active · withdrawn · expired
 * @property string|null $service heygen · synthesia
 * @property string|null $look
 * @property string $consent_path
 * @property string $consent_name
 * @property Carbon $consent_signed_on
 * @property Carbon|null $consent_expires_on
 * @property string|null $created_by
 * @property Carbon|null $activated_at
 * @property Carbon|null $withdrawn_at
 * @property string|null $withdrawn_reason
 * @property Carbon|null $copy_deleted_at
 * @property Carbon $created_at
 */
class AcademyPresenter extends Model
{
    use BelongsToTenant, HasUuids;

    public const STATUSES = ['pending', 'active', 'withdrawn', 'expired'];

    protected $fillable = ['name', 'role_title', 'status', 'service', 'look', 'consent_path', 'consent_name', 'consent_signed_on', 'consent_expires_on', 'created_by', 'activated_at', 'withdrawn_at', 'withdrawn_reason', 'copy_deleted_at'];

    protected $hidden = ['consent_path', 'look'];

    protected function casts(): array
    {
        return ['consent_signed_on' => 'date', 'consent_expires_on' => 'date', 'activated_at' => 'datetime', 'withdrawn_at' => 'datetime', 'copy_deleted_at' => 'datetime'];
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }
}
