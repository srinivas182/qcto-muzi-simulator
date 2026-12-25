<?php

declare(strict_types=1);

namespace App\Models;

use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * PE-1b: a simulator sent to a learner after class, to practise what was done in class.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $attendance_session_id
 * @property string $activity_id
 * @property string $enrolment_id
 * @property string|null $sent_by
 * @property Carbon $created_at
 */
class PracticeSend extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['attendance_session_id', 'activity_id', 'enrolment_id', 'sent_by'];

    /** @return BelongsTo<Activity, $this> */
    public function activity(): BelongsTo
    {
        return $this->belongsTo(Activity::class);
    }

    /** @return BelongsTo<User, $this> */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }
}
