<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Platform\DemoGuard;
use App\Tenancy\TenantContext;
use Database\Seeders\DemoSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Sprint 7.4: put the demo provider back to a clean state before showing the platform. Only the demo provider
 * (Ubuntu Skills Academy) and its people, learners and results are removed and seeded again. HQ content, other
 * providers and the audit log are never touched. It refuses to run in production.
 */
final class DemoReset extends Command
{
    public const SLUG = 'ubuntu';

    protected $signature = 'demo:reset {--force : Do not ask to confirm}';

    protected $description = 'Reset the demo provider (Ubuntu Skills Academy) to a clean state (not in production)';

    public function handle(TenantContext $context): int
    {
        if (! DemoGuard::allowed()) {
            $this->error('demo:reset never runs in production, except for live story runs (STORY_RUNS=true with a private DEMO_PASSWORD).');

            return self::FAILURE;
        }
        if (! $this->option('force') && ! $this->confirm('Remove the demo provider\'s learners, progress and results and seed it again?')) {
            return self::FAILURE;
        }
        $context->runAs(null, function (): void {
            $tenant = Tenant::withTrashed()->where('slug', self::SLUG)->first();
            if ($tenant !== null) {
                foreach ($tenant->domains()->pluck('host') as $host) {
                    Cache::forget('tenancy:host:'.$host);
                }
                DB::transaction(function () use ($tenant): void {
                    // Only here, only inside this transaction: the demo provider's invoices may go with it.
                    DB::statement("SET LOCAL app.demo_reset = 'on'");
                    $tenant->forceDelete(); // permanently: everything that belongs to it cascades
                });
            }
        }, platform: true);
        $this->call('db:seed', ['--class' => DemoSeeder::class, '--force' => true]);
        $this->info('The demo provider is fresh again.');

        return self::SUCCESS;
    }
}
