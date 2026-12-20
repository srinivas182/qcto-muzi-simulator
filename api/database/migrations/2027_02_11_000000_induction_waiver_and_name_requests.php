<?php

declare(strict_types=1);

use App\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 5c-3 (Srini, 20 Dec 2026): a learner signs their induction before starting; staff may let one start first (with a
 * reason, audited). A learner whose name is wrong asks the academy to correct it (they cannot change their legal
 * name themselves: it must match their ID for QCTO).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('enrolments', function (Blueprint $t): void {
            $t->timestampTz('induction_waived_at')->nullable();
            $t->foreignUuid('induction_waived_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('induction_waived_reason', 300)->nullable();
        });
        Schema::create('name_requests', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $t->foreignUuid('learner_id')->constrained()->cascadeOnDelete();
            $t->string('first_names', 120);
            $t->string('surname', 120);
            $t->string('reason', 300);
            $t->string('status', 10)->default('pending'); // pending · done · declined
            $t->foreignUuid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestampTz('decided_at')->nullable();
            $t->string('note', 300)->nullable();
            $t->timestampsTz();
            $t->index(['learner_id', 'status']);
        });
        Rls::enable('name_requests');
    }

    public function down(): void
    {
        Rls::disable('name_requests');
        Schema::dropIfExists('name_requests');
        Schema::table('enrolments', fn (Blueprint $t) => $t->dropColumn(['induction_waived_at', 'induction_waived_by', 'induction_waived_reason']));
    }
};
