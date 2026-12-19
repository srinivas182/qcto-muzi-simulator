<?php

declare(strict_types=1);

use App\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** SF-3c: the induction checklist per enrolment, signed by the learner and countersigned by the academy. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('induction_records', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $t->foreignUuid('enrolment_id')->unique()->constrained()->cascadeOnDelete();
            $t->jsonb('items'); // the items as the learner saw and ticked them
            $t->string('learner_name', 160);
            $t->timestampTz('learner_signed_at');
            $t->string('learner_ip', 45)->nullable();
            $t->string('learner_device', 160)->nullable();
            $t->foreignUuid('staff_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('staff_name', 160)->nullable();
            $t->timestampTz('staff_signed_at')->nullable();
            $t->foreignUuid('issued_document_id')->nullable()->constrained()->nullOnDelete();
            $t->timestampsTz();
        });
        Rls::enable('induction_records');
    }

    public function down(): void
    {
        Rls::disable('induction_records');
        Schema::dropIfExists('induction_records');
    }
};
