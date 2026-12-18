<?php

declare(strict_types=1);

use App\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * U7-5b: exit by route. Each learner's exit steps (QCTO: SoR, SoWE, EISA registration and result, certificate;
 * legacy: exit verification, the SETA's outcome, certificate), and the SETA query tracker: each correction the SETA
 * asks for, with an owner, a due date and the evidence that closed it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exit_steps', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('enrolment_id')->constrained()->cascadeOnDelete();
            $table->string('key', 30);
            $table->date('done_on');
            $table->string('reference', 120)->nullable();
            $table->string('note', 500)->nullable();
            $table->foreignUuid('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['enrolment_id', 'key']);
        });
        Rls::enable('exit_steps');

        Schema::create('seta_queries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('project_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('cohort_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('enrolment_id')->nullable()->constrained()->nullOnDelete();
            $table->date('raised_on');
            $table->string('summary', 1000);
            $table->foreignUuid('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('due_on')->nullable();
            $table->string('status', 10)->default('open'); // open · closed
            $table->date('closed_on')->nullable();
            $table->string('closing_note', 1000)->nullable();
            $table->string('evidence_path', 200)->nullable(); // encrypted
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'due_on']);
        });
        Rls::enable('seta_queries');
    }

    public function down(): void
    {
        Rls::disable('seta_queries');
        Schema::dropIfExists('seta_queries');
        Rls::disable('exit_steps');
        Schema::dropIfExists('exit_steps');
    }
};
