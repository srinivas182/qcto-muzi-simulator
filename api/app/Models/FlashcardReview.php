<?php

declare(strict_types=1);

namespace App\Models;

use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One flashcard review made on a phone or the web (Sprint W4.1).
 *
 * @property string $enrolment_id
 * @property string $client_id
 * @property string $card
 * @property string $grade again · good
 * @property Carbon $reviewed_at
 */
class FlashcardReview extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['enrolment_id', 'client_id', 'card', 'grade', 'reviewed_at'];

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime'];
    }
}
