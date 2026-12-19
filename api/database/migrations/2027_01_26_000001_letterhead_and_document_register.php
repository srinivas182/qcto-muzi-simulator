<?php

declare(strict_types=1);

use App\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SF-3a: a centre's own phone and e-mail (it already has an address) for its documents, and the register of issued documents (numbers,
 * file fingerprints and the public check code behind each QR code).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('centres', function (Blueprint $t): void {
            $t->string('phone', 20)->nullable();
            $t->string('email', 190)->nullable();
        });

        Schema::create('issued_documents', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $t->string('number', 30);
            $t->string('kind', 40);
            $t->string('title', 160);
            $t->string('subject_type', 40)->nullable();
            $t->uuid('subject_id')->nullable();
            $t->foreignUuid('centre_id')->nullable()->constrained()->nullOnDelete();
            $t->string('code', 32)->unique(); // public check code (random; reveals nothing by itself)
            $t->char('sha256', 64)->nullable();
            $t->foreignUuid('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestampTz('issued_at');
            $t->timestampTz('withdrawn_at')->nullable();
            $t->string('withdrawn_reason', 300)->nullable();
            $t->timestampsTz();
            $t->unique(['tenant_id', 'number']);
            $t->index(['tenant_id', 'subject_type', 'subject_id']);
        });
        Rls::enable('issued_documents');
    }

    public function down(): void
    {
        Rls::disable('issued_documents');
        Schema::dropIfExists('issued_documents');
        Schema::table('centres', fn (Blueprint $t) => $t->dropColumn(['phone', 'email']));
    }
};
