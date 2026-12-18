<?php

declare(strict_types=1);

use App\Authorization\RoleRegistry;
use App\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * U7-2b (Srini, 18 Dec 2026): contracting companies (the employers who recruit, place and mentor learners on a SETA
 * project). A company contact gets access to one project at a time, until an end date.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('companies', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name', 160);
            $table->string('registration_number', 40)->nullable();
            $table->string('sdl_number', 20)->nullable();
            $table->string('address', 300)->nullable();
            $table->string('contact_name', 120)->nullable();
            $table->string('contact_phone', 30)->nullable();
            $table->string('contact_email', 160)->nullable();
            $table->timestamps();
        });
        Rls::enable('companies');

        Schema::create('project_companies', function (Blueprint $table) {
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('project_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('company_id')->constrained()->cascadeOnDelete();
            $table->primary(['project_id', 'company_id']);
        });
        Rls::enable('project_companies');

        Schema::create('company_access', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('company_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('project_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('invitation_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->date('ends_on');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamp('warned_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        Rls::enable('company_access');

        Schema::table('enrolments', function (Blueprint $table) {
            $table->foreignUuid('company_id')->nullable()->constrained()->nullOnDelete(); // the contracting company the learner is with
        });
        Schema::table('workplaces', function (Blueprint $table) {
            $table->foreignUuid('company_id')->nullable()->constrained()->nullOnDelete();
        });
        RoleRegistry::syncSystemRoles(); // the new Company contact role
    }

    public function down(): void
    {
        Schema::table('workplaces', fn (Blueprint $t) => $t->dropConstrainedForeignId('company_id'));
        Schema::table('enrolments', fn (Blueprint $t) => $t->dropConstrainedForeignId('company_id'));
        Rls::disable('company_access');
        Schema::dropIfExists('company_access');
        Rls::disable('project_companies');
        Schema::dropIfExists('project_companies');
        Rls::disable('companies');
        Schema::dropIfExists('companies');
    }
};
