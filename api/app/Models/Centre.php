<?php

declare(strict_types=1);

namespace App\Models;

use App\Centres\LimitedToCentres;
use App\Tenancy\Concerns\BelongsToTenant;
use Database\Factories\CentreFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * A training centre / campus of a provider. Used later for geofenced attendance.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $name
 * @property string|null $code
 * @property int $geofence_radius_m
 * @property string|null $address
 * @property string|null $phone SF-3a: shown on documents for this centre
 * @property string|null $email SF-3a
 * @property Carbon|null $plan_until CP-2: the centre plan is paid up to this date
 * @property array<string, mixed>|null $page WT-4: the centre's page on the academy website
 */
class Centre extends Model
{
    /** @use HasFactory<CentreFactory> */
    use BelongsToTenant, HasFactory, HasUuids, SoftDeletes;

    /** CS-2: only the centres the signed-in person works in (see App\Centres\CentreLimit). */
    protected static function booted(): void
    {
        static::addGlobalScope('centre', LimitedToCentres::byColumn('id', picker: false));
    }

    protected $fillable = ['name', 'code', 'address', 'latitude', 'longitude', 'geofence_radius_m', 'plan_until', 'phone', 'email'];

    protected function casts(): array
    {
        return [
            'page' => 'array',
            'latitude' => 'float',
            'longitude' => 'float',
            'geofence_radius_m' => 'integer',
            'plan_until' => 'date',
        ];
    }
}
