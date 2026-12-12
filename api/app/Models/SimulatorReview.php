<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * An expert's review of one published simulator (Sprint V1).
 *
 * @property string $activity_id
 * @property string $status in_review · changes · validated
 * @property int $content_version
 * @property string|null $by_id
 * @property string|null $by_name
 * @property Carbon|null $decided_at
 * @property string|null $note
 */
class SimulatorReview extends Model
{
    public const IN_REVIEW = 'in_review';

    public const CHANGES = 'changes';

    public const VALIDATED = 'validated';

    protected $primaryKey = 'activity_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['activity_id', 'status', 'content_version', 'by_id', 'by_name', 'decided_at', 'note'];

    protected function casts(): array
    {
        return ['decided_at' => 'datetime', 'content_version' => 'integer'];
    }
}
