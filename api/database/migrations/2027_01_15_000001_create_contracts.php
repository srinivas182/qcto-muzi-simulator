<?php

declare(strict_types=1);

use App\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * U7-3c (Srini, 18 Dec 2026): contracting. A learner's agreement (and employment contract) is filled from the
 * records and signed online by the learner, the employer and the provider: typed name, a one-time code to the
 * signer's phone, and their location (mandatory; far away or abroad is allowed but alerted). The learner starts
 * only when every signature is in. Stipend bank details are kept encrypted for finance.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contracts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('enrolment_id')->constrained()->cascadeOnDelete();
            $table->string('status', 10)->default('signing'); // signing | signed | cancelled
            $table->jsonb('kinds'); // the documents signed together
            $table->jsonb('final_ids')->nullable(); // the final documents once everyone has signed
            $table->foreignUuid('started_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('signed_at')->nullable();
            $table->timestamps();
        });
        Rls::enable('contracts');

        Schema::create('signature_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('contract_id')->constrained()->cascadeOnDelete();
            $table->string('role', 12); // learner | employer | provider
            $table->string('name', 160);
            $table->string('phone', 20);
            $table->string('email', 190)->nullable();
            $table->string('token_hash', 64)->unique();
            $table->string('status', 10)->default('pending'); // pending | signed | cancelled
            $table->string('signed_name', 160)->nullable();
            $table->timestamp('signed_at')->nullable();
            $table->string('ip', 45)->nullable();
            $table->decimal('latitude', 8, 4)->nullable(); // rounded to about 10 m; shown rounded to about 100 m
            $table->decimal('longitude', 8, 4)->nullable();
            $table->unsignedInteger('accuracy_m')->nullable();
            $table->string('location_flag', 10)->nullable(); // far | abroad | in_person
            $table->unsignedInteger('distance_km')->nullable();
            $table->foreignUuid('confirmed_by')->nullable()->constrained('users')->nullOnDelete(); // in person: the centre manager
            $table->timestamp('expires_at');
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
        });
        Rls::enable('signature_requests');

        Schema::create('learner_bank_accounts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('learner_id')->unique()->constrained()->cascadeOnDelete();
            $table->text('details_encrypted'); // holder, bank, account number, branch code, type
            $table->string('account_last4', 4);
            $table->string('bank', 60);
            $table->timestamps();
        });
        Rls::enable('learner_bank_accounts');

        Schema::table('enrolments', function (Blueprint $table) {
            $table->string('contract_status', 10)->nullable(); // NULL (no contract needed) | pending | signed
        });
        Schema::table('projects', function (Blueprint $table) {
            $table->unsignedSmallInteger('replacement_months')->default(3);
        });
    }

    public function down(): void
    {
        Schema::table('projects', fn (Blueprint $t) => $t->dropColumn('replacement_months'));
        Schema::table('enrolments', fn (Blueprint $t) => $t->dropColumn('contract_status'));
        foreach (['learner_bank_accounts', 'signature_requests', 'contracts'] as $t) {
            Rls::disable($t);
            Schema::dropIfExists($t);
        }
    }
};
