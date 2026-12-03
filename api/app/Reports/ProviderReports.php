<?php

declare(strict_types=1);

namespace App\Reports;

use App\Models\AssessmentDecision;
use App\Models\Attempt;
use App\Models\Cohort;
use App\Models\DailyStat;
use App\Models\Enrolment;
use App\Models\LicencePool;
use App\Models\Programme;
use App\Staff\AttendanceRisk;
use Carbon\CarbonImmutable;

/**
 * The provider's reports page (Sprint 9.3): every class at a glance, eight weeks of trends, seats per licence and
 * pass rates per programme. Runs inside the provider's tenant (RLS); a bounded number of queries.
 */
final class ProviderReports
{
    public const WEEKS = 8;

    /** @return array<string, mixed> */
    public function build(?CarbonImmutable $now = null): array
    {
        $now = ($now ?? CarbonImmutable::now())->setTimezone(DailyStats::TZ);

        return ['trends' => $this->trends($now), 'classes' => $this->classes($now), 'seats' => $this->seats(), 'programmes' => $this->programmes($now)];
    }

    /** @return list<array<string, mixed>> one row per week, oldest first */
    public function trends(CarbonImmutable $now): array
    {
        $first = $now->startOfWeek()->subWeeks(self::WEEKS - 1);
        $days = DailyStat::query()->where('day', '>=', $first->toDateString())->where('day', '<', $now->toDateString())->get()
            ->keyBy(fn (DailyStat $d) => $d->day->toDateString());
        $days->put($now->toDateString(), new DailyStat(DailyStats::compute($now) + ['day' => $now->toDateString()])); // today, live
        // Distinct active learners per week (a learner active on three days counts once).
        $active = Attempt::query()->where('finished_at', '>=', $first->utc())
            ->selectRaw("date_trunc('week', finished_at at time zone 'Africa/Johannesburg')::date as wk, count(distinct enrolment_id) as n")->groupBy('wk')->pluck('n', 'wk');
        $out = [];
        for ($w = 0; $w < self::WEEKS; $w++) {
            $start = $first->addWeeks($w);
            $week = $days->filter(fn ($d, $k) => $k >= $start->toDateString() && $k < $start->addWeek()->toDateString());
            $marks = (int) $week->sum('marks');
            $out[] = ['week' => $start->toDateString(), 'active' => (int) ($active[$start->toDateString()] ?? 0), 'runs' => (int) $week->sum('runs'), 'passes' => (int) $week->sum('passes'),
                'lessons' => (int) $week->sum('lessons'), 'attendance' => $marks === 0 ? null : (int) round(100 * $week->sum('check_ins') / $marks),
                'decisions' => (int) $week->sum('decisions'), 'competent' => (int) $week->sum('competent')];
        }

        return $out;
    }

    /** @return list<array<string, mixed>> */
    public function classes(CarbonImmutable $now): array
    {
        $cohorts = Cohort::query()->with('programme:id,title')->whereNull('archived_at')->orderBy('name')->get(['id', 'name', 'programme_id', 'starts_on', 'ends_on']);
        $enrolments = Enrolment::query()->whereIn('cohort_id', $cohorts->pluck('id'))->whereIn('status', Enrolment::CURRENT)->get(['id', 'cohort_id', 'progress', 'last_activity_at', 'started_at']);
        $rates = AttendanceRisk::rates($enrolments->pluck('id')->all());
        $quiet = $now->subDays(7);

        return $cohorts->map(function (Cohort $c) use ($enrolments, $rates, $quiet): array {
            $mine = $enrolments->where('cohort_id', $c->id);
            $att = array_filter(array_map(fn ($id) => $rates[$id] ?? null, $mine->pluck('id')->all()), fn ($x) => $x !== null);

            return ['id' => $c->id, 'name' => $c->name, 'programme' => $c->programme->title ?? '', 'learners' => $mine->count(),
                'progress' => $mine->isEmpty() ? 0 : (int) round((float) $mine->avg('progress')),
                'attendance' => $att === [] ? null : (int) round(array_sum($att) / count($att)),
                'below_80' => count(array_filter($att, fn ($x) => $x < AttendanceRisk::THRESHOLD)),
                'quiet' => $mine->filter(fn ($e) => $e->started_at !== null && ($e->last_activity_at ?? $e->started_at) < $quiet)->count()];
        })->values()->all();
    }

