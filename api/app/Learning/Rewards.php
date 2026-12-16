<?php

declare(strict_types=1);

namespace App\Learning;

use App\Models\Activity;
use App\Models\Attempt;
use App\Models\AttendanceMark;
use App\Models\Enrolment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Learner rewards (Sprint W3.2): stars, best scores, XP, levels, the daily streak, the weekly goal and badges, all
 * worked out from the attempts the platform already records (the server's own scores, never the device's).
 *
 * The rules reward competence, not clicking:
 *  - Stars per simulator: 1 for finishing, 2 for passing, 3 for passing with 90+ and no critical mistake.
 *  - XP for a finished run: 10 in practice or 20 as a real job, plus a tenth of the score; only the first two
 *    practice runs of a simulator each day earn XP. +10 for each star gained on a simulator, +15 for 3 stars on
 *    the very first run ("first-time fix"). A lesson earns 10 the first time it is finished.
 *  - The streak counts days (South African time) with a finished activity; one quiet day a week is a rest day and
 *    does not break it.
 */
final class Rewards
{
    /** Classes in a row for the "Always there" badge (W6.3). */
    public const ALWAYS_THERE = 5;

    public const TZ = 'Africa/Johannesburg';

    /** XP needed for each level, in order. Titles are workplace ranks, translated in the apps. */
    public const LEVELS = [['trainee', 0], ['apprentice', 150], ['technician', 400], ['senior', 800], ['pro', 1400]];

    public const WEEKLY_GOAL = 5;

    /** U1-3: today's goal on the learner home (steps finished today). */
    public const DAILY_GOAL = 2;

    /** U5-1 (approved preview L1): today's goal in minutes of learning. */
    public const DAILY_MINUTES = 15;

    public const PRACTICE_RUNS_A_DAY = 2;

    /** Stars for one finished run. */
    public static function stars(bool $completed, bool $passed, ?int $score, bool $critical): int
    {
        if (! $completed) {
            return 0;
        }

        return $passed && ! $critical && ($score ?? 0) >= 90 ? 3 : ($passed ? 2 : 1);
    }

    /** @return array<string, mixed> */
    public function of(Enrolment $enrolment, ?CarbonImmutable $now = null): array
    {
        $attempts = Attempt::query()->where('enrolment_id', $enrolment->id)->whereNotNull('finished_at')->orderBy('finished_at')
            ->get(['activity_id', 'mode', 'completed', 'score', 'result', 'finished_at']);

        // Showing up to class counts as an active day too (Sprint 8.3).
        $attended = AttendanceMark::query()->where('enrolment_id', $enrolment->id)->whereIn('status', ['present', 'late'])->whereNotNull('checked_in_at')->pluck('checked_in_at')
            ->map(fn ($at) => CarbonImmutable::parse($at)->setTimezone(self::TZ)->toDateString())->all();

        // Reviewing flashcards counts too (W4.1): the day is active, and each review earns a little XP.
        $cards = Flashcards::activity([$enrolment->id])[$enrolment->id] ?? ['days' => [], 'xp' => 0];

        return self::compute(self::activities($enrolment->programme_version_id), $attempts, $now, [...$attended, ...$cards['days']], (int) $cards['xp'], self::classRuns([$enrolment->id])[$enrolment->id] ?? 0);
    }

    /**
     * Rewards for a whole class at once (Sprint 9 reports): three queries for any number of learners.
     *
     * @param  Collection<int, Enrolment>  $enrolments  all in one programme version
     * @return array<string, array<string, mixed>> enrolment id => rewards
     */
    public function many(Collection $enrolments, ?CarbonImmutable $now = null): array
    {
        if ($enrolments->isEmpty()) {
            return [];
        }
        $ids = $enrolments->pluck('id')->all();
        $activities = self::activities((string) $enrolments->first()->programme_version_id);
        $attempts = Attempt::query()->whereIn('enrolment_id', $ids)->whereNotNull('finished_at')->orderBy('finished_at')
            ->get(['enrolment_id', 'activity_id', 'mode', 'completed', 'score', 'result', 'finished_at'])->groupBy('enrolment_id');
        $attended = AttendanceMark::query()->whereIn('enrolment_id', $ids)->whereIn('status', ['present', 'late'])->whereNotNull('checked_in_at')->get(['enrolment_id', 'checked_in_at'])
            ->groupBy('enrolment_id')->map(fn ($m) => $m->map(fn ($x) => CarbonImmutable::parse($x->checked_in_at)->setTimezone(self::TZ)->toDateString())->all());
        $cards = Flashcards::activity($ids);
        $runs = self::classRuns($ids);
        $out = [];
        foreach ($ids as $id) {
            $out[$id] = self::compute($activities, $attempts->get($id, collect()), $now, [...$attended->get($id, []), ...($cards[$id]['days'] ?? [])], (int) ($cards[$id]['xp'] ?? 0), $runs[$id] ?? 0);
        }

        return $out;
    }

