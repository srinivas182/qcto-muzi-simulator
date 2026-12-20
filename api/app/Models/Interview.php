<?php

declare(strict_types=1);

namespace App\Models;

use App\Centres\CentreLimit;
use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * U7-3b: one applicant's invite-only interview.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $application_id
 * @property string|null $project_id
 * @property string|null $company_id
 * @property string|null $slot_id
 * @property string $token_hash
 * @property string $status invited · booked · done · cancelled
 * @property string|null $outcome appointed · reserve · declined · no_show
 * @property string|null $outcome_note
 * @property array{score: int, of: int}|null $screening
 * @property Carbon $expires_at
 * @property Carbon|null $verified_at
 * @property Carbon|null $booked_at
 * @property Carbon|null $reminded_at
 * @property string|null $invited_by
 * @property string|null $outcome_by
 * @property-read Application $application
 * @property-read InterviewSlot|null $slot
 * @property-read Project|null $project
 * @property-read Company|null $company
 */
final class Interview extends Model
{
    use BelongsToTenant, HasUuids;

    /** CS-2: only the centres the signed-in person works in (see App\Centres\CentreLimit). */
    protected static function booted(): void
    {
        self::addGlobalScope('centre', static function (Builder $query): void {
            if (app(CentreLimit::class)->ids() !== null) {
                $query->where(fn (Builder $q) => $q->whereNull($q->qualifyColumn('application_id'))->orWhereIn($q->qualifyColumn('application_id'), Application::query()->select('id')));
            }
        });
    }

    protected $fillable = ['application_id', 'project_id', 'company_id', 'slot_id', 'token_hash', 'status', 'outcome', 'outcome_note', 'screening',
        'expires_at', 'verified_at', 'booked_at', 'reminded_at', 'invited_by', 'outcome_by'];

    protected function casts(): array
    {
        return ['screening' => 'array', 'expires_at' => 'datetime', 'verified_at' => 'datetime', 'booked_at' => 'datetime', 'reminded_at' => 'datetime'];
    }

    /** @return BelongsTo<Application, $this> */
    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    /** @return BelongsTo<InterviewSlot, $this> */
    public function slot(): BelongsTo
    {
        return $this->belongsTo(InterviewSlot::class);
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return HasMany<InterviewNote, $this> OB-5: interviewers' notes, oldest first */
    public function notes(): HasMany
    {
        return $this->hasMany(InterviewNote::class)->oldest();
    }
}
