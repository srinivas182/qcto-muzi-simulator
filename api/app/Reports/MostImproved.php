<?php

declare(strict_types=1);

namespace App\Reports;

use App\Learning\Rewards;
use App\Models\Activity;
use App\Models\Attempt;
use Carbon\CarbonImmutable;

/**
 * "Most improved this week" (W6.3): the learner whose simulator average rose the most compared with the three
 * weeks before. It rewards effort, not who was strongest to begin with. At least two runs this week and one before.
 */
final class MostImproved
{
    /**
     * @param  list<string>  $enrolmentIds
     * @return array{enrolment_id: string, from: int, to: int, gain: int}|null
     */
    public static function of(array $enrolmentIds, ?CarbonImmutable $now = null): ?array
    {
        if ($enrolmentIds === []) {
            return null;
        }
        $now = ($now ?? CarbonImmutable::now())->setTimezone(Rewards::TZ);
        $week = $now->subDays(7);
        $rows = Attempt::query()->join('activities as a', 'a.id', '=', 'attempts.activity_id')->where('a.kind', Activity::SCENARIO)
            ->whereIn('attempts.enrolment_id', $enrolmentIds)->where('attempts.completed', true)->whereNotNull('attempts.score')
            ->where('attempts.finished_at', '>=', $now->subDays(28))->toBase()->get(['attempts.enrolment_id as e', 'attempts.score as s', 'attempts.finished_at as at']);
        $best = null;
        foreach ($rows->groupBy('e') as $e => $runs) {
            $recent = $runs->filter(fn ($r) => CarbonImmutable::parse($r->at) >= $week)->pluck('s');
            $before = $runs->filter(fn ($r) => CarbonImmutable::parse($r->at) < $week)->pluck('s');
            if ($recent->count() < 2 || $before->isEmpty()) {
                continue;
            }
            [$from, $to] = [(int) round((float) $before->avg()), (int) round((float) $recent->avg())];
            if ($to - $from > 0 && ($best === null || $to - $from > $best['gain'])) {
                $best = ['enrolment_id' => (string) $e, 'from' => $from, 'to' => $to, 'gain' => $to - $from];
            }
        }

        return $best;
    }
}
