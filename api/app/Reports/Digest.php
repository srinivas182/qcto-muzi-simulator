<?php

declare(strict_types=1);

namespace App\Reports;

use App\Audit\AuditLogger;
use App\Models\Cohort;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\WeeklyDigest;
use App\Tenancy\DomainService;
use Carbon\CarbonImmutable;

/** Builds and sends one provider's Monday digest (Sprint 9.4). Runs inside the provider's tenant context. */
final class Digest
{
    private const WHY = ['quiet' => 'quiet for 7+ days', 'attendance' => 'attendance below 80%', 'stuck' => 'stuck on a simulator', 'not_yet' => 'not yet competent'];

    public function __construct(private readonly ProviderReports $provider, private readonly PerformanceReports $performance, private readonly AuditLogger $audit) {}

    /** @return int how many people it was sent to */
    public function send(Tenant $tenant, CarbonImmutable $now): int
    {
        if (! $tenant->weekly_digest) {
            return 0;
        }
        $trends = $this->provider->trends($now->subWeek()->endOfWeek());
        $last = end($trends) ?: ['active' => 0, 'runs' => 0, 'attendance' => null, 'competent' => 0];
        $people = [];
        foreach (Cohort::query()->whereNull('archived_at')->get() as $c) {
            foreach ($this->performance->cohort($c)['at_risk'] as $r) {
                $people[] = ['name' => $r['name'], 'cohort' => $c->name, 'why' => implode(', ', array_map(fn ($k) => self::WHY[$k['reason']] ?? $k['reason'], $r['risks'])), 'n' => count($r['risks'])];
            }
        }
        usort($people, fn ($a, $b) => $b['n'] <=> $a['n']);
        $people = array_map(fn ($p) => array_diff_key($p, ['n' => 1]), array_slice($people, 0, 3));
        $admins = User::query()->where('tenant_id', $tenant->id)->where('status', User::STATUS_ACTIVE)->get()->filter(fn (User $u) => $u->hasPermission('staff.manage') && $u->hasPermission('reports.view') && $u->email !== null);
        $url = 'https://'.DomainService::primaryHost($tenant).'/admin/reports';
        foreach ($admins as $u) {
            $u->notify(new WeeklyDigest($tenant->name, ['active' => $last['active'], 'runs' => $last['runs'], 'attendance' => $last['attendance'], 'competent' => $last['competent']], $people, $url));
        }
        $this->audit->record('reports.digest_sent', $tenant, null, ['to' => $admins->count()]);

        return $admins->count();
    }
}
