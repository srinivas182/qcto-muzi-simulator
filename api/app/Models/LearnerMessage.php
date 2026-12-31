<?php

declare(strict_types=1);

namespace App\Models;

use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * U5-1b: a short message from a facilitator to one learner (one enrolment).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $enrolment_id
 * @property string|null $from_user_id
 * @property string $body
 * @property Carbon|null $read_at
 * @property Carbon $created_at
 * @property-read Enrolment $enrolment
 * @property-read User|null $from
 */
class LearnerMessage extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['enrolment_id', 'from_user_id', 'body', 'read_at', 'kind'];

    protected function casts(): array
    {
        return ['read_at' => 'datetime'];
    }

    /** @return BelongsTo<Enrolment, $this> */
    public function enrolment(): BelongsTo
    {
        return $this->belongsTo(Enrolment::class);
    }

    /** @return BelongsTo<User, $this> */
    public function from(): BelongsTo
    {
        return $this->belongsTo(User::class, 'from_user_id');
    }
}
