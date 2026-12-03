<?php

declare(strict_types=1);

namespace App\Models;

use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One provider's day in numbers (Sprint 9.1), for report trends.
 *
 * @property string $tenant_id
 * @property Carbon $day
 * @property int $active_learners
 * @property int $runs
 * @property int $passes
 * @property int $lessons
 * @property int $check_ins
 * @property int $marks
 * @property int $decisions
 * @property int $competent
 */
class DailyStat extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['day', 'active_learners', 'runs', 'passes', 'lessons', 'check_ins', 'marks', 'decisions', 'competent'];

    protected function casts(): array
    {
        return ['day' => 'date', 'active_learners' => 'integer', 'runs' => 'integer', 'passes' => 'integer', 'lessons' => 'integer', 'check_ins' => 'integer', 'marks' => 'integer', 'decisions' => 'integer', 'competent' => 'integer'];
    }
}
