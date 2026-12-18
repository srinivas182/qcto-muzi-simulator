<?php

declare(strict_types=1);

namespace App\Models;

use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * U7-2a: one grant tranche of a project and the evidence the SETA pays it against.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $project_id
 * @property int $position
 * @property string $name
 * @property string|null $percent
 * @property int|null $amount_cents
 * @property Carbon|null $due_on
 * @property list<string> $evidence
 * @property list<string> $evidence_done
 * @property string $status open · claimed · paid
 * @property Carbon|null $claimed_on
 * @property Carbon|null $paid_on
 * @property Carbon|null $pack_downloaded_at U7-5a: when the claim pack was last made
 */
final class ProjectTranche extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['project_id', 'position', 'name', 'percent', 'amount_cents', 'due_on', 'evidence', 'evidence_done', 'status', 'claimed_on', 'paid_on', 'pack_downloaded_at'];

    protected function casts(): array
    {
        return ['evidence' => 'array', 'evidence_done' => 'array', 'due_on' => 'date', 'claimed_on' => 'date', 'paid_on' => 'date', 'pack_downloaded_at' => 'datetime', 'position' => 'integer', 'amount_cents' => 'integer'];
    }
}
