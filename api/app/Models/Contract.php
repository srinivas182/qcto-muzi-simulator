<?php

declare(strict_types=1);

namespace App\Models;

use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * U7-3c: the documents a learner, employer and provider sign together.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $enrolment_id
 * @property string $status signing · signed · cancelled
 * @property list<string> $kinds
 * @property list<string>|null $final_ids
 * @property string|null $started_by
 * @property Carbon|null $signed_at
 * @property Carbon|null $created_at
 * @property-read Enrolment $enrolment
 * @property-read Collection<int, SignatureRequest> $requests
 */
final class Contract extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['enrolment_id', 'status', 'kinds', 'final_ids', 'started_by', 'signed_at'];

    protected function casts(): array
    {
        return ['kinds' => 'array', 'final_ids' => 'array', 'signed_at' => 'datetime'];
    }

    /** @return BelongsTo<Enrolment, $this> */
    public function enrolment(): BelongsTo
    {
        return $this->belongsTo(Enrolment::class);
    }

    /** @return HasMany<SignatureRequest, $this> */
    public function requests(): HasMany
    {
        return $this->hasMany(SignatureRequest::class);
    }
}
