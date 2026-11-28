<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Assessment\PortfolioExport;
use App\Models\Cohort;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Builds a large cohort's Portfolio of Evidence in the background (Sprint 5.6), so the request returns at once.
 * The ZIP is kept privately for EXPORTS_HOURS for the person who asked, then deleted by `learning:daily`.
 */
final class BuildCohortPortfolio implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $timeout = 600;

    public int $tries = 1;

    public function __construct(public string $exportId, public string $tenantId, public string $cohortId, public string $userId) {}

    public static function key(string $id): string
    {
        return 'poe-export:'.$id;
    }

    public function handle(PortfolioExport $export, TenantContext $context): void
    {
        $tenant = Tenant::query()->findOrFail($this->tenantId);
        $state = (array) Cache::get(self::key($this->exportId), []);
        try {
            $context->runAs($tenant, function () use ($export, $tenant, &$state): void {
                $tmp = $export->cohort($tenant, Cohort::query()->findOrFail($this->cohortId), User::query()->findOrFail($this->userId));
                $path = "exports/{$this->tenantId}/{$this->exportId}.zip";
                Storage::disk('local')->put($path, (string) file_get_contents($tmp));
                @unlink($tmp);
                $state = ['status' => 'ready', 'path' => $path] + $state;
            });
        } catch (Throwable $e) {
            report($e);
            $state = ['status' => 'failed'] + $state;
        }
        Cache::put(self::key($this->exportId), $state, now()->addHours(PortfolioExport::EXPORTS_HOURS));
    }
}
