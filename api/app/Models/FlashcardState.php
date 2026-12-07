<?php

declare(strict_types=1);

namespace App\Models;

use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Where one learner is with one flashcard (Sprint W4.1): its Leitner box and the day it is due again.
 *
 * @property string $enrolment_id
 * @property string $card
 * @property int $box
 * @property Carbon $due_on
 * @property int $reps
 * @property int $lapses
 * @property Carbon|null $last_reviewed_at
 */
class FlashcardState extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['enrolment_id', 'card', 'box', 'due_on', 'reps', 'lapses', 'last_reviewed_at'];

    protected function casts(): array
    {
        return ['box' => 'integer', 'due_on' => 'date', 'reps' => 'integer', 'lapses' => 'integer', 'last_reviewed_at' => 'datetime'];
    }
}
