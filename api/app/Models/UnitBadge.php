<?php

declare(strict_types=1);

namespace App\Models;

use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * J2: a unit completed on the learning path (a practice milestone, not a QCTO result).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $enrolment_id
 * @property int $unit
 * @property string $title
 * @property int|null $credits
 * @property string $token
 * @property Carbon $issued_at
 * @property Carbon|null $hidden_at
 * @property-read Enrolment $enrolment
 */
class UnitBadge extends Model
{
    use BelongsToTenant, HasUuids;

    public $timestamps = false;

    protected $fillable = ['enrolment_id', 'unit', 'title', 'credits', 'token', 'issued_at', 'hidden_at'];

    protected function casts(): array
    {
        return ['unit' => 'integer', 'credits' => 'integer', 'issued_at' => 'datetime', 'hidden_at' => 'datetime'];
    }

    /** @return BelongsTo<Enrolment, $this> */
    public function enrolment(): BelongsTo
    {
        return $this->belongsTo(Enrolment::class);
    }
}
