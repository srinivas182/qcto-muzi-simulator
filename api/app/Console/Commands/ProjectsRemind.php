<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Apply\Interviews;
use App\Models\Tenant;
use App\Projects\ProjectReminders;
use App\Tenancy\TenantContext;
use Illuminate\Console\Command;

/** U7-2a: daily reminders of SETA dates and tranche evidence, provider by provider. */
final class ProjectsRemind extends Command
{
    protected $signature = 'projects:remind';

    protected $description = 'Email providers about SETA dates and tranches 14 and 3 days ahead';

    public function handle(ProjectReminders $reminders, Interviews $interviews, TenantContext $context): int
    {
        $sent = 0;
        foreach (Tenant::query()->where('status', '!=', Tenant::STATUS_ARCHIVED)->get() as $tenant) {
            $sent += (int) $context->runAs($tenant, fn (): int => $reminders->run($tenant) + $interviews->remind($tenant)); // U7-3b: interviews tomorrow
        }
        $this->info("Sent {$sent} reminders.");

        return self::SUCCESS;
    }
}
