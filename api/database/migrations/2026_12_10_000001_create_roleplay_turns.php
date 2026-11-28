<?php

declare(strict_types=1);

use App\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 6.3b: AI customer roleplay. Each turn is the learner's own words, the AI customer's answer and whether the
 * reply covered the step. Turns are evidence: the assessor and moderator can read them, and they follow the same
 * retention as the attempt they belong to.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roleplay_turns', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('enrolment_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('activity_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('content_version');
            $table->string('step_id', 12);
            $table->text('said');                 // the learner's words
            $table->boolean('ok');                // did the reply cover what the step asks?
            $table->text('reply');                // the AI customer's answer
            $table->text('feedback')->nullable(); // a short note for the learner
            $table->timestampsTz();
            $table->index(['enrolment_id', 'activity_id']);
        });
        Rls::enable('roleplay_turns');
    }

    public function down(): void
    {
        Rls::disable('roleplay_turns');
        Schema::dropIfExists('roleplay_turns');
    }
};
