<?php

declare(strict_types=1);

namespace App\Models;

use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Sprint A4: a trainer presenter's version of one lesson intro, for one academy.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $presenter_id
 * @property string $activity_id
 * @property string $block_id
 * @property string $script_hash
 * @property string $status making · ready · failed
 * @property string|null $ref
 * @property string|null $asset_id
 */
class PresenterVideo extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['presenter_id', 'activity_id', 'block_id', 'script_hash', 'status', 'ref', 'asset_id'];
}
