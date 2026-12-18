<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * U6-1 (Srini, 18 Dec 2026): what learners actually do in class for each outcome, read from the programme's own
 * practicals, workbooks and guides. Simulators, workbench tasks and quizzes are built from these tasks, and each
 * names the page it came from. HQ content only: no learner data.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('class_tasks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('programme_id')->constrained()->cascadeOnDelete();
            $table->string('outcome_code', 40);
            $table->jsonb('tasks'); // [{title, what, steps[], source{file, where}, kind, tough}]
            $table->jsonb('sources'); // the documents the tasks were read from
            $table->string('reason', 300)->nullable(); // why there are none (no matching material)
            $table->timestamps();
            $table->unique(['programme_id', 'outcome_code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('class_tasks');
    }
};
