<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * W9: a scenario's skill family (scenarios that practise the same skill on different jobs) and its difficulty
 * for real-job mode. Both optional: without a family a scenario belongs to its programme's family, and without a
 * difficulty one is worked out from its number of steps.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activities', function (Blueprint $table): void {
            $table->string('family', 60)->nullable();
            $table->string('difficulty', 8)->nullable();
        });
        DB::statement("ALTER TABLE activities ADD CONSTRAINT activities_difficulty CHECK (difficulty IS NULL OR difficulty IN ('easy', 'medium', 'tough'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE activities DROP CONSTRAINT IF EXISTS activities_difficulty');
        Schema::table('activities', function (Blueprint $table): void {
            $table->dropColumn(['family', 'difficulty']);
        });
    }
};
