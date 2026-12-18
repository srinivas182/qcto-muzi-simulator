<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * U6-1: the class tasks of one outcome of a programme (see App\Programmes\ClassTasks).
 *
 * @property string $id
 * @property string $programme_id
 * @property string $outcome_code
 * @property list<array<string, mixed>> $tasks
 * @property list<string> $sources
 * @property string|null $reason
 */
final class ClassTask extends Model
{
    use HasUuids;

    protected $fillable = ['programme_id', 'outcome_code', 'tasks', 'sources', 'reason'];

    protected function casts(): array
    {
        return ['tasks' => 'array', 'sources' => 'array'];
    }
}
