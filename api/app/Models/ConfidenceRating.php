<?php

declare(strict_types=1);

namespace App\Models;

use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * P5-2: how sure a learner feels about one outcome (1 not sure, 2 quite sure, 3 sure).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $enrolment_id
 * @property string $outcome
 * @property int $level
 */
class ConfidenceRating extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['enrolment_id', 'outcome', 'level'];

    protected function casts(): array
    {
        return ['level' => 'integer'];
    }
}
