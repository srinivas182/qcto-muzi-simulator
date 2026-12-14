<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * P1b (14 Dec 2026): the documents of a programme's module pack (learner guides, workbooks, facilitator guides,
 * assessments, memos, practicals), kept as source material for lessons, videos, questions and simulators.
 * HQ only: academies never receive these files.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('programme_sources', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('programme_id')->constrained()->cascadeOnDelete();
            $table->string('module', 10)->nullable(); // KM-03, PM-02; null for programme-wide documents
            $table->string('kind', 30); // curriculum · programme_document · learner_guide · workbook · facilitator_guide · assessment · memo · practical · practical_assessment · other
            $table->string('filename', 255);
            $table->string('path', 255)->nullable(); // the original file on the private disk
            $table->char('sha256', 64);
            $table->unsignedInteger('words')->default(0);
            $table->longText('text');
            $table->timestamps();
            $table->unique(['programme_id', 'sha256']);
            $table->index(['programme_id', 'module']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('programme_sources');
    }
};
