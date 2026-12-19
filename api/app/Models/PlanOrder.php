<?php

declare(strict_types=1);

namespace App\Models;

use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * CP-3: one cart an academy bought (new centres, seats per centre, bundles) behind one invoice.
 *
 * @property string $id
 * @property string $tenant_id
 * @property list<array<string, mixed>> $cart
 * @property list<array<string, mixed>> $lines
 * @property Carbon $renews_on
 * @property string $status
 * @property array{centres?: array<string, string>, pools?: list<string>}|null $opened
 * @property string|null $ordered_by
 */
class PlanOrder extends Model
{
    use BelongsToTenant, HasUuids;

    public const PENDING = 'pending';

    public const PAID = 'paid';

    public const CANCELLED = 'cancelled';

    protected $fillable = ['cart', 'lines', 'renews_on', 'status', 'opened', 'ordered_by'];

    protected $attributes = ['status' => self::PENDING];

    protected function casts(): array
    {
        return ['cart' => 'array', 'lines' => 'array', 'opened' => 'array', 'renews_on' => 'date'];
    }
}
