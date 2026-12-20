<?php

declare(strict_types=1);

use App\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 5c-4 (agreed with Srini, 21 Dec 2026): attendance with the learner's own registered phone instead of photos.
 *
 * A learner registers their phone once (signed in); a facilitator approves it in person. The phone holds a private
 * key that never leaves it; check-in signs the code on the class screen with that key, so no sign-in or photo is
 * needed and another phone cannot check in for them. Registers also keep the facilitator's location when opened,
 * a headcount, and "I'm still here" checks during the session.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_devices', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('learner_id')->constrained()->cascadeOnDelete();
            $table->text('public_key'); // PEM (P-256); the private key stays on the phone
            $table->uuid('browser_id')->nullable(); // the phone's own id, to spot one phone used for two learners
            $table->string('label', 120)->nullable(); // "Chrome on Android"
            $table->string('status', 10)->default('pending'); // pending · active · declined · revoked
            $table->string('note', 200)->nullable(); // why it was declined or removed
            $table->foreignUuid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->timestampTz('last_used_at')->nullable();
            $table->jsonb('evidence')->nullable(); // when, where and from which device it was registered
            $table->timestampsTz();
            $table->index(['tenant_id', 'learner_id', 'status']);
            $table->index(['tenant_id', 'browser_id']);
        });
        Rls::enable('attendance_devices');

        Schema::table('attendance_marks', function (Blueprint $table) {
            $table->string('method', 10)->nullable(); // phone · code · manual
            $table->foreignUuid('device_id')->nullable()->constrained('attendance_devices')->nullOnDelete();
            $table->timestampTz('checked_out_at')->nullable();
            $table->jsonb('confirmations')->default('[]'); // the "I'm still here" checks answered: ping ids
            $table->jsonb('evidence')->nullable();
        });
        Schema::table('attendance_sessions', function (Blueprint $table) {
            $table->jsonb('opened_evidence')->nullable(); // the facilitator's location when opening
            $table->unsignedInteger('opener_distance_m')->nullable();
            $table->unsignedSmallInteger('headcount')->nullable();
            $table->timestampTz('headcount_at')->nullable();
            $table->jsonb('pings')->default('[]'); // "I'm still here" checks: [{id, at, until}]
        });
    }

    public function down(): void
    {
        Schema::table('attendance_sessions', fn (Blueprint $table) => $table->dropColumn(['opened_evidence', 'opener_distance_m', 'headcount', 'headcount_at', 'pings']));
        Schema::table('attendance_marks', function (Blueprint $table) {
            $table->dropConstrainedForeignId('device_id');
            $table->dropColumn(['method', 'checked_out_at', 'confirmations', 'evidence']);
        });
        Rls::disable('attendance_devices');
        Schema::dropIfExists('attendance_devices');
    }
};
