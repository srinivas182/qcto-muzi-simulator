<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * U7-1a: one uploaded file of a template. Never changed once published; a change is a new version.
 *
 * @property string $id
 * @property string|null $tenant_id
 * @property string $template_id
 * @property int $number
 * @property string $file_path
 * @property string $file_name
 * @property string $file_type docx · pdf
 * @property string $sha256
 * @property int $size
 * @property string|null $note
 * @property Carbon|null $starts_on
 * @property bool $required_change
 * @property bool $is_starter
 * @property Carbon|null $published_at
 * @property string|null $published_by
 * @property string|null $uploaded_by
 * @property Carbon|null $created_at
 * @property-read DocumentTemplate $template
 */
final class DocumentTemplateVersion extends Model
{
    use HasUuids;

    protected $fillable = ['tenant_id', 'template_id', 'number', 'file_path', 'file_name', 'file_type', 'sha256', 'size', 'note', 'starts_on',
        'required_change', 'is_starter', 'published_at', 'published_by', 'uploaded_by'];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'published_at' => 'datetime', 'required_change' => 'boolean', 'is_starter' => 'boolean', 'number' => 'integer', 'size' => 'integer'];
    }

    /** @return BelongsTo<DocumentTemplate, $this> */
    public function template(): BelongsTo
    {
        return $this->belongsTo(DocumentTemplate::class, 'template_id');
    }
}
