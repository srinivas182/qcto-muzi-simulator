<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Sites\Applications;
use App\Tenancy\TenantContext;
use Illuminate\Console\Command;

/** Deletes website applications that did not become learners, 12 months after their last change (Sprint 10; POPIA). */
final class ApplicationsPurge extends Command
{
    protected $signature = 'applications:purge';

    protected $description = 'Delete old website applications that did not become learners';

    public function handle(TenantContext $context, Applications $applications): int
    {
        $n = $context->runAs(null, fn () => $applications->purge(), platform: true);
        $this->info("{$n} applications deleted.");

        return self::SUCCESS;
    }
}
