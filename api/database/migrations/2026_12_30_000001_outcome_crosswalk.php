<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint C6c: when a programme moves to a new outcome framework (an imported curriculum), its content comes across and
 * keeps the codes it was tagged with as "source outcomes"; the crosswalk says which new outcomes each earlier one
 * serves. The AI proposes, an expert confirms; only confirmed entries link content. Catalogue data, no tenant.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activities', fn (Blueprint $table) => $table->jsonb('source_outcomes')->nullable());
        Schema::table('assessment_tasks', fn (Blueprint $table) => $table->jsonb('source_outcomes')->nullable());
        Schema::create('outcome_crosswalks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('programme_id')->constrained()->cascadeOnDelete();
            $table->string('from_code', 20);
            $table->string('to_code', 20);
            $table->string('status', 12); // proposed · confirmed
            $table->string('reason', 300)->nullable();
            $table->foreignUuid('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('confirmed_at')->nullable();
            $table->timestampsTz();
            $table->unique(['programme_id', 'from_code', 'to_code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('outcome_crosswalks');
        Schema::table('assessment_tasks', fn (Blueprint $table) => $table->dropColumn('source_outcomes'));
        Schema::table('activities', fn (Blueprint $table) => $table->dropColumn('source_outcomes'));
    }
};
