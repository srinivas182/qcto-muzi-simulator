<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * A programme in the platform catalogue (shared by all providers; not tenant data).
 *
 * @property string $id
 * @property string $code
 * @property string $prefix
 * @property string $title
 * @property string $family
 * @property int $position
 * @property string $status
 * @property array<string, string> $preview Sprint C6a: website preview level per simulator code
 * @property string|null $route qcto · legacy (U7-0)
 * @property string|null $quality_body
 * @property string|null $quality_partner
 * @property Carbon|null $last_enrolment
 * @property Carbon|null $route_confirmed_at
 * @property bool $pilot_live content goes live before the experts' review (they review afterwards)
 */
class Programme extends Model
{
    use HasUuids;

    protected $fillable = ['code', 'prefix', 'title', 'family', 'position', 'status', 'route', 'quality_body', 'quality_partner', 'last_enrolment', 'route_confirmed_at'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['preview' => 'array', 'pilot_live' => 'boolean', 'last_enrolment' => 'date', 'route_confirmed_at' => 'datetime'];
    }

    public function getRouteKeyName(): string
    {
        return 'code';
    }

    /** @return HasMany<ProgrammeVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(ProgrammeVersion::class)->orderByDesc('number');
    }

    /** @return HasOne<ProgrammeVersion, $this> */
    public function published(): HasOne
    {
        return $this->hasOne(ProgrammeVersion::class)->where('status', ProgrammeVersion::PUBLISHED);
    }

    /** @return HasOne<ProgrammeVersion, $this> */
    public function openDraft(): HasOne
    {
        return $this->hasOne(ProgrammeVersion::class)->whereIn('status', [ProgrammeVersion::DRAFT, ProgrammeVersion::IN_REVIEW]);
    }
}
