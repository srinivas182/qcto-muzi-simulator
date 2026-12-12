<?php

declare(strict_types=1);

use App\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint J1, the learning path: credits per module (unit) for the path map, and the learner's practice tests and
 * recap checkpoints. Practice never counts towards competence; it is per academy with row-level security.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('duty_areas', function (Blueprint $table) {
            $table->unsignedSmallInteger('credits')->nullable();
        });

        Schema::create('practice_runs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('enrolment_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 10);                      // practice · recap
            $table->unsignedSmallInteger('unit');             // the unit number (practice) or checkpoint number (recap)
            $table->unsignedSmallInteger('score');            // percent
            $table->unsignedSmallInteger('questions');
            $table->jsonb('wrong')->default('[]');            // question keys answered wrongly, asked again first in recaps
            $table->timestampTz('created_at');
            $table->index(['enrolment_id', 'kind', 'unit']);
        });
        Rls::enable('practice_runs');
    }

    public function down(): void
    {
        Rls::disable('practice_runs');
        Schema::dropIfExists('practice_runs');
        Schema::table('duty_areas', fn (Blueprint $table) => $table->dropColumn('credits'));
    }
};
