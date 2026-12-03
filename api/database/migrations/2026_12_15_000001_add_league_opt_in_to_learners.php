<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The class league (Sprint W3.5): a learner appears by first name and initial only after choosing to join. The
 * time they joined is the consent record (POPIA); leaving clears it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('learners', fn (Blueprint $table) => $table->timestampTz('league_joined_at')->nullable());
    }

    public function down(): void
    {
        Schema::table('learners', fn (Blueprint $table) => $table->dropColumn('league_joined_at'));
    }
};
