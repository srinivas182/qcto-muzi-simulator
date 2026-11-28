<?php

declare(strict_types=1);

namespace App\Models;

use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One item of internal moderation (Sprint 5.4): a sampled judgement, or a learner's appeal.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $subject_type decision · sitting
 * @property string $subject_id
 * @property string $enrolment_id
 * @property string|null $assessor_id
 * @property string $reason not_yet · new_assessor · random · appeal
 * @property string|null $appeal_text
 * @property string $status open · agreed · sent_back
 * @property string|null $moderator_id
 * @property string|null $note
 * @property Carbon|null $decided_at
 * @property Carbon $created_at
 * @property-read Enrolment $enrolment
 * @property-read User|null $assessor
 * @property-read User|null $moderator
 */
class Moderation extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['subject_type', 'subject_id', 'enrolment_id', 'assessor_id', 'reason', 'appeal_text', 'status', 'moderator_id', 'note', 'decided_at'];

    protected $attributes = ['status' => 'open'];

    protected function casts(): array
    {
        return ['decided_at' => 'datetime'];
    }

    /** @return BelongsTo<Enrolment, $this> */
    public function enrolment(): BelongsTo
    {
        return $this->belongsTo(Enrolment::class);
    }

    /** @return BelongsTo<User, $this> */
    public function assessor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assessor_id');
    }

    /** @return BelongsTo<User, $this> */
    public function moderator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'moderator_id');
    }
}
