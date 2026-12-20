<?php

declare(strict_types=1);

namespace App\Models;

use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * 5c-3: a learner's request to correct their name (as on their ID); staff approve or decline.
 *
 * @property string $id
 * @property string $learner_id
 * @property string $first_names
 * @property string $surname
 * @property string $reason
 * @property string $status pending · done · declined
 * @property string|null $decided_by
 * @property Carbon|null $decided_at
 * @property string|null $note
 * @property Carbon $created_at
 * @property-read Learner $learner
 */
class NameRequest extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['learner_id', 'first_names', 'surname', 'reason', 'status', 'decided_by', 'decided_at', 'note'];

    protected function casts(): array
    {
        return ['decided_at' => 'datetime'];
    }

    /** @return BelongsTo<Learner, $this> */
    public function learner(): BelongsTo
    {
        return $this->belongsTo(Learner::class);
    }
}
