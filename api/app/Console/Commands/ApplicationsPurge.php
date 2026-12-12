<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Sites\Applications;
use App\Sites\PreviewSignups;
use App\Tenancy\TenantContext;
use Illuminate\Console\Command;

/**
 * Deletes website applications that did not become learners, 12 months after their last change (Sprint 10; POPIA),
 * and free sign-ups 12 months after their last visit (C6b).
 */
final class ApplicationsPurge extends Command
{
    protected $signature = 'applications:purge';

    protected $description = 'Delete old website applications that did not become learners';

    public function handle(TenantContext $context, Applications $applications, PreviewSignups $signups): int
    {
        $n = $context->runAs(null, fn () => $applications->purge(), platform: true);
        $this->info("{$n} applications deleted.");
        // C6b: free sign-ups from the Try page, 12 months after the last visit.
        $m = $context->runAs(null, fn () => $signups->purge(), platform: true);
        $this->info("{$m} free sign-ups deleted.");

        return self::SUCCESS;
    }
}
