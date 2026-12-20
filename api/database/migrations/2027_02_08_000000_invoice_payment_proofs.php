<?php

declare(strict_types=1);

use App\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * OB-4 (Srini, 20 Dec 2026): an academy that pays by EFT uploads its proof of payment; the seats start at once and HQ
 * confirms it (records the payment) or rejects it with a reason. Kept apart from the invoice, which is a legal document
 * that never changes; every upload is kept (a rejected proof, then the right one).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_proofs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('invoice_id')->constrained()->cascadeOnDelete();
            $table->string('path', 200);                       // encrypted file
            $table->string('status', 10)->default('pending');  // pending | confirmed | rejected
            $table->date('paid_on');
            $table->string('reference', 120)->nullable();
            $table->string('note', 300)->nullable();           // HQ's reason when rejected
            $table->foreignUuid('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('checked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('checked_at')->nullable();
            $table->timestamps();
            $table->index(['invoice_id', 'created_at']);
            $table->index(['status']);
        });
        Rls::enable('payment_proofs');
    }

    public function down(): void
    {
        Rls::disable('payment_proofs');
        Schema::dropIfExists('payment_proofs');
    }
};
