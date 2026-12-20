<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SF-4a-2: the unit standards of a legacy programme (SAQA ID, title, NQF level, credits), kept by HQ. Platform-owned
 * like the rest of the catalogue (no tenant_id); used for the SETA's Statement of Results and transcript sheets.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('unit_standards', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('programme_id')->constrained()->cascadeOnDelete();
            $t->unsignedSmallInteger('position');
            $t->string('saqa_id', 10);
            $t->string('title', 255);
            $t->unsignedSmallInteger('nqf_level');
            $t->unsignedSmallInteger('credits');
            $t->string('kind', 20)->default('core'); // fundamental · core · elective
            $t->timestamps();
            $t->unique(['programme_id', 'saqa_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('unit_standards');
    }
};
