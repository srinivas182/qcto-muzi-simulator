<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Reports\DailyStats;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/** Each night: yesterday's numbers for every provider (Sprint 9.1), for the report trends. Safe to run again. */
final class ReportsDaily extends Command
{
    protected $signature = 'reports:daily {--day= : the day to work out (Y-m-d, South African time); default yesterday} {--days=1 : how many days back from it}';

    protected $description = 'Record each provider’s daily numbers for report trends';

    public function handle(TenantContext $context): int
    {
        $last = $this->option('day') ? CarbonImmutable::parse((string) $this->option('day'), DailyStats::TZ) : CarbonImmutable::now(DailyStats::TZ)->subDay();
        $n = max(1, min(120, (int) $this->option('days')));
        $tenants = $context->runAs(null, fn () => Tenant::query()->get(), platform: true);
        foreach ($tenants as $tenant) {
            $context->runAs($tenant, function () use ($last, $n): void {
                for ($i = $n - 1; $i >= 0; $i--) {
                    DailyStats::record($last->subDays($i));
                }
            });
        }
        $this->info(count($tenants).' providers × '.$n.' days recorded.');

        return self::SUCCESS;
    }
}
