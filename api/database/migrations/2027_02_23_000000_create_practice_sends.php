<?php

declare(strict_types=1);

use App\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PE-1b (decision 2, Srini 25 Dec 2026): simulators stay a value add. After class the facilitator sends the simulator
 * that matches today's task to the class or to the learners who are not there yet; the learner sees it with their
 * practical work and gets a bell message.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('practice_sends', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('attendance_session_id')->constrained('attendance_sessions')->cascadeOnDelete();
            $table->foreignUuid('activity_id')->constrained('activities')->cascadeOnDelete();
            $table->foreignUuid('enrolment_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->unique(['attendance_session_id', 'activity_id', 'enrolment_id']);
            $table->index('enrolment_id');
        });
        Rls::enable('practice_sends');
    }

    public function down(): void
    {
        Rls::disable('practice_sends');
        Schema::dropIfExists('practice_sends');
    }
};
