<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * U7-1b: one field of a template version and what fills it.
 *
 * @property string $id
 * @property string|null $tenant_id
 * @property string $version_id
 * @property int $position
 * @property string $label
 * @property string $kind text · date · signature
 * @property string|null $source
 * @property string|null $suggested
 * @property bool $required
 * @property bool $locked
 * @property array<string, mixed> $anchor
 */
final class DocumentTemplateField extends Model
{
    use HasUuids;

    protected $fillable = ['tenant_id', 'version_id', 'position', 'label', 'kind', 'source', 'suggested', 'required', 'locked', 'anchor'];

    protected function casts(): array
    {
        return ['anchor' => 'array', 'required' => 'boolean', 'locked' => 'boolean', 'position' => 'integer'];
    }
}
