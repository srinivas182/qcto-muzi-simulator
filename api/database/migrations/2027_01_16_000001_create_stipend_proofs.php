<?php

declare(strict_types=1);

use App\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * U7-4b (Srini, 18 Dec 2026): monthly stipend proof for a SETA project: the signed attendance register and the bank
 * statement showing the payments (Muzi: registers and bank statements are the proof). Encrypted; finance only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stipend_proofs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('project_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('company_id')->nullable()->constrained()->nullOnDelete(); // NULL: paid by the provider
            $table->date('month'); // first day of the month
            $table->string('register_path', 200)->nullable(); // encrypted files
            $table->string('statement_path', 200)->nullable();
            $table->unsignedInteger('learners_paid')->nullable();
            $table->unsignedBigInteger('amount_cents')->nullable();
            $table->foreignUuid('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['project_id', 'company_id', 'month']);
        });
        Rls::enable('stipend_proofs');
    }

    public function down(): void
    {
        Rls::disable('stipend_proofs');
        Schema::dropIfExists('stipend_proofs');
    }
};
