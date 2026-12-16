<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * U4-1 (Srini, 15 Dec 2026): what the AI has cost this month, so "Generate missing" can show the cost and check the
 * budget first. Platform-wide (HQ's own key), tokens per month and model only: no content, no learner data.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_usage', function (Blueprint $table) {
            $table->id();
            $table->char('month', 7);
            $table->string('model', 80);
            $table->unsignedBigInteger('input_tokens')->default(0);
            $table->unsignedBigInteger('output_tokens')->default(0);
            $table->unsignedInteger('calls')->default(0);
            $table->timestampsTz();
            $table->unique(['month', 'model']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_usage');
    }
};
