<?php

declare(strict_types=1);

use App\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint C6b: a visitor signs up free on an academy's Try page to play more jobs and keep their progress. Minimal
 * data (a first name, an email, the consent version); the browser's key is kept only as a hash. Each sign-up is a
 * lead for the academy and is deleted 12 months after the last visit (POPIA).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('preview_signups', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('programme_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('email', 190);
            $table->string('locale', 5)->default('en');
            $table->string('consent_version', 20);
            $table->string('key_hash', 64)->unique();          // sha256 of the visitor's key; the key itself is never stored
            $table->timestampTz('confirmed_at')->nullable();   // the visitor opened the emailed link
            $table->timestampTz('last_seen_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'programme_id', 'email']);
            $table->index(['tenant_id', 'last_seen_at']);
        });
        Rls::enable('preview_signups');
        Schema::create('preview_runs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('signup_id')->constrained('preview_signups')->cascadeOnDelete();
            $table->string('activity_code', 40);
            $table->unsignedTinyInteger('best_score');
            $table->unsignedTinyInteger('stars');
            $table->unsignedSmallInteger('plays')->default(1);
            $table->timestampsTz();
            $table->unique(['signup_id', 'activity_code']);
        });
        Rls::enable('preview_runs');
    }

    public function down(): void
    {
        Rls::disable('preview_runs');
        Schema::dropIfExists('preview_runs');
        Rls::disable('preview_signups');
        Schema::dropIfExists('preview_signups');
    }
};
