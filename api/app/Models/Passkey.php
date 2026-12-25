<?php

declare(strict_types=1);

namespace App\Models;

use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * SEC-1c: a passkey; the public key only.
 *
 * @property string $id
 * @property string|null $tenant_id
 * @property string $user_id
 * @property string $credential_id
 * @property string $public_key
 * @property int $sign_count
 * @property string $rp_id
 * @property string $name
 * @property Carbon|null $last_used_at
 * @property Carbon|null $created_at
 */
class Passkey extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['tenant_id', 'user_id', 'credential_id', 'public_key', 'sign_count', 'rp_id', 'name'];

    protected $hidden = ['public_key'];

    public static function allowsPlatformRows(): bool
    {
        return true;
    }

    protected function casts(): array
    {
        return ['sign_count' => 'integer', 'last_used_at' => 'datetime'];
    }
}
