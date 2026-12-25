<?php

declare(strict_types=1);

namespace App\Models;

use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * PE-2b: an academy's own item on a practical checklist.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $assessment_task_id
 * @property string $item
 * @property string|null $added_by
 * @property Carbon|null $removed_at
 * @property string|null $removed_by
 * @property Carbon $created_at
 */
class PracticalChecklistItem extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['assessment_task_id', 'item', 'added_by', 'removed_at', 'removed_by'];

    protected function casts(): array
    {
        return ['removed_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function adder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'added_by');
    }
}
