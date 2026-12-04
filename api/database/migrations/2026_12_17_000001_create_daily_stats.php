<?php

declare(strict_types=1);

use App\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 9.1: one row per provider per day (South African time), written each night, so reports show trends
 * without scanning every run. Counts only: no learner is named here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('daily_stats', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->date('day');
            $table->unsignedInteger('active_learners')->default(0);
            $table->unsignedInteger('runs')->default(0);
            $table->unsignedInteger('passes')->default(0);
            $table->unsignedInteger('lessons')->default(0);
            $table->unsignedInteger('check_ins')->default(0);
            $table->unsignedInteger('marks')->default(0); // register places held (attended + absent)
            $table->unsignedInteger('decisions')->default(0);
            $table->unsignedInteger('competent')->default(0);
            $table->timestampsTz();
            $table->unique(['tenant_id', 'day']);
        });
        Rls::enable('daily_stats');
        Schema::table('tenants', fn (Blueprint $table) => $table->boolean('weekly_digest')->default(true));
    }

    public function down(): void
    {
        Schema::table('tenants', fn (Blueprint $table) => $table->dropColumn('weekly_digest'));
        Rls::disable('daily_stats');
        Schema::dropIfExists('daily_stats');
    }
};
