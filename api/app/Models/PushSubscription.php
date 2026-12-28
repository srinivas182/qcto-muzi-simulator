<?php

declare(strict_types=1);

namespace App\Models;

use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * PUSH-1: one browser that agreed to receive notifications for a learner (web push, no app).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $learner_id
 * @property string|null $user_id
 * @property string|null $device_id
 * @property string $endpoint
 * @property string $endpoint_hash
 * @property string $p256dh
 * @property string $auth
 * @property Carbon|null $last_sent_at
 */
class PushSubscription extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['learner_id', 'user_id', 'device_id', 'endpoint', 'endpoint_hash', 'p256dh', 'auth', 'last_sent_at'];

    protected $hidden = ['endpoint', 'p256dh', 'auth'];

    protected function casts(): array
    {
        return ['last_sent_at' => 'datetime'];
    }
}
