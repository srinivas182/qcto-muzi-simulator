<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Attendance\PracticalPhotoPurge;
use App\Tenancy\TenantContext;
use Illuminate\Console\Command;

/** PE-1c: deletes practical-work photos past each academy's retention period (POPIA). Runs daily. */
final class PracticalPhotosPurge extends Command
{
    protected $signature = 'practical:purge-photos';

    protected $description = 'Delete practical-work photos past each academy’s retention period';

    public function handle(TenantContext $context): int
    {
        $n = $context->runAs(null, fn () => PracticalPhotoPurge::run(), platform: true);
        $this->info("{$n} practical photos deleted.");

        return self::SUCCESS;
    }
}
