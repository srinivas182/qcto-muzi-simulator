<?php

declare(strict_types=1);

namespace App\Models;

use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A learner's workplace placement (Sprint 5.3): where they work and who mentors them.
 *
 * @property string $id
 * @property string|null $company_id U7-2b: the contracting company record
 * @property string $tenant_id
 * @property string $enrolment_id
 * @property string $employer
 * @property string|null $site
 * @property string $mentor_name
 * @property string $mentor_phone
 * @property string|null $mentor_email
 * @property bool $mentor_no_email
 * @property string|null $mentor_user_id
 * @property string $confirm_by link · account
 * @property Carbon $starts_on
 * @property Carbon|null $ends_on
 * @property array<string, mixed>|null $mentor_evidence 5c-S: the signing record
 * @property string|null $mentor_signed_name SF-4b: the mentor's typed name on the Statement of Work Experience
 * @property Carbon|null $mentor_signed_at
 * @property string|null $mentor_signed_via link · account
 * @property int|null $mentor_signed_days confirmed days the signature covers
 * @property-read Enrolment $enrolment
 */
class Workplace extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['enrolment_id', 'employer', 'site', 'mentor_name', 'mentor_phone', 'mentor_email', 'mentor_no_email', 'mentor_user_id', 'confirm_by', 'starts_on', 'ends_on', 'created_by', 'company_id', 'mentor_signed_name', 'mentor_signed_at', 'mentor_signed_via', 'mentor_signed_days', 'mentor_evidence'];

    protected function casts(): array
    {
        return [
            'mentor_no_email' => 'boolean', 'starts_on' => 'date', 'ends_on' => 'date', 'mentor_signed_at' => 'datetime', 'mentor_evidence' => 'array'];
    }

    /** @return BelongsTo<Enrolment, $this> */
    public function enrolment(): BelongsTo
    {
        return $this->belongsTo(Enrolment::class);
    }
}
