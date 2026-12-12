<?php

declare(strict_types=1);

namespace App\Models;

use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Sprint C6b: a free sign-up's best practice result on one job (by simulator code). A preview, not a QCTO result.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $signup_id
 * @property string $activity_code
 * @property int $best_score
 * @property int $stars
 * @property int $plays
 */
class PreviewRun extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['signup_id', 'activity_code', 'best_score', 'stars', 'plays'];
}
