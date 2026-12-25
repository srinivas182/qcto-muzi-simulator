<?php

declare(strict_types=1);

use App\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PE-2b (Srini, 25 Dec 2026): an academy adds its own items to a practical checklist, on top of the curriculum's. They
 * belong to that academy only; removed items are kept (records ticked against them keep them).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('practical_checklist_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('assessment_task_id')->constrained('assessment_tasks')->cascadeOnDelete();
            $table->string('item', 200);
            $table->foreignUuid('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('removed_at')->nullable();
            $table->foreignUuid('removed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->index(['tenant_id', 'assessment_task_id']);
        });
        Rls::enable('practical_checklist_items');
    }

    public function down(): void
    {
        Rls::disable('practical_checklist_items');
        Schema::dropIfExists('practical_checklist_items');
    }
};
