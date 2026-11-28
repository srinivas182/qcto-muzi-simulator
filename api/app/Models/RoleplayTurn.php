<?php

declare(strict_types=1);

namespace App\Models;

use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One turn of an AI customer roleplay (Sprint 6.3b): what the learner said and how the AI customer answered.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $enrolment_id
 * @property string $activity_id
 * @property int $content_version
 * @property string $step_id
 * @property string $said
 * @property bool $ok
 * @property string $reply
 * @property string|null $feedback
 * @property Carbon $created_at
 */
class RoleplayTurn extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['enrolment_id', 'activity_id', 'content_version', 'step_id', 'said', 'ok', 'reply', 'feedback'];

    protected function casts(): array
    {
        return ['ok' => 'boolean', 'content_version' => 'integer'];
    }
}