    /** @return list<array<string, mixed>> */
    public function seats(): array
    {
        $used = Enrolment::query()->whereIn('status', Enrolment::CURRENT)->whereNotNull('licence_pool_id')->selectRaw('licence_pool_id, count(*) as n')->groupBy('licence_pool_id')->pluck('n', 'licence_pool_id');

        return LicencePool::query()->with('package:id,name')->where('status', 'active')->orderBy('ends_on')->get()
            ->map(fn (LicencePool $p) => ['id' => $p->id, 'package' => $p->package->name ?? '', 'seats' => $p->seats, 'used' => (int) ($used[$p->id] ?? 0),
                'ends_on' => $p->ends_on?->toDateString(), 'billing' => $p->billing])->values()->all();
    }

    /** @return list<array<string, mixed>> per programme: real-job pass rate and competent decisions, last eight weeks */
    public function programmes(CarbonImmutable $now): array
    {
        $since = $now->subWeeks(self::WEEKS)->utc();
        $jobs = Attempt::query()->join('activities', 'activities.id', '=', 'attempts.activity_id')->join('programme_versions', 'programme_versions.id', '=', 'activities.programme_version_id')
            ->where('attempts.mode', 'job')->where('attempts.finished_at', '>=', $since)
            ->selectRaw("programme_versions.programme_id as p, count(*) as runs, count(*) filter (where (attempts.result->>'passed')::boolean) as passes")->groupBy('p')->toBase()->get()->keyBy('p');
        $dec = AssessmentDecision::query()->join('enrolments', 'enrolments.id', '=', 'assessment_decisions.enrolment_id')->where('assessment_decisions.created_at', '>=', $since)
            ->selectRaw("enrolments.programme_id as p, count(*) as n, count(*) filter (where assessment_decisions.result = 'competent') as c")->groupBy('p')->toBase()->get()->keyBy('p');
        $ids = $jobs->keys()->merge($dec->keys())->merge(Enrolment::query()->whereIn('status', Enrolment::CURRENT)->distinct()->pluck('programme_id'))->unique();

        return Programme::query()->whereIn('id', $ids)->orderBy('position')->get(['id', 'code', 'title'])->map(function (Programme $p) use ($jobs, $dec): array {
            $j = $jobs->get($p->id);
            $d = $dec->get($p->id);

            return ['code' => $p->code, 'title' => $p->title, 'job_runs' => (int) ($j->runs ?? 0), 'job_pass_rate' => ($j->runs ?? 0) > 0 ? (int) round(100 * $j->passes / $j->runs) : null,
                'decisions' => (int) ($d->n ?? 0), 'competent_rate' => ($d->n ?? 0) > 0 ? (int) round(100 * $d->c / $d->n) : null];
        })->values()->all();
    }

    /**
     * One of the tables as CSV (formula-safe).
     *
     * @param  list<array<string, mixed>>  $rows
     */
    public static function csv(array $rows): string
    {
        $out = fopen('php://temp', 'r+');
        assert($out !== false);
        if ($rows !== []) {
            fputcsv($out, array_keys($rows[0]), ',', '"', '');
            foreach ($rows as $r) {
                fputcsv($out, array_map(fn ($v) => is_string($v) && $v !== '' && in_array($v[0], ['=', '+', '-', '@'], true) ? "'".$v : (string) ($v ?? ''), array_values($r)), ',', '"', '');
            }
        }
        rewind($out);
        $csv = (string) stream_get_contents($out);
        fclose($out);

        return $csv;
    }
}
