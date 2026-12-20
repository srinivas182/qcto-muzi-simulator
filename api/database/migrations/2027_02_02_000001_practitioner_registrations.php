<?php

declare(strict_types=1);

use App\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SF-4a-1 (MICT exit verification, 20 Dec 2026): each assessor's and moderator's SETA registration (number, scope,
 * expiry, registration letter, signed SLA), and the academy's accreditation scope and letter. Files are stored encrypted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('practitioner_registrations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 10);                         // assessor | moderator
            $table->string('seta', 20)->default('MICT');
            $table->string('registration_number', 40)->nullable();
            $table->text('scope')->nullable();                   // the qualifications or unit standards it covers
            $table->date('expires_on')->nullable();
            $table->string('letter_path')->nullable();           // registration letter (encrypted file)
            $table->string('sla_path')->nullable();              // signed service level agreement (encrypted file)
            $table->date('sla_signed_on')->nullable();
            $table->foreignUuid('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['tenant_id', 'user_id', 'role', 'seta']);
        });
        Rls::enable('practitioner_registrations');

        Schema::table('tenants', function (Blueprint $table) {
            $table->text('accreditation_scope')->nullable();
            $table->string('accreditation_letter_path')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn(['accreditation_scope', 'accreditation_letter_path']);
        });
        Rls::disable('practitioner_registrations');
        Schema::dropIfExists('practitioner_registrations');
    }
};
