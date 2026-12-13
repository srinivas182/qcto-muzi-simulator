<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pilot go-live (Srini, 13 Dec 2026): HQ may put a programme's lessons, simulators and knowledge tests live before the
 * subject experts have reviewed them; the experts review afterwards and HQ fixes what they report. Nothing is marked as
 * reviewed: the review records stay empty until an expert signs off. Catalogue data, no tenant.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('programmes', function (Blueprint $table) {
            $table->boolean('pilot_live')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('programmes', fn (Blueprint $table) => $table->dropColumn('pilot_live'));
    }
};
