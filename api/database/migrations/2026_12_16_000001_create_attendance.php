<?php

declare(strict_types=1);

use App\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 8.1: attendance registers. A facilitator opens a register for a class session; learners check in with
 * the rotating code, a selfie and their location; the facilitator can mark by hand. One mark per learner per
 * session. Selfies live on the private disk and are deleted after the provider's retention period.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_sessions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('cohort_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('centre_id')->nullable()->constrained()->nullOnDelete();
            $table->string('place', 10)->default('centre'); // centre | online
            $table->string('title', 120)->nullable();
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at');
            $table->unsignedSmallInteger('grace_minutes')->default(15);
            $table->string('secret', 64); // for the rotating code; never sent to learners
            $table->foreignUuid('opened_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('closed_at')->nullable();
            $table->timestampsTz();
            $table->index(['tenant_id', 'cohort_id', 'starts_at']);
        });
        Rls::enable('attendance_sessions');

        Schema::create('attendance_marks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('session_id')->constrained('attendance_sessions')->cascadeOnDelete();
            $table->foreignUuid('enrolment_id')->constrained()->cascadeOnDelete();
            $table->uuid('client_id')->nullable()->unique(); // the phone's id for an offline check-in (safe to resend)
            $table->string('status', 10); // present | late | absent
            $table->jsonb('flags')->default('[]'); // outside · no_location · offline
            $table->string('source', 10); // learner | manual
            $table->timestampTz('checked_in_at')->nullable();
            $table->decimal('latitude', 9, 6)->nullable();
            $table->decimal('longitude', 9, 6)->nullable();
            $table->unsignedInteger('accuracy_m')->nullable();
            $table->unsignedInteger('distance_m')->nullable();
            $table->string('selfie_path')->nullable();
            $table->unsignedInteger('selfie_bytes')->nullable();
            $table->string('reason', 200)->nullable(); // why a facilitator marked by hand
            $table->foreignUuid('marked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->unique(['session_id', 'enrolment_id']);
        });
        Rls::enable('attendance_marks');

        Schema::table('tenants', fn (Blueprint $table) => $table->unsignedSmallInteger('selfie_days')->default(90));
    }

    public function down(): void
    {
        Schema::table('tenants', fn (Blueprint $table) => $table->dropColumn('selfie_days'));
        Rls::disable('attendance_marks');
        Schema::dropIfExists('attendance_marks');
        Rls::disable('attendance_sessions');
        Schema::dropIfExists('attendance_sessions');
    }
};
