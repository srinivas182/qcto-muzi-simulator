<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 6.4c: SME review comments on HQ content (lessons, scenarios, assessment tasks). HQ content belongs to no
 * provider, so this table has no tenant; only HQ content staff can reach it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_comments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('subject_type', 10);          // activity · task
            $table->uuid('subject_id');
            $table->string('ref', 40)->nullable();        // a step, block or question id, or null for the whole item
            $table->text('body');
            $table->foreignUuid('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('author_name', 120);
            $table->timestampTz('resolved_at')->nullable();
            $table->string('resolved_by', 120)->nullable();
            $table->timestampsTz();
            $table->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('content_comments');
    }
};
