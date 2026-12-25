<?php

declare(strict_types=1);

namespace App\Models;

use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * PE-1a: the facilitator's record of one learner's real work in a live class.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $attendance_session_id
 * @property string $enrolment_id
 * @property string|null $assessment_task_id
 * @property string $status
 * @property string|null $note
 * @property list<array{item: string, met: bool, academy?: bool}>|null $checklist
 * @property int $try
 * @property list<string> $flags
 * @property string|null $recorded_by
 * @property array<string, mixed> $capture
 * @property int|null $distance_m
 * @property string|null $client_id
 * @property string|null $withdrawn_reason
 * @property array<string, mixed>|null $withdrawn_capture
 * @property Carbon $created_at
 * @property-read Enrolment $enrolment
 * @property-read AssessmentTask|null $task
 * @property-read User|null $recorder
 */
class PracticalRecord extends Model
{
    use BelongsToTenant, HasUuids;

    /** What a facilitator can record for a learner in class. */
    public const STATUSES = ['done', 'done_with_help', 'not_yet', 'not_today', 'note'];

    public const EVIDENCE = ['done', 'done_with_help'];

    protected $fillable = ['attendance_session_id', 'enrolment_id', 'assessment_task_id', 'status', 'note', 'checklist', 'try', 'flags', 'recorded_by', 'capture', 'distance_m', 'client_id', 'withdrawn_reason', 'withdrawn_capture'];

    protected function casts(): array
    {
        return ['checklist' => 'array', 'flags' => 'array', 'capture' => 'array', 'withdrawn_capture' => 'array', 'try' => 'integer', 'distance_m' => 'integer'];
    }

    /** @return BelongsTo<Enrolment, $this> */
    public function enrolment(): BelongsTo
    {
        return $this->belongsTo(Enrolment::class);
    }

    /** @return BelongsTo<AssessmentTask, $this> */
    public function task(): BelongsTo
    {
        return $this->belongsTo(AssessmentTask::class, 'assessment_task_id');
    }

    /** @return BelongsTo<User, $this> */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /** @return BelongsToMany<PracticalPhoto, $this> */
    public function photos(): BelongsToMany
    {
        return $this->belongsToMany(PracticalPhoto::class, 'practical_photo_record')->withPivot('tenant_id');
    }

    /** @return HasMany<PracticalReply, $this> */
    public function replies(): HasMany
    {
        return $this->hasMany(PracticalReply::class)->orderBy('created_at');
    }

    /**
     * The checklist as ticks in the task's order (what the screens show).
     *
     * @return list<bool>|null
     */
    public function ticks(): ?array
    {
        return $this->checklist === null ? null : array_map(fn (array $row): bool => (bool) $row['met'], $this->checklist);
    }
}
