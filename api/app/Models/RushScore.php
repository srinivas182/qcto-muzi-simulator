<?php

declare(strict_types=1);

namespace App\Models;

use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A learner's best rush-hour score in one enrolment (W6.3).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $enrolment_id
 * @property int $best
 * @property int $plays
 */
class RushScore extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['enrolment_id', 'best', 'plays'];
}
