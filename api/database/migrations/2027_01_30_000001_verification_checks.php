<?php

declare(strict_types=1);

use App\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** SF-4d: the checks of a class's moderation and verification readiness that staff tick themselves. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('verification_checks', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $t->foreignUuid('cohort_id')->constrained()->cascadeOnDelete();
            $t->string('key', 40);
            $t->boolean('done')->default(false);
            $t->string('note', 500)->nullable();
            $t->foreignUuid('by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestampsTz();
            $t->unique(['cohort_id', 'key']);
        });
        Rls::enable('verification_checks');
    }

    public function down(): void
    {
        Rls::disable('verification_checks');
        Schema::dropIfExists('verification_checks');
    }
};
