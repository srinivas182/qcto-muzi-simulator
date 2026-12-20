<?php

declare(strict_types=1);

namespace App\Models;

use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * SF-4a-1: an assessor's or moderator's SETA registration at this academy.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $user_id
 * @property string $role assessor · moderator
 * @property string $seta
 * @property string|null $registration_number
 * @property string|null $scope
 * @property Carbon|null $expires_on
 * @property string|null $letter_path
 * @property string|null $sla_path
 * @property Carbon|null $sla_signed_on
 * @property string|null $updated_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class PractitionerRegistration extends Model
{
    use BelongsToTenant, HasUuids;

    public const ROLES = ['assessor', 'moderator'];

    protected $fillable = ['user_id', 'role', 'seta', 'registration_number', 'scope', 'expires_on', 'letter_path', 'sla_path', 'sla_signed_on', 'updated_by'];

    protected function casts(): array
    {
        return ['expires_on' => 'date', 'sla_signed_on' => 'date'];
    }
}
