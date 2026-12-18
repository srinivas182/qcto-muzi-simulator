<?php

declare(strict_types=1);

namespace App\Models;

use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * U7-6: one paid add-on use (a Home Affairs check, an SMS or a WhatsApp message), billed monthly.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $kind home_affairs · sms · whatsapp
 * @property string|null $purpose code · reminder · check
 * @property Carbon $occurred_on
 */
class UsageEvent extends Model
{
    use BelongsToTenant, HasUuids;

    public const UPDATED_AT = null;

    protected $fillable = ['kind', 'purpose', 'occurred_on'];

    protected function casts(): array
    {
        return ['occurred_on' => 'date'];
    }
}
