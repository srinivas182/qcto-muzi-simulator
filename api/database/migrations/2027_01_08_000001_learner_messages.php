<?php

declare(strict_types=1);

use App\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * U5-1b (preview L1, 16 Dec 2026): short messages from the facilitator to one learner, shown under the bell and in
 * Coming up. Kept per academy (RLS); only what the facilitator wrote, never sent to AI.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('learner_messages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('enrolment_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('from_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('body', 500);
            $table->timestampTz('read_at')->nullable();
            $table->timestampsTz();
            $table->index(['enrolment_id', 'created_at']);
        });
        Rls::enable('learner_messages');
    }

    public function down(): void
    {
        Schema::dropIfExists('learner_messages');
    }
};
