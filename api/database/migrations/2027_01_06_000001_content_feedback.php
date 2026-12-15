<?php

declare(strict_types=1);

use App\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * U2-3b (Srini, 15 Dec 2026): content goes live without review; Muzi's team test it as learners and trainers and
 * send feedback on a step ("Looks right", "Needs a change", "Wrong or unsafe"), with the words they highlighted.
 * Kept per academy (RLS); HQ reads it in the feedback inbox.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_feedback', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('enrolment_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('activity_id')->nullable()->constrained()->nullOnDelete();
            $table->string('step', 60);
            $table->string('verdict', 8);
            $table->text('body')->nullable();
            $table->string('quote', 500)->nullable();
            $table->foreignUuid('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('resolved_at')->nullable();
            $table->string('resolved_by', 120)->nullable();
            $table->timestampsTz();
            $table->index(['resolved_at', 'created_at']);
        });
        DB::statement("ALTER TABLE content_feedback ADD CONSTRAINT content_feedback_verdict CHECK (verdict IN ('right', 'change', 'wrong'))");
        Rls::enable('content_feedback');
    }

    public function down(): void
    {
        Schema::dropIfExists('content_feedback');
    }
};
