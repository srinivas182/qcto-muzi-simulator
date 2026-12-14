<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * P2d: a coding practice job made by AI from a published job and proven by the code runner. Programme content only.
 *
 * @property string $id
 * @property string $activity_id
 * @property string $language
 * @property list<string> $targets
 * @property array<string, mixed> $content
 * @property int $content_version
 * @property int $served
 * @property Carbon|null $retired_at
 */
class PracticeJob extends Model
{
    use HasUuids;

    protected $fillable = ['activity_id', 'language', 'targets', 'content', 'content_version', 'served', 'retired_at'];

    protected function casts(): array
    {
        return ['targets' => 'array', 'content' => 'array', 'content_version' => 'integer', 'served' => 'integer', 'retired_at' => 'datetime'];
    }
}
