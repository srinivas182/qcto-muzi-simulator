<?php

declare(strict_types=1);

namespace App\Models;

use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * SEC-1a: a device someone has signed in on (see KnownDevices).
 *
 * @property string $id
 * @property string|null $tenant_id
 * @property string $user_id
 * @property string $device_key
 * @property string $name
 * @property string $client
 * @property string|null $last_ip
 * @property Carbon $first_seen_at
 * @property Carbon $last_seen_at
 * @property string|null $secure_token_hash
 * @property Carbon|null $secure_expires_at
 * @property string|null $trust_hash
 * @property Carbon|null $trusted_until
 */
class UserDevice extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['tenant_id', 'user_id', 'device_key', 'name', 'client', 'last_ip', 'first_seen_at', 'last_seen_at'];

    protected $hidden = ['secure_token_hash', 'trust_hash'];

    /** HQ staff have no tenant. */
    public static function allowsPlatformRows(): bool
    {
        return true;
    }

    protected function casts(): array
    {
        return ['first_seen_at' => 'datetime', 'last_seen_at' => 'datetime', 'secure_expires_at' => 'datetime', 'trusted_until' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
