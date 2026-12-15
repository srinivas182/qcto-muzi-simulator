<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** U2-1: a fourth level, L4 (expert), which HQ can set on a scenario. */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE activities DROP CONSTRAINT IF EXISTS activities_difficulty');
        DB::statement("ALTER TABLE activities ADD CONSTRAINT activities_difficulty CHECK (difficulty IS NULL OR difficulty IN ('easy', 'medium', 'tough', 'expert'))");
    }

    public function down(): void
    {
        DB::statement("UPDATE activities SET difficulty = 'tough' WHERE difficulty = 'expert'");
        DB::statement('ALTER TABLE activities DROP CONSTRAINT IF EXISTS activities_difficulty');
        DB::statement("ALTER TABLE activities ADD CONSTRAINT activities_difficulty CHECK (difficulty IS NULL OR difficulty IN ('easy', 'medium', 'tough'))");
    }
};
