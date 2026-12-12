<?php

declare(strict_types=1);

namespace App\Models;

use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Sprint C6b: a visitor who signed up free on an academy's Try page (a lead for the academy).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $programme_id
 * @property string $name
 * @property string $email
 * @property string $locale
 * @property string $consent_version
 * @property string $key_hash
 * @property Carbon|null $confirmed_at
 * @property Carbon $last_seen_at
 * @property Carbon $created_at
 * @property-read Programme $programme
 */
class PreviewSignup extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['programme_id', 'name', 'email', 'locale', 'consent_version', 'key_hash', 'confirmed_at', 'last_seen_at'];

    protected $hidden = ['key_hash'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['confirmed_at' => 'datetime', 'last_seen_at' => 'datetime'];
    }

    /** @return BelongsTo<Programme, $this> */
    public function programme(): BelongsTo
    {
        return $this->belongsTo(Programme::class);
    }

    /** @return HasMany<PreviewRun, $this> */
    public function runs(): HasMany
    {
        return $this->hasMany(PreviewRun::class, 'signup_id');
    }
}
