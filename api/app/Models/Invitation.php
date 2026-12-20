<?php

declare(strict_types=1);

namespace App\Models;

use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $tenant_id
 * @property string $name
 * @property string|null $email
 * @property string|null $phone
 * @property string $role
 * @property string $token_hash
 * @property Carbon $expires_at
 * @property list<string>|null $centre_ids CS-1: the centres a staff member works in (null: every centre)
 * @property Carbon|null $accepted_at
 * @property Carbon|null $revoked_at
 * @property Carbon|null $email_sent_at
 * @property Carbon|null $email_failed_at
 * @property string|null $email_error
 * @property string|null $email_message_id
 * @property string|null $learner_id
 */
class Invitation extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['name', 'email', 'phone', 'role', 'token_hash', 'invited_by', 'expires_at', 'learner_id', 'centre_ids'];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
            'centre_ids' => 'array',
            'revoked_at' => 'datetime',
            'email_sent_at' => 'datetime',
            'email_failed_at' => 'datetime',
        ];
    }

    public function isUsable(): bool
    {
        return $this->accepted_at === null && $this->revoked_at === null && $this->expires_at->isFuture();
    }
}
