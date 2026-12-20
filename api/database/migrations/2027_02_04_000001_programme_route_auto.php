<?php

declare(strict_types=1);

use App\Models\Programme;
use App\Programmes\ProgrammeRoute;
use App\Tenancy\TenantContext;
use Illuminate\Database\Migrations\Migration;

/** SF-4a-6: programmes with no route get the one their curriculum shows (QCTO or legacy with its SETA). HQ can change it. */
return new class extends Migration
{
    public function up(): void
    {
        app(TenantContext::class)->runAs(null, function (): void {
            Programme::query()->whereNull('route')->get()->each(fn (Programme $p) => app(ProgrammeRoute::class)->autoSet($p));
        }, platform: true);
    }

    public function down(): void
    {
        // Leaves the routes in place: they are ordinary programme settings from here on.
    }
};
