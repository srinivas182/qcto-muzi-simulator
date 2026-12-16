<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** U5-4a (preview T3): each Part A answer is kept, so the provider sees every question, the answer and whether it was right. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('course_assessments', function (Blueprint $table) {
            $table->jsonb('answers')->nullable()->after('part_a');
        });
    }

    public function down(): void
    {
        Schema::table('course_assessments', fn (Blueprint $table) => $table->dropColumn('answers'));
    }
};
