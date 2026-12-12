<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * An SME's comment on HQ content (Sprint 6.4c).
 *
 * @property string $id
 * @property string $subject_type
 * @property string $subject_id
 * @property string|null $ref
 * @property string $body
 * @property string|null $author_id
 * @property string $author_name
 * @property Carbon|null $resolved_at
 * @property string|null $resolved_by
 * @property string|null $shot
 * @property Carbon $created_at
 */
class ContentComment extends Model
{
    use HasUuids;

    public const SUBJECTS = ['activity', 'task'];

    protected $fillable = ['subject_type', 'subject_id', 'ref', 'body', 'author_id', 'author_name', 'resolved_at', 'resolved_by', 'shot'];

    protected function casts(): array
    {
        return ['resolved_at' => 'datetime'];
    }
}
