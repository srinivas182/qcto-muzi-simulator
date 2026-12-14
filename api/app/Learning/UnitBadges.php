<?php

declare(strict_types=1);

namespace App\Learning;

use App\Models\Enrolment;
use App\Models\Tenant;
use App\Models\UnitBadge;
use App\Tenancy\DomainService;
use Illuminate\Support\Str;

/**
 * J2: unit badges. One per unit a learner completes on the path; its public link shows the learner's first name
 * and surname initial only (POPIA: minimal), the academy, the unit and the date, and says plainly it is a practice
 * milestone and not a QCTO assessment result. The learner can stop sharing a badge, and start again.
 */
final class UnitBadges
{
    /** P5-2: the Ready badge is kept as unit 999: every outcome of the programme proven (mastery gates). */
    public const READY = 999;

    public static function issue(Enrolment $e, int $unit, string $title, ?int $credits): UnitBadge
    {
        return UnitBadge::query()->firstOrCreate(['enrolment_id' => $e->id, 'unit' => $unit], [
            'title' => mb_substr($title !== '' ? $title : 'Unit '.$unit, 0, 200), 'credits' => $credits,
            'token' => Str::random(32), 'issued_at' => now(),
        ]);
    }

    /** @return array<string, mixed> what the learner sees of their own badge */
    public static function present(UnitBadge $b): array
    {
        $tenant = Tenant::query()->find($b->tenant_id);

        return ['id' => $b->id, 'unit' => $b->unit, 'title' => $b->title, 'credits' => $b->credits, 'issued_on' => $b->issued_at->toDateString(),
            'shared' => $b->hidden_at === null, 'url' => $tenant === null ? null : 'https://'.DomainService::primaryHost($tenant).'/badge/'.$b->token];
    }

    /** @return array<string, mixed>|null the public check of a badge link (null when unknown or no longer shared) */
    public static function check(string $token): ?array
    {
        $b = UnitBadge::query()->with(['enrolment.learner', 'enrolment.programme'])->where('token', $token)->whereNull('hidden_at')->first();
        if (! $b instanceof UnitBadge) {
            return null;
        }
        $learner = $b->enrolment->learner;
        $first = strtok($learner->first_names, ' ') ?: $learner->first_names;

        return [
            'learner' => trim($first.' '.mb_substr($learner->surname, 0, 1).'.'),
            'academy' => Tenant::query()->find($b->tenant_id)?->name,
            'programme' => $b->enrolment->programme->title,
            'unit' => $b->unit, 'title' => $b->title, 'credits' => $b->credits,
            'issued_on' => $b->issued_at->toDateString(),
        ];
    }
}
