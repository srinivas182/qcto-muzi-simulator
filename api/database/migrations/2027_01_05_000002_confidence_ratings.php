<?php

declare(strict_types=1);

use App\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * P5-2 (15 Dec 2026): the confidence meter. After working on an outcome the learner says how sure they feel (1 not
 * sure, 2 quite sure, 3 sure); it is compared with what they proved, and the facilitator sees where the two differ.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('confidence_ratings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('enrolment_id')->constrained()->cascadeOnDelete();
            $table->string('outcome', 20);
            $table->unsignedTinyInteger('level'); // 1 not sure · 2 quite sure · 3 sure
            $table->timestampsTz();
            $table->unique(['enrolment_id', 'outcome']);
        });
        Rls::enable('confidence_ratings');
    }

    public function down(): void
    {
        Schema::dropIfExists('confidence_ratings');
    }
};
