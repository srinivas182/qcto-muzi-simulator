<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 5c-S (Srini, 20 Dec 2026): the signing record (time to the second, IP, device, location, how the signer proved
 * who they are) for every electronic signature: induction (learner and academy), contracts (each signer), the
 * workplace mentor's statement, and the academy's signature on each issued document.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('induction_records', function (Blueprint $t): void {
            $t->jsonb('learner_evidence')->nullable();
            $t->jsonb('staff_evidence')->nullable();
        });
        Schema::table('signature_requests', fn (Blueprint $t) => $t->jsonb('evidence')->nullable());
        Schema::table('workplaces', fn (Blueprint $t) => $t->jsonb('mentor_evidence')->nullable());
        Schema::table('issued_documents', fn (Blueprint $t) => $t->jsonb('issued_evidence')->nullable());
    }

    public function down(): void
    {
        Schema::table('induction_records', fn (Blueprint $t) => $t->dropColumn(['learner_evidence', 'staff_evidence']));
        Schema::table('signature_requests', fn (Blueprint $t) => $t->dropColumn('evidence'));
        Schema::table('workplaces', fn (Blueprint $t) => $t->dropColumn('mentor_evidence'));
        Schema::table('issued_documents', fn (Blueprint $t) => $t->dropColumn('issued_evidence'));
    }
};
