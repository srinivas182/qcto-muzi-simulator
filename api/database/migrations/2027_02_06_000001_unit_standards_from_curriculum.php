<?php

declare(strict_types=1);

use App\Models\Programme;
use App\Programmes\UnitStandards;
use App\Tenancy\TenantContext;
use Illuminate\Database\Migrations\Migration;

/** Srini, 20 Dec 2026: legacy programmes with no unit standards get them from their imported curriculum. */
return new class extends Migration
{
    public function up(): void
    {
        app(TenantContext::class)->runAs(null, function (): void {
            Programme::query()->get()->each(fn (Programme $p) => app(UnitStandards::class)->autoFill($p));
        }, platform: true);
    }

    public function down(): void
    {
        // The lists stay: they are ordinary programme data from here on.
    }
};
