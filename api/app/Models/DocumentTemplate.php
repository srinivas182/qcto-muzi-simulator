<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * U7-1a: a document template. Official (HQ, tenant_id NULL) or a provider's own. Row-level security lets every
 * provider read official rows and only its own; scoping is done by App\Documents\TemplateLibrary, not a global
 * scope, because providers must see the shared rows too.
 *
 * @property string $id
 * @property string|null $tenant_id
 * @property string $kind
 * @property string $title
 * @property string|null $body
 * @property string|null $route
 * @property string $status draft · published · retired
 * @property string|null $based_on_id
 * @property string|null $suggestion_status pending · accepted · declined
 * @property string|null $suggestion_note
 * @property Carbon|null $suggested_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, DocumentTemplateVersion> $versions
 * @property-read Tenant|null $tenant
 */
final class DocumentTemplate extends Model
{
    use HasUuids;

    protected $fillable = ['tenant_id', 'kind', 'title', 'body', 'route', 'status', 'based_on_id', 'suggestion_status', 'suggestion_note', 'suggested_at'];

    protected function casts(): array
    {
        return ['suggested_at' => 'datetime'];
    }

    public function isOfficial(): bool
    {
        return $this->tenant_id === null;
    }

    /** @return HasMany<DocumentTemplateVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(DocumentTemplateVersion::class, 'template_id')->orderByDesc('number');
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
