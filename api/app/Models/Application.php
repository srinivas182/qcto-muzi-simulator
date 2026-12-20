<?php

declare(strict_types=1);

namespace App\Models;

use App\Centres\LimitedToCentres;
use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An application made on a provider's public website (Sprint 10.1).
 *
 * @property string $id
 * @property string|null $id_document_path U7-3a: the ID photo (encrypted)
 * @property string|null $certified_copy_path
 * @property string|null $cv_path 20 Dec 2026: an optional CV (encrypted file)
 * @property Carbon|null $certified_on
 * @property array<string, mixed>|null $checks
 * @property string|null $submitted_ip
 * @property string $tenant_id
 * @property string $programme_id
 * @property string|null $centre_id
 * @property string $first_names
 * @property string $surname
 * @property string $id_type
 * @property string $id_number_encrypted
 * @property string $id_number_hash
 * @property string $id_last4
 * @property string $phone
 * @property string|null $email
 * @property string|null $start
 * @property string|null $highest_grade
 * @property string|null $heard_from
 * @property string $locale
 * @property string $consent_version
 * @property string $status new · contacted · accepted · waitlist · declined
 * @property string|null $note
 * @property string|null $learner_id
 * @property string|null $enrolment_id
 * @property string|null $decided_by
 * @property Carbon|null $decided_at
 * @property Carbon $created_at
 * @property string|null $opening_id OB-7: applied through a learnership opening's link
 * @property string|null $project_id OB-7: the SETA project of that opening
 * @property Carbon|null $cv_share_consent_at OB-7: agreed to share the CV with the host company
 * @property-read Opening|null $opening
 * @property-read Programme $programme
 * @property-read Centre|null $centre
 */
class Application extends Model
{
    use BelongsToTenant, HasUuids;

    /** CS-2: only the centres the signed-in person works in (see App\Centres\CentreLimit). */
    protected static function booted(): void
    {
        static::addGlobalScope('centre', LimitedToCentres::byColumn());
    }

    public const STATUSES = ['new', 'contacted', 'accepted', 'waitlist', 'declined'];

    protected $fillable = ['programme_id', 'centre_id', 'first_names', 'surname', 'id_type', 'id_number_encrypted', 'id_number_hash', 'id_last4', 'phone', 'email', 'start',
        'highest_grade', 'heard_from', 'locale', 'consent_version', 'status', 'note', 'learner_id', 'enrolment_id', 'decided_by', 'decided_at',
        'id_document_path', 'certified_copy_path', 'certified_on', 'checks', 'submitted_ip', 'cv_path', 'opening_id', 'project_id', 'cv_share_consent_at'];

    protected $hidden = ['id_number_encrypted', 'id_number_hash'];

    protected function casts(): array
    {
        return ['decided_at' => 'datetime', 'certified_on' => 'date', 'checks' => 'array', 'cv_share_consent_at' => 'datetime'];
    }

    /** @return BelongsTo<Opening, $this> */
    public function opening(): BelongsTo
    {
        return $this->belongsTo(Opening::class);
    }

    /** @return BelongsTo<Programme, $this> */
    public function programme(): BelongsTo
    {
        return $this->belongsTo(Programme::class);
    }

    /** @return BelongsTo<Centre, $this> */
    public function centre(): BelongsTo
    {
        return $this->belongsTo(Centre::class);
    }
}
