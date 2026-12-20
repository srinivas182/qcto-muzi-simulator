<?php

declare(strict_types=1);

use App\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * OB-7 (Srini, 20 Dec 2026): learnership openings. An academy advertises an intake under a SETA project, with its
 * own page and apply link; applications from that link are tagged with the opening and the project. A CV is shared
 * with the host company only when the applicant agreed to it on the form.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('openings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('project_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('programme_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('centre_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('company_id')->nullable()->constrained()->nullOnDelete(); // the host employer, when known
            $table->string('slug', 80);
            $table->string('title', 160);
            $table->text('summary')->nullable();
            $table->text('requirements')->nullable(); // who may apply, in plain words
            $table->unsignedSmallInteger('seats')->nullable();
            $table->date('closes_on')->nullable();
            $table->string('status', 10)->default('draft'); // draft · open · closed
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'slug']);
            $table->index(['tenant_id', 'status']);
        });
        Rls::enable('openings');

        Schema::table('applications', function (Blueprint $table) {
            $table->foreignUuid('opening_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('project_id')->nullable()->constrained()->nullOnDelete();
            $table->timestampTz('cv_share_consent_at')->nullable(); // agreed to share the CV with the host company
            $table->index(['tenant_id', 'opening_id']);
        });
    }

    public function down(): void
    {
        Schema::table('applications', function (Blueprint $table) {
            $table->dropIndex(['tenant_id', 'opening_id']);
            $table->dropConstrainedForeignId('opening_id');
            $table->dropConstrainedForeignId('project_id');
            $table->dropColumn('cv_share_consent_at');
        });
        Rls::disable('openings');
        Schema::dropIfExists('openings');
    }
};
