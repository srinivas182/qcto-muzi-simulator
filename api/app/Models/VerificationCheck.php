<?php

declare(strict_types=1);

namespace App\Models;

use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * SF-4d: one ticked check of a class's moderation and verification readiness.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $cohort_id
 * @property string $key
 * @property bool $done
 * @property string|null $note
 * @property string|null $by
 * @property Carbon|null $updated_at
 */
class VerificationCheck extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['cohort_id', 'key', 'done', 'note', 'by'];

    protected function casts(): array
    {
        return ['done' => 'boolean'];
    }
}
