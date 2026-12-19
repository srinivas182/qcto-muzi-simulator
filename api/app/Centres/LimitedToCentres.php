<?php

declare(strict_types=1);

namespace App\Centres;

use App\Models\Cohort;
use Illuminate\Database\Eloquent\Builder;

/**
 * CS-2: the `centre` model scopes. Each limited model says how its rows reach a centre; nothing is added when
 * the person may see every centre.
 */
final class LimitedToCentres
{
    /**
     * Rows that carry the centre themselves (column `centre_id`, or `id` on centres). Centres follow the person's
     * own limit and ignore the picker, so plan, seat and price counts never shrink when one centre is picked.
     */
    public static function byColumn(string $column = 'centre_id', bool $picker = true): \Closure
    {
        return static function (Builder $query) use ($column, $picker): void {
            $limit = app(CentreLimit::class);
            $ids = $picker ? $limit->ids() : $limit->allowed();
            if ($ids !== null) {
                $query->whereIn($query->qualifyColumn($column), $ids);
            }
        };
    }

    /** Rows that belong to a class (`cohort_id`). */
    public static function byCohort(): \Closure
    {
        return static function (Builder $query): void {
            if (app(CentreLimit::class)->ids() !== null) {
                $query->whereIn($query->qualifyColumn('cohort_id'), Cohort::query()->select('id'));
            }
        };
    }

    /** Whether one row is open to the signed-in person (for route binding of enrolment-like records). */
    public static function cohortOpen(?string $cohortId): bool
    {
        if (app(CentreLimit::class)->ids() === null) {
            return true;
        }

        return $cohortId !== null && Cohort::query()->whereKey($cohortId)->exists();
    }
}
