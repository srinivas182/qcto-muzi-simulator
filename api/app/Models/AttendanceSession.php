<?php

declare(strict_types=1);

namespace App\Models;

use App\Centres\LimitedToCentres;
use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A class session's attendance register (Sprint 8.1).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $cohort_id
 * @property string|null $centre_id
 * @property string $place centre · online
 * @property string|null $practical_task_id PE-1a: today's practical task
 * @property string|null $title
 * @property Carbon $starts_at
 * @property Carbon $ends_at
 * @property int $grace_minutes
 * @property string $secret
 * @property string|null $opened_by
 * @property Carbon|null $closed_at
 * @property bool|null $selfie off for this register only (W6.3); null follows the provider's setting
 * @property array<string, mixed>|null $opened_evidence the facilitator's location when opening (5c-4)
 * @property int|null $opener_distance_m
 * @property int|null $headcount
 * @property Carbon|null $headcount_at
 * @property list<array{id: string, at: string, until: string}> $pings "I'm still here" checks
 * @property-read Cohort $cohort
 * @property-read Centre|null $centre
 */
class AttendanceSession extends Model
{
    use BelongsToTenant, HasUuids;

    /** CS-2: only the centres the signed-in person works in (see App\Centres\CentreLimit). */
    protected static function booted(): void
    {
        static::addGlobalScope('centre', LimitedToCentres::byCohort());
    }

    /** @var array<string, mixed> */
    protected $attributes = ['pings' => '[]'];

    protected $fillable = ['practical_task_id', 'cohort_id', 'centre_id', 'place', 'title', 'starts_at', 'ends_at', 'grace_minutes', 'secret', 'opened_by', 'closed_at', 'selfie', 'opened_evidence', 'opener_distance_m', 'headcount', 'headcount_at', 'pings', 'auto_closed'];

    protected $hidden = ['secret'];

    protected function casts(): array
    {
        return [
            'selfie' => 'boolean', 'starts_at' => 'datetime', 'ends_at' => 'datetime', 'closed_at' => 'datetime', 'grace_minutes' => 'integer', 'opened_evidence' => 'array', 'opener_distance_m' => 'integer', 'headcount' => 'integer', 'headcount_at' => 'datetime', 'pings' => 'array', 'auto_closed' => 'boolean'];
    }

    /** @return BelongsTo<Cohort, $this> */
    public function cohort(): BelongsTo
    {
        return $this->belongsTo(Cohort::class);
    }

    /** @return BelongsTo<Centre, $this> */
    public function centre(): BelongsTo
    {
        return $this->belongsTo(Centre::class);
    }

    /** @return HasMany<AttendanceMark, $this> */
    public function marks(): HasMany
    {
        return $this->hasMany(AttendanceMark::class, 'session_id');
    }
}
