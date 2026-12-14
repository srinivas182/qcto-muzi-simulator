<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * P5-1 (15 Dec 2026): a mastery quiz is kept like a practice test, with the outcome it proves (kind "mastery").
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('practice_runs', function (Blueprint $table) {
            $table->string('outcome', 20)->nullable();
            $table->index(['enrolment_id', 'kind', 'outcome']);
        });
    }

    public function down(): void
    {
        Schema::table('practice_runs', function (Blueprint $table) {
            $table->dropIndex(['enrolment_id', 'kind', 'outcome']);
            $table->dropColumn('outcome');
        });
    }
};
