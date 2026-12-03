<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Reports\Digest;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/** Monday morning: each provider's weekly digest to its admins (Sprint 9.4). */
final class ReportsDigest extends Command
{
    protected $signature = 'reports:digest';

    protected $description = 'Email each provider admin last week’s numbers and the learners who need someone';

    public function handle(TenantContext $context, Digest $digest): int
    {
        $now = CarbonImmutable::now('Africa/Johannesburg');
        $n = 0;
        foreach ($context->runAs(null, fn () => Tenant::query()->where('status', 'active')->where('weekly_digest', true)->get(), platform: true) as $tenant) {
            $n += $context->runAs($tenant, fn () => $digest->send($tenant, $now));
        }
        $this->info("{$n} digests queued.");

        return self::SUCCESS;
    }
}
