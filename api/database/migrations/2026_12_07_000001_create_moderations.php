<?php

declare(strict_types=1);

use App\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 5.4: internal moderation. Each sampled assessor judgement (a practical decision or a marked test) is
 * one moderation item; a learner's appeal is one too. A judgement sent back is withdrawn (it no longer counts as
 * an opportunity) and returns to the assessor.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('moderations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('subject_type', 10);                       // decision · sitting
            $table->uuid('subject_id');
            $table->foreignUuid('enrolment_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('assessor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason', 14);                             // not_yet · new_assessor · random · appeal
            $table->text('appeal_text')->nullable();                  // the learner's reason, for appeals
            $table->string('status', 10)->default('open');            // open · agreed · sent_back
            $table->foreignUuid('moderator_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('note')->nullable();
            $table->timestampTz('decided_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'subject_type', 'subject_id', 'reason']);
            $table->index(['tenant_id', 'status', 'created_at']);
        });
        Rls::enable('moderations');
        Schema::table('assessment_decisions', fn (Blueprint $table) => $table->timestampTz('withdrawn_at')->nullable());
    }

    public function down(): void
    {
        Schema::table('assessment_decisions', fn (Blueprint $table) => $table->dropColumn('withdrawn_at'));
        Rls::disable('moderations');
        Schema::dropIfExists('moderations');
    }
};
