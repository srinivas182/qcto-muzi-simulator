<?php

declare(strict_types=1);

namespace App\Models;

use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * U2-2: one attempt at the mid-course or final assessment.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $enrolment_id
 * @property string $stage mid · final
 * @property int $attempt
 * @property list<array{key: string, unit: int}> $paper Part A: the questions drawn, with their unit
 * @property list<array{id: string, unit: int, title: string}> $jobs Part B: the unseen real jobs
 * @property Carbon $started_at
 * @property Carbon $deadline_at
 * @property array<string, array{0: int, 1: int}>|null $part_a unit → [right, asked]
 * @property list<array{key: string, unit: int, choice: int|null, right: bool}>|null $answers U5-4a: every Part A answer
 * @property int|null $a_score
 * @property Carbon|null $a_submitted_at
 * @property array<string, array{score: int|null, passed: bool, seconds: int|null}>|null $part_b job id → its best real job in the window
 * @property int|null $b_score
 * @property int|null $score
 * @property bool|null $passed
 * @property Carbon|null $finished_at
 * @property-read Enrolment $enrolment
 */
class CourseAssessment extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['enrolment_id', 'stage', 'attempt', 'paper', 'jobs', 'started_at', 'deadline_at', 'part_a', 'answers', 'a_score', 'a_submitted_at', 'part_b', 'b_score', 'score', 'passed', 'finished_at'];

    protected function casts(): array
    {
        return ['paper' => 'array', 'jobs' => 'array', 'part_a' => 'array', 'part_b' => 'array', 'answers' => 'array', 'passed' => 'boolean',
            'started_at' => 'datetime', 'deadline_at' => 'datetime', 'a_submitted_at' => 'datetime', 'finished_at' => 'datetime'];
    }

    /** @return BelongsTo<Enrolment, $this> */
    public function enrolment(): BelongsTo
    {
        return $this->belongsTo(Enrolment::class);
    }
}
