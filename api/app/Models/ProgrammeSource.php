<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A document from a programme's module pack (P1b), kept as source material. HQ only.
 *
 * @property string $id
 * @property string $programme_id
 * @property string|null $module
 * @property string $kind
 * @property string $filename
 * @property string|null $path
 * @property string $sha256
 * @property int $words
 * @property string $text
 */
class ProgrammeSource extends Model
{
    use HasUuids;

    protected $fillable = ['programme_id', 'module', 'kind', 'filename', 'path', 'sha256', 'words', 'text'];

    protected $hidden = ['text'];
}
