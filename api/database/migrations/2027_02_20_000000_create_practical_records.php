<?php

declare(strict_types=1);

use App\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PE-1a (approved by Srini, 25 Dec 2026): practical evidence from the live class. The facilitator records the real
 * work of each present learner on the open register, with photos taken in the class; every capture keeps where, when,
 * from which IP and device and by whom (`capture`).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendance_sessions', function (Blueprint $table) {
            $table->foreignUuid('practical_task_id')->nullable()->constrained('assessment_tasks')->nullOnDelete(); // today's practical task
        });
        Schema::create('practical_records', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('attendance_session_id')->constrained('attendance_sessions')->cascadeOnDelete();
            $table->foreignUuid('enrolment_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('assessment_task_id')->nullable()->constrained('assessment_tasks')->nullOnDelete();
            $table->string('status', 20); // done · done_with_help · not_yet · not_today · note · withdrawn
            $table->string('note', 500)->nullable();
            $table->jsonb('checklist')->nullable(); // [{item, met}]
            $table->unsignedSmallInteger('try')->default(1);
            $table->jsonb('flags')->default('[]');
            $table->foreignUuid('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->jsonb('capture'); // GPS, accuracy, IP, device, server time, who (SigningEvidence)
            $table->unsignedInteger('distance_m')->nullable(); // from the centre
            $table->uuid('client_id')->nullable()->unique(); // offline: sent once
            $table->string('withdrawn_reason', 300)->nullable();
            $table->jsonb('withdrawn_capture')->nullable();
            $table->timestampsTz();
            $table->index(['attendance_session_id', 'enrolment_id']);
            $table->index(['enrolment_id', 'assessment_task_id']);
        });
        Rls::enable('practical_records');
        Schema::create('practical_photos', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('attendance_session_id')->constrained('attendance_sessions')->cascadeOnDelete();
            $table->string('path', 300);
            $table->char('sha256', 64);
            $table->unsignedInteger('bytes');
            $table->timestampTz('taken_at')->nullable(); // the camera file's own time, as the phone sent it
            $table->jsonb('flags')->default('[]');
            $table->foreignUuid('taken_by')->nullable()->constrained('users')->nullOnDelete();
            $table->jsonb('capture');
            $table->uuid('client_id')->nullable()->unique();
            $table->timestampsTz();
            $table->index(['tenant_id', 'sha256']);
        });
        Rls::enable('practical_photos');
        Schema::create('practical_photo_record', function (Blueprint $table) { // one group photo, many learners
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('practical_photo_id')->constrained('practical_photos')->cascadeOnDelete();
            $table->foreignUuid('practical_record_id')->constrained('practical_records')->cascadeOnDelete();
            $table->primary(['practical_photo_id', 'practical_record_id']);
        });
        Rls::enable('practical_photo_record');
    }

    public function down(): void
    {
        foreach (['practical_photo_record', 'practical_photos', 'practical_records'] as $t) {
            Rls::disable($t);
            Schema::dropIfExists($t);
        }
        Schema::table('attendance_sessions', fn (Blueprint $table) => $table->dropConstrainedForeignId('practical_task_id'));
    }
};
