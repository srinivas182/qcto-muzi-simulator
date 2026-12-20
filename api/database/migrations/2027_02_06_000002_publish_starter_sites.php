<?php

declare(strict_types=1);

use App\Models\Tenant;
use App\Sites\ProviderSite;
use App\Tenancy\TenantContext;
use Illuminate\Database\Migrations\Migration;

/** 20 Dec 2026: academies that never touched their website get the starter site, so their address opens it (not sign-in). */
return new class extends Migration
{
    public function up(): void
    {
        app(TenantContext::class)->runAs(null, function (): void {
            Tenant::query()->whereNull('site')->whereNull('site_draft')->whereNull('site_published_at')->where('status', '!=', Tenant::STATUS_ARCHIVED)->get()
                ->each(fn (Tenant $t) => app(ProviderSite::class)->publishStarter($t));
        }, platform: true);
    }

    public function down(): void
    {
        // Sites stay: academies edit or switch them off themselves.
    }
};
