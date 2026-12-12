<?php

declare(strict_types=1);

use App\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint J2: a badge for each unit a learner completes on the learning path. A badge is a practice milestone, not
 * a QCTO result; its link shows it is genuine, and the learner can stop sharing it at any time.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('unit_badges', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('enrolment_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('unit');
            $table->string('title', 200);
            $table->unsignedSmallInteger('credits')->nullable();
            $table->string('token', 32)->unique();           // the public link; unguessable
            $table->timestampTz('issued_at');
            $table->timestampTz('hidden_at')->nullable();    // the learner stopped sharing it
            $table->unique(['enrolment_id', 'unit']);
        });
        Rls::enable('unit_badges');
    }

    public function down(): void
    {
        Rls::disable('unit_badges');
        Schema::dropIfExists('unit_badges');
    }
};
