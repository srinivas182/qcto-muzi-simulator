<?php

declare(strict_types=1);

use App\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * U2-2 (Srini, 15 Dec 2026): the mid-course and final assessments. Each attempt is a fresh paper (Part A questions by
 * blueprint over the units, Part B unseen real jobs), timed; the full record (paper, answers per unit, jobs and their
 * marks, time) is kept per academy (RLS) for the provider reports.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('course_assessments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('enrolment_id')->constrained()->cascadeOnDelete();
            $table->string('stage', 8);
            $table->unsignedSmallInteger('attempt');
            $table->jsonb('paper');
            $table->jsonb('jobs');
            $table->timestampTz('started_at');
            $table->timestampTz('deadline_at');
            $table->jsonb('part_a')->nullable();
            $table->unsignedSmallInteger('a_score')->nullable();
            $table->timestampTz('a_submitted_at')->nullable();
            $table->jsonb('part_b')->nullable();
            $table->unsignedSmallInteger('b_score')->nullable();
            $table->unsignedSmallInteger('score')->nullable();
            $table->boolean('passed')->nullable();
            $table->timestampTz('finished_at')->nullable();
            $table->timestampsTz();
            $table->unique(['enrolment_id', 'stage', 'attempt']);
        });
        DB::statement("ALTER TABLE course_assessments ADD CONSTRAINT course_assessments_stage CHECK (stage IN ('mid', 'final'))");
        Rls::enable('course_assessments');
    }

    public function down(): void
    {
        Schema::dropIfExists('course_assessments');
    }
};