    /**
     * XP this week (since Monday, South African time) for each enrolment in a class, for the class league
     * (W3.5): two queries for the whole class.
     *
     * @param  list<string>  $enrolmentIds
     * @return array<string, int>
     */
    public function weekly(string $versionId, array $enrolmentIds, ?CarbonImmutable $now = null): array
    {
        $now = ($now ?? CarbonImmutable::now())->setTimezone(self::TZ);
        $monday = $now->startOfWeek();
        $activities = self::activities($versionId);
        $all = Attempt::query()->whereIn('enrolment_id', $enrolmentIds)->whereNotNull('finished_at')->orderBy('finished_at')
            ->get(['enrolment_id', 'activity_id', 'mode', 'completed', 'score', 'result', 'finished_at'])->groupBy('enrolment_id');
        $out = [];
        foreach ($enrolmentIds as $id) {
            $mine = $all->get($id, collect());
            $before = $mine->filter(fn ($a) => $a->finished_at < $monday);
            $out[$id] = self::compute($activities, $mine, $now)['xp'] - self::compute($activities, $before, $now)['xp'];
        }

        return $out;
    }

    /**
     * The longest run of classes in a row each learner checked in to (W6.3, "Always there"), in register order.
     *
     * @param  list<string>  $enrolmentIds
     * @return array<string, int>
     */
    public static function classRuns(array $enrolmentIds): array
    {
        $rows = AttendanceMark::query()->join('attendance_sessions as s', 's.id', '=', 'attendance_marks.session_id')
            ->whereIn('attendance_marks.enrolment_id', $enrolmentIds)->orderBy('s.starts_at')
            ->toBase()->get(['attendance_marks.enrolment_id as e', 'attendance_marks.status as st']);
        $out = [];
        $now = [];
        foreach ($rows as $r) {
            $e = (string) $r->e;
            $now[$e] = in_array($r->st, ['present', 'late'], true) ? ($now[$e] ?? 0) + 1 : 0;
            $out[$e] = max($out[$e] ?? 0, $now[$e]);
        }

        return $out;
    }

    /** @return Collection<string, Activity> */
    private static function activities(string $versionId): Collection
    {
        return Activity::query()->where('programme_version_id', $versionId)->where('status', Activity::PUBLISHED)->get(['id', 'kind', 'content'])->keyBy('id');
    }

