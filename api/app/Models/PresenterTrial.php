<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Sprint A3: one topic made at both presenter services, for a blind side-by-side choice.
 *
 * @property string $id
 * @property string $title
 * @property string $script
 * @property string $presenter thandi · sipho
 * @property array<string, array{status: string, ref?: string|null, asset_id?: string|null, uploaded?: bool}> $sides
 * @property string $a_is heygen · synthesia
 * @property string|null $choice heygen · synthesia
 * @property string|null $comment
 * @property Carbon|null $chosen_at
 * @property string|null $created_by
 * @property Carbon $created_at
 */
class PresenterTrial extends Model
{
    use HasUuids;

    protected $fillable = ['title', 'script', 'presenter', 'sides', 'a_is', 'choice', 'comment', 'chosen_at', 'created_by'];

    protected function casts(): array
    {
        return ['sides' => 'array', 'chosen_at' => 'datetime'];
    }
}
