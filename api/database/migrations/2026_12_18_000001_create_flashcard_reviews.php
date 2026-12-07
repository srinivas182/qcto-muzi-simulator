<?php

declare(strict_types=1);

use App\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint W4.1: spaced review of flashcards. One row per learner per card (its Leitner box and when it is due),
 * and one row per review made on a phone (the phone's id makes sending twice safe).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('flashcard_states', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('enrolment_id')->constrained()->cascadeOnDelete();
            $table->string('card', 80); // activity id : block id : index
            $table->unsignedTinyInteger('box')->default(0);
            $table->date('due_on');
            $table->unsignedSmallInteger('reps')->default(0);
            $table->unsignedSmallInteger('lapses')->default(0);
            $table->timestampTz('last_reviewed_at')->nullable();
            $table->timestampsTz();
            $table->unique(['enrolment_id', 'card']);
            $table->index(['enrolment_id', 'due_on']);
        });
        Rls::enable('flashcard_states');

        Schema::create('flashcard_reviews', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('enrolment_id')->constrained()->cascadeOnDelete();
            $table->uuid('client_id')->unique();
            $table->string('card', 80);
            $table->string('grade', 8); // again | good
            $table->timestampTz('reviewed_at');
            $table->timestampsTz();
            $table->index(['enrolment_id', 'reviewed_at']);
        });
        Rls::enable('flashcard_reviews');
    }

    public function down(): void
    {
        Rls::disable('flashcard_reviews');
        Schema::dropIfExists('flashcard_reviews');
        Rls::disable('flashcard_states');
        Schema::dropIfExists('flashcard_states');
    }
};
