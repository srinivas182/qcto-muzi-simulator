<?php

declare(strict_types=1);

namespace App\Models;

use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * U7-1b: a document filled from a template version. Final documents never change; a correction replaces them.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $version_id
 * @property string|null $enrolment_id
 * @property string|null $project_id U7-5a: a project's own document (monitoring report, claim cover)
 * @property string|null $subject U7-5a: report_1 · tranche:<id>
 * @property string $number
 * @property string $status draft · final · replaced
 * @property string|null $file_path
 * @property array<string, string|null> $values
 * @property list<string> $missing
 * @property string|null $replaced_by_id
 * @property string|null $generated_by
 * @property Carbon|null $created_at
 * @property-read DocumentTemplateVersion $version
 */
final class GeneratedDocument extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['tenant_id', 'version_id', 'enrolment_id', 'project_id', 'subject', 'number', 'status', 'file_path', 'values', 'missing', 'replaced_by_id', 'generated_by'];

    protected function casts(): array
    {
        return ['values' => 'array', 'missing' => 'array'];
    }

    /** @return BelongsTo<DocumentTemplateVersion, $this> */
    public function version(): BelongsTo
    {
        return $this->belongsTo(DocumentTemplateVersion::class, 'version_id');
    }
}
