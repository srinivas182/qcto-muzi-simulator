<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Attendance\Attendance;
use App\Tenancy\TenantContext;
use Illuminate\Console\Command;

/** Deletes check-in selfies older than each provider's retention period (Sprint 8.1; POPIA). Runs daily. */
final class AttendancePurge extends Command
{
    protected $signature = 'attendance:purge-selfies';

    protected $description = 'Delete attendance selfies past each provider’s retention period';

    public function handle(TenantContext $context): int
    {
        $n = $context->runAs(null, fn () => Attendance::purgeSelfies(), platform: true);
        $this->info("{$n} selfies deleted.");

        return self::SUCCESS;
    }
}
