<?php

declare(strict_types=1);

namespace App\Models;

use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Sprint A4: which trainer presents which programme in an academy.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $programme_id
 * @property string $presenter_id
 */
class PresenterProgramme extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['programme_id', 'presenter_id'];
}
