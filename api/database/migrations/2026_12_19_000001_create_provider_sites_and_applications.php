<?php

declare(strict_types=1);

use App\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 10.1: each provider's public website (a draft and the published copy) and the applications it collects.
 * ID numbers are stored encrypted (with a hash to find duplicates and the last four digits to show), like learners'.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->jsonb('site_draft')->nullable();
            $table->jsonb('site')->nullable();
            $table->timestampTz('site_published_at')->nullable();
        });

        Schema::create('applications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('programme_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('centre_id')->nullable()->constrained()->nullOnDelete();
            $table->string('first_names', 120);
            $table->string('surname', 120);
            $table->string('id_type', 10); // sa_id | passport
            $table->text('id_number_encrypted');
            $table->string('id_number_hash', 64);
            $table->string('id_last4', 4);
            $table->string('phone', 20);
            $table->string('email', 190)->nullable();
            $table->string('start', 40)->nullable(); // the intake they would like, in their words
            $table->string('highest_grade', 40)->nullable();
            $table->string('heard_from', 40)->nullable();
            $table->string('locale', 5)->default('en');
            $table->string('consent_version', 20);
            $table->string('status', 12)->default('new'); // new · contacted · accepted · waitlist · declined
            $table->text('note')->nullable();
            $table->foreignUuid('learner_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('enrolment_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->timestampsTz();
            $table->index(['tenant_id', 'status', 'created_at']);
            $table->index(['tenant_id', 'id_number_hash']);
        });
        Rls::enable('applications');
    }

    public function down(): void
    {
        Rls::disable('applications');
        Schema::dropIfExists('applications');
        Schema::table('tenants', fn (Blueprint $table) => $table->dropColumn(['site_draft', 'site', 'site_published_at']));
    }
};
