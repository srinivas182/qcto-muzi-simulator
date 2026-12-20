<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * SF-4a-2: one unit standard of a legacy programme (platform catalogue, HQ-owned).
 *
 * @property string $id
 * @property string $programme_id
 * @property int $position
 * @property string $saqa_id
 * @property string $title
 * @property int|null $nqf_level
 * @property int|null $credits
 * @property string $kind fundamental · core · elective
 */
final class UnitStandard extends Model
{
    use HasUuids;

    protected $fillable = ['programme_id', 'position', 'saqa_id', 'title', 'nqf_level', 'credits', 'kind'];

    protected function casts(): array
    {
        return ['position' => 'integer', 'nqf_level' => 'integer', 'credits' => 'integer'];
    }
}