    /**
     * @param  Collection<string, Activity>  $activities
     * @param  Collection<int, Attempt>  $attempts  finished, oldest first
     * @param  list<string>  $attended  days (Y-m-d, South African time) the learner checked in to class or reviewed flashcards
     * @param  int  $extraXp  XP from flashcard reviews (W4.1)
     * @param  int  $classRun  the longest run of classes attended in a row (W6.3)
     * @return array<string, mixed>
     */
    public static function compute(Collection $activities, Collection $attempts, ?CarbonImmutable $now = null, array $attended = [], int $extraXp = 0, int $classRun = 0): array
    {
        $now = ($now ?? CarbonImmutable::now())->setTimezone(self::TZ);
        $kits = ScenarioContent::sceneKits();

        $xp = 0;
        $sims = [];
        $tries = []; // per outcome: [clean steps, step runs] over each simulator's last five runs
        $recent = [];
        $lessonsDone = [];
        $practiceToday = [];
        $days = [];
        $safeRuns = 0;
        $badges = ['first_run' => false, 'three_stars' => false, 'first_time_fix' => false, 'real_job' => false, 'safety_first' => false, 'customer_champion' => false, 'streak_7' => false, 'job_ready' => false, 'always_there' => false];

        foreach ($attempts as $a) {
            $activity = $activities->get($a->activity_id);
            if ($activity === null || ! $a->completed) {
                continue;
            }
            $day = $a->finished_at->setTimezone(self::TZ)->toDateString();
            $days[$day] = true;
            if ($activity->kind === Activity::LESSON) {
                if (! isset($lessonsDone[$activity->id])) {
                    $lessonsDone[$activity->id] = true;
                    $xp += 10;
                }

                continue;
            }
            if ($activity->kind !== Activity::SCENARIO) {
                continue;
            }
            $result = (array) $a->result;
            $critical = (bool) ($result['critical'] ?? false);
            $stars = self::stars(true, (bool) ($result['passed'] ?? false), $a->score, $critical);
            $before = $sims[$activity->id] ?? ['stars' => 0, 'best' => 0, 'runs' => 0];
            // Practice XP is capped per simulator per day, so replaying an easy one does not beat learning.
            $key = $activity->id.'|'.$day;
            $counts = $a->mode === 'job' || ($practiceToday[$key] = ($practiceToday[$key] ?? 0) + 1) <= self::PRACTICE_RUNS_A_DAY;
            if ($counts) {
                $xp += ($a->mode === 'job' ? 20 : 10) + intdiv((int) $a->score, 10);
            }
            $xp += 10 * max(0, $stars - $before['stars']);
            if ($before['runs'] === 0 && $stars === 3) {
                $xp += 15;
                $badges['first_time_fix'] = true;
            }
            $sims[$activity->id] = ['stars' => max($before['stars'], $stars), 'best' => max($before['best'], (int) $a->score), 'runs' => $before['runs'] + 1];
            $recent[$activity->id][] = (array) ($result['steps'] ?? []);
            $badges['first_run'] = true;
            $badges['three_stars'] = $badges['three_stars'] || $stars === 3;
            $badges['real_job'] = $badges['real_job'] || ($a->mode === 'job' && (bool) ($result['passed'] ?? false));
            $critical || $safeRuns++;
        }

        $scenarios = $activities->filter(fn ($a) => $a->kind === Activity::SCENARIO);
        // Strengths (W3.4): how cleanly each outcome's steps went in each simulator's last five runs.
        $trainers = [];
        foreach ($scenarios as $sc) {
            $outcomeOf = array_column((array) ($sc->content['steps'] ?? []), 'outcome', 'id');
            foreach (array_count_values(array_filter(array_values($outcomeOf), 'is_string')) as $code => $n) {
                $trainers[$code][$sc->id] = $n;
            }
            foreach (array_slice($recent[$sc->id] ?? [], -5) as $steps) {
                foreach ($steps as $id => $r) {
                    $code = $outcomeOf[$id] ?? null;
                    if (! is_string($code)) {
                        continue;
                    }
                    $tries[$code] ??= [0, 0];
                    $tries[$code][1]++;
                    ($r['done'] ?? false) && ($r['mistakes'] ?? 0) === 0 && ($r['hints'] ?? 0) === 0 && $tries[$code][0]++;
                }
            }
        }
        $strengths = [];
        foreach ($trainers as $code => $by) {
            arsort($by);
            $t = $tries[$code] ?? null;
            $ratio = $t === null ? null : round($t[0] / max(1, $t[1]), 2);
            $strengths[] = ['outcome' => $code, 'ratio' => $ratio,
                'status' => $ratio === null ? 'untried' : ($ratio >= 0.8 ? 'strong' : ($ratio >= 0.5 ? 'growing' : 'weak')),
                'practise' => (string) array_key_first($by)]; // the simulator that trains it most
        }
        usort($strengths, fn ($x, $y) => strnatcmp($x['outcome'], $y['outcome']));
        $talks = $scenarios->filter(fn ($a) => ($kits[$a->content['scene'] ?? ''] ?? 'bench') === 'talk');
        $badges['safety_first'] = $safeRuns >= 10;
        $badges['customer_champion'] = $talks->isNotEmpty() && $talks->every(fn ($a) => ($sims[$a->id]['stars'] ?? 0) === 3);
        $badges['job_ready'] = $scenarios->isNotEmpty() && $scenarios->every(fn ($a) => ($sims[$a->id]['stars'] ?? 0) >= 2);
        foreach ($attended as $day) {
            $days[$day] = true;
        }
        $streak = self::streak(array_keys($days), $now);
        $badges['streak_7'] = $streak >= 7 || self::longest(array_keys($days)) >= 7;
        $badges['always_there'] = $classRun >= self::ALWAYS_THERE;
        $weekStart = $now->startOfWeek()->toDateString();
        $thisWeek = $attempts->filter(fn ($a) => $a->completed && $activities->has($a->activity_id) && $a->finished_at->setTimezone(self::TZ)->toDateString() >= $weekStart)->count();
        $today = $attempts->filter(fn ($a) => $a->completed && $activities->has($a->activity_id) && $a->finished_at->setTimezone(self::TZ)->toDateString() === $now->toDateString())->count();
        $minutes = (int) floor($attempts->filter(fn ($a) => $a->finished_at !== null && $a->finished_at->setTimezone(self::TZ)->toDateString() === $now->toDateString())->sum('duration_seconds') / 60);
        $weekDays = [];
        for ($d = 0; $d < 7; $d++) {
            $weekDays[] = isset($days[$now->startOfWeek()->addDays($d)->toDateString()]);
        }

        $xp += $extraXp;

        return [
            'xp' => $xp,
            'level' => self::level($xp),
            'streak' => ['days' => $streak, 'today' => isset($days[$now->toDateString()])],
            'week' => ['done' => $thisWeek, 'goal' => self::WEEKLY_GOAL],
            'today' => ['done' => $today, 'goal' => self::DAILY_GOAL, 'minutes' => $minutes, 'goal_minutes' => self::DAILY_MINUTES, 'week' => $weekDays],
            'stars' => ['earned' => array_sum(array_column($sims, 'stars')), 'max' => 3 * $scenarios->count()],
            'simulators' => $sims,
            'strengths' => $strengths,
            'badges' => array_map(fn ($id, $earned) => ['id' => $id, 'earned' => $earned], array_keys($badges), $badges),
        ];
    }

