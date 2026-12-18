<?php

declare(strict_types=1);

namespace App\Models;

use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * U7-3b: a time an interviewer (company or provider) offers.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string|null $project_id
 * @property string|null $company_id
 * @property Carbon $starts_at
 * @property int $minutes
 * @property string $place
 * @property int $capacity
 * @property string|null $created_by
 */
final class InterviewSlot extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['project_id', 'company_id', 'starts_at', 'minutes', 'place', 'capacity', 'created_by'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'minutes' => 'integer', 'capacity' => 'integer'];
    }
}
