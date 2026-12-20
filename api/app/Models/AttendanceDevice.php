<?php

declare(strict_types=1);

namespace App\Models;

use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A learner's phone registered for check-in (5c-4). Only the public key is kept; the private key never leaves the
 * phone. One active phone per learner; a new phone waits for a facilitator's approval.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $learner_id
 * @property string $public_key
 * @property string|null $browser_id
 * @property string|null $label
 * @property string $status pending · active · declined · revoked
 * @property string|null $note
 * @property string|null $decided_by
 * @property Carbon|null $decided_at
 * @property Carbon|null $last_used_at
 * @property array<string, mixed>|null $evidence
 * @property Carbon $created_at
 * @property-read Learner $learner
 */
class AttendanceDevice extends Model
{
    use BelongsToTenant, HasUuids;

    public const PENDING = 'pending';

    public const ACTIVE = 'active';

    protected $fillable = ['learner_id', 'public_key', 'browser_id', 'label', 'status', 'note', 'decided_by', 'decided_at', 'last_used_at', 'evidence'];

    protected $hidden = ['public_key'];

    protected function casts(): array
    {
        return ['evidence' => 'array', 'decided_at' => 'datetime', 'last_used_at' => 'datetime'];
    }

    /** @return BelongsTo<Learner, $this> */
    public function learner(): BelongsTo
    {
        return $this->belongsTo(Learner::class);
    }
}
