<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * LP-2: a question a visitor asked "Ask Julo" on the platform website, and the answer (platform-level, nothing about
 * the visitor).
 *
 * @property string $id
 * @property string $question
 * @property string|null $answer
 * @property bool $answered
 * @property Carbon $created_at
 */
final class WebsiteQuestion extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $fillable = ['question', 'answer', 'answered'];

    protected function casts(): array
    {
        return ['answered' => 'boolean', 'created_at' => 'datetime'];
    }
}
