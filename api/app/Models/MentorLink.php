<?php

declare(strict_types=1);

namespace App\Models;

use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A mentor's confirmation link (Sprint 5.3b). Only the hash of the token is stored.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $workplace_id
 * @property string $token_hash
 * @property Carbon $expires_at
 * @property Carbon|null $revoked_at
 * @property Carbon|null $last_used_at
 * @property string|null $channel
 * @property-read Workplace $workplace
 */
class MentorLink extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['workplace_id', 'token_hash', 'expires_at', 'revoked_at', 'last_used_at', 'channel', 'created_by'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'revoked_at' => 'datetime', 'last_used_at' => 'datetime'];
    }

    /** @return BelongsTo<Workplace, $this> */
    public function workplace(): BelongsTo
    {
        return $this->belongsTo(Workplace::class);
    }
}
