<?php

declare(strict_types=1);

use App\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * W6.3: each learner's best rush-hour score (for the class league), and a selfie switch per register.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rush_scores', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('enrolment_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedInteger('best');
            $table->unsignedInteger('plays')->default(1);
            $table->timestampsTz();
        });
        Rls::enable('rush_scores');
        Schema::table('attendance_sessions', fn (Blueprint $table) => $table->boolean('selfie')->nullable()); // null = the provider's setting
    }

    public function down(): void
    {
        Schema::table('attendance_sessions', fn (Blueprint $table) => $table->dropColumn('selfie'));
        Rls::disable('rush_scores');
        Schema::dropIfExists('rush_scores');
    }
};
