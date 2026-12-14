<?php

declare(strict_types=1);

namespace App\Models;

use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Sprint J1: one practice test or recap checkpoint a learner finished. Never counts towards competence.
 *
 * @property string $id
 * @property string $enrolment_id
 * @property string $kind practice · recap
 * @property int $unit
 * @property int $score
 * @property int $questions
 * @property list<string> $wrong
 * @property string|null $outcome P5-1: the outcome a mastery quiz proves
 * @property Carbon $created_at
 */
class PracticeRun extends Model
{
    use BelongsToTenant, HasUuids;

    public const UPDATED_AT = null;

    protected $fillable = ['enrolment_id', 'kind', 'unit', 'score', 'questions', 'wrong', 'outcome'];

    protected function casts(): array
    {
        return ['wrong' => 'array', 'unit' => 'integer', 'score' => 'integer', 'questions' => 'integer'];
    }
}
