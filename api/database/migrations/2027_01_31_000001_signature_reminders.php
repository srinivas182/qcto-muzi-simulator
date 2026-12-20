<?php

declare(strict_types=1);

use App\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** SF-4e-1: reminders sent to people who still owe a signature (by staff or automatically). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('signature_reminders', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $t->foreignUuid('enrolment_id')->constrained()->cascadeOnDelete();
            $t->string('item', 40);
            $t->string('channel', 20);
            $t->boolean('automatic')->default(false);
            $t->foreignUuid('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestampTz('sent_at');
            $t->index(['enrolment_id', 'item']);
        });
        Rls::enable('signature_reminders');
    }

    public function down(): void
    {
        Rls::disable('signature_reminders');
        Schema::dropIfExists('signature_reminders');
    }
};
