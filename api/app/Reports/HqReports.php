<?php

declare(strict_types=1);

namespace App\Reports;

use App\Models\Activity;
use App\Models\Attempt;
use App\Models\Enrolment;
use App\Models\LicencePool;
use App\Models\Programme;
use App\Models\ProgrammeVersion;
use App\Models\Tenant;
use Carbon\CarbonImmutable;

/**
 * HQ's reports (Sprint 9.3), across providers. POPIA: counts only, never a learner's name.
 *  - providers: seats sold and used, learners active this week, the last activity, and who is going quiet;
 *  - content: per programme, then per simulator, runs, pass rate, average best score and the hardest step,
 *    so HQ and the SMEs know what to improve.
 * Runs with platform access (every tenant).
 */
final class HqReports
{
    public const QUIET_DAYS = 14;

    /** @return list<array<string, mixed>> */
    public function providers(?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $sold = LicencePool::query()->where('status', 'active')->selectRaw('tenant_id, sum(seats) as n')->groupBy('tenant_id')->pluck('n', 'tenant_id');
        $used = Enrolment::query()->whereIn('status', Enrolment::CURRENT)->whereNotNull('licence_pool_id')->selectRaw('tenant_id, count(*) as n')->groupBy('tenant_id')->pluck('n', 'tenant_id');
        $active = Attempt::query()->where('finished_at', '>=', $now->subDays(7))->selectRaw('tenant_id, count(distinct enrolment_id) as n')->groupBy('tenant_id')->pluck('n', 'tenant_id');
        $last = Attempt::query()->selectRaw('tenant_id, max(finished_at) as at')->groupBy('tenant_id')->pluck('at', 'tenant_id');

        return Tenant::query()->orderBy('name')->get(['id', 'name', 'status'])->map(function (Tenant $t) use ($sold, $used, $active, $last, $now): array {
            $at = isset($last[$t->id]) ? CarbonImmutable::parse($last[$t->id]) : null;

            return ['id' => $t->id, 'name' => $t->name, 'status' => $t->status, 'seats' => (int) ($sold[$t->id] ?? 0), 'used' => (int) ($used[$t->id] ?? 0),
                'active_week' => (int) ($active[$t->id] ?? 0), 'last_activity' => $at?->toIso8601String(),
                'quiet' => (int) ($used[$t->id] ?? 0) > 0 && ($at === null || $at->lt($now->subDays(self::QUIET_DAYS)))];
        })->values()->all();
    }

    /** @return list<array<string, mixed>> per programme: simulators, runs and pass rate in the last eight weeks */
    public function programmes(?CarbonImmutable $now = null): array
    {
        $since = ($now ?? CarbonImmutable::now())->subWeeks(ProviderReports::WEEKS);
        $rows = Attempt::query()->join('activities', 'activities.id', '=', 'attempts.activity_id')->join('programme_versions', 'programme_versions.id', '=', 'activities.programme_version_id')
            ->where('activities.kind', Activity::SCENARIO)->whereNotNull('attempts.finished_at')->where('attempts.finished_at', '>=', $since)
            ->selectRaw("programme_versions.programme_id as p, count(*) as runs, count(*) filter (where (attempts.result->>'passed')::boolean) as passes, count(distinct attempts.tenant_id) as providers")
            ->groupBy('p')->toBase()->get()->keyBy('p');
        $sims = Activity::query()->join('programme_versions', 'programme_versions.id', '=', 'activities.programme_version_id')->where('activities.kind', Activity::SCENARIO)
            ->where('activities.status', Activity::PUBLISHED)->selectRaw('programme_versions.programme_id as p, count(*) as n')->groupBy('p')->pluck('n', 'p');

        return Programme::query()->orderBy('position')->get(['id', 'code', 'title'])->map(fn (Programme $p) => ['code' => $p->code, 'title' => $p->title, 'simulators' => (int) ($sims[$p->id] ?? 0),
            'runs' => (int) ($rows[$p->id]->runs ?? 0), 'providers' => (int) ($rows[$p->id]->providers ?? 0),
            'pass_rate' => ($rows[$p->id]->runs ?? 0) > 0 ? (int) round(100 * $rows[$p->id]->passes / $rows[$p->id]->runs) : null])->values()->all();
    }

    /** @return list<array<string, mixed>> one programme's simulators, each with its hardest step */
    public function simulators(Programme $programme, ?CarbonImmutable $now = null): array
    {
        $since = ($now ?? CarbonImmutable::now())->subWeeks(ProviderReports::WEEKS);
        $versions = ProgrammeVersion::query()->where('programme_id', $programme->id)->pluck('id');
        $acts = Activity::query()->whereIn('programme_version_id', $versions)->where('kind', Activity::SCENARIO)->where('status', Activity::PUBLISHED)->orderBy('position')
            ->get(['id', 'code', 'title', 'content'])->keyBy('id');
        $out = [];
        foreach ($acts as $a) {
            // The latest 500 finished runs are plenty to find the hardest step.
            $runs = Attempt::query()->where('activity_id', $a->id)->whereNotNull('finished_at')->where('finished_at', '>=', $since)->orderByDesc('finished_at')->limit(500)->get(['activity_id', 'result', 'score', 'tenant_id']);
            $passes = $runs->filter(fn ($r) => (bool) ($r->result['passed'] ?? false))->count();
            $out[] = ['id' => $a->id, 'code' => $a->code, 'title' => $a->title, 'runs' => $runs->count(), 'providers' => $runs->pluck('tenant_id')->unique()->count(),
                'pass_rate' => $runs->isEmpty() ? null : (int) round(100 * $passes / $runs->count()), 'average' => $runs->isEmpty() ? null : (int) round((float) $runs->avg('score')),
                'hardest' => HardestSteps::of(collect([$a->id => $a]), $runs, 1, 3)[0] ?? null];
        }

        return $out;
    }
}