    /** @return array{id: string, number: int, xp: int, next: ?int} */
    public static function level(int $xp): array
    {
        $current = 0;
        foreach (self::LEVELS as $i => [, $from]) {
            if ($xp >= $from) {
                $current = $i;
            }
        }

        return ['id' => self::LEVELS[$current][0], 'number' => $current + 1, 'xp' => self::LEVELS[$current][1], 'next' => self::LEVELS[$current + 1][1] ?? null];
    }

    /**
     * Days in a row with something finished, up to today (or yesterday, if today is not done yet). One quiet day in
     * a calendar week is a rest day: it keeps the streak alive but does not add to it.
     *
     * @param  list<string>  $days  Y-m-d dates in South African time
     */
    public static function streak(array $days, CarbonImmutable $now): int
    {
        $active = array_flip($days);
        $day = $now->startOfDay();
        if (! isset($active[$day->toDateString()])) {
            $day = $day->subDay(); // today is not over yet
        }
        $count = 0;
        $rested = [];
        $first = $days === [] ? null : min($days);
        while ($first !== null && $day->toDateString() >= $first) {
            if (isset($active[$day->toDateString()])) {
                $count++;
            } else {
                $week = $day->format('o-W');
                if (isset($rested[$week])) {
                    break;
                }
                $rested[$week] = true;
            }
            $day = $day->subDay();
        }

        return $count;
    }

    /** @param  list<string>  $days */
    private static function longest(array $days): int
    {
        sort($days);
        $best = 0;
        $run = 0;
        $prev = null;
        foreach ($days as $d) {
            $run = $prev !== null && CarbonImmutable::parse($prev)->addDay()->toDateString() === $d ? $run + 1 : 1;
            $best = max($best, $run);
            $prev = $d;
        }

        return $best;
    }
}
