<?php

declare(strict_types=1);

use App\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * U7-2a (Srini, 18 Dec 2026): a project is one SETA contract: who funds it, how many learners, which centres take
 * part, the dates the SETA expects things, and the tranches it pays against evidence. Classes belong to a project.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('projects', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name', 160);
            $table->string('funding_seta', 80);
            $table->string('contract_number', 80)->nullable();
            $table->string('type', 20); // learnership | skills_programme | internship
            $table->jsonb('programme_ids'); // the programmes this contract covers
            $table->unsignedInteger('intake_target');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->unsignedInteger('allowance_cents')->nullable(); // monthly learner allowance (stipend)
            $table->unsignedSmallInteger('mentor_ratio')->default(5); // learners per mentor before a warning
            $table->jsonb('sla'); // [{key, label, due_on, done_on}]
            $table->string('status', 10)->default('active'); // active | closed
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['tenant_id', 'status']);
        });
        Rls::enable('projects');

        Schema::create('project_centres', function (Blueprint $table) {
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('project_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('centre_id')->constrained()->cascadeOnDelete();
            $table->primary(['project_id', 'centre_id']);
        });
        Rls::enable('project_centres');

        Schema::create('project_tranches', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('project_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('name', 160);
            $table->decimal('percent', 5, 2)->nullable();
            $table->unsignedBigInteger('amount_cents')->nullable();
            $table->date('due_on')->nullable();
            $table->jsonb('evidence'); // evidence keys the SETA asks for
            $table->jsonb('evidence_done'); // keys ticked by hand (the rest are counted from the records)
            $table->string('status', 10)->default('open'); // open | claimed | paid
            $table->date('claimed_on')->nullable();
            $table->date('paid_on')->nullable();
            $table->timestamps();
        });
        Rls::enable('project_tranches');

        Schema::table('cohorts', function (Blueprint $table) {
            $table->foreignUuid('project_id')->nullable()->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('cohorts', fn (Blueprint $t) => $t->dropConstrainedForeignId('project_id'));
        Rls::disable('project_tranches');
        Schema::dropIfExists('project_tranches');
        Rls::disable('project_centres');
        Schema::dropIfExists('project_centres');
        Rls::disable('projects');
        Schema::dropIfExists('projects');
    }
};
