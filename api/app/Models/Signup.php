<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * CP-3: a new academy on its way in, from an HQ link (approved when submitted) or a public sign-up (HQ approves).
 * Platform-level: it has no academy until it is approved.
 *
 * @property string|null $admin_password OB-1: hashed until the admin account exists
 * @property string $id
 * @property string $source
 * @property string|null $token_hash
 * @property string $status
 * @property string $email
 * @property string|null $name
 * @property array<string, mixed> $academy
 * @property list<array{ref: string, name: string, town?: string|null}> $centres
 * @property list<array<string, mixed>> $cart
 * @property array<string, mixed>|null $quote
 * @property bool $on_account
 * @property bool $trial CP-5: started as a free trial
 * @property string|null $reason
 * @property string|null $created_tenant_id
 * @property string|null $created_by
 * @property string|null $decided_by
 * @property Carbon|null $submitted_at
 * @property Carbon|null $decided_at
 * @property Carbon|null $expires_at
 * @property Carbon|null $created_at
 * @property-read Tenant|null $tenant
 */
class Signup extends Model
{
    use HasUuids;

    public const HQ_LINK = 'hq_link';

    public const PUBLIC = 'public';

    public const INVITED = 'invited';

    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    protected $fillable = ['source', 'token_hash', 'status', 'email', 'name', 'academy', 'centres', 'cart', 'quote', 'on_account', 'trial', 'reason', 'created_tenant_id', 'created_by', 'decided_by', 'submitted_at', 'decided_at', 'expires_at', 'admin_password'];

    protected $hidden = ['token_hash', 'admin_password'];

    protected $attributes = ['on_account' => false, 'trial' => false, 'academy' => '{}', 'centres' => '[]', 'cart' => '[]'];

    protected function casts(): array
    {
        return ['academy' => 'array', 'centres' => 'array', 'cart' => 'array', 'quote' => 'array', 'on_account' => 'boolean', 'trial' => 'boolean',
            'submitted_at' => 'datetime', 'decided_at' => 'datetime', 'expires_at' => 'datetime'];
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'created_tenant_id');
    }
}
