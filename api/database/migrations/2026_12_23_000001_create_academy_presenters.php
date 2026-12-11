<?php

declare(strict_types=1);

use App\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint A4: an academy's own trainers as lesson presenters. A trainer's video copy (a "digital twin") is biometric
 * personal information under POPIA, so each presenter carries the trainer's signed consent (kept privately), can be
 * withdrawn at any time, and expires with the consent. All three tables are per academy, with row-level security.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('academy_presenters', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('role_title', 120)->nullable();
            $table->string('status', 12)->default('pending'); // pending (HQ makes the copy) · active · withdrawn · expired
            $table->string('service', 12)->nullable();        // heygen · synthesia, set by HQ
            $table->string('look', 200)->nullable();          // the copy's ids at that service, set by HQ
            $table->string('consent_path');                   // the signed consent, on the private disk
            $table->string('consent_name', 200);
            $table->date('consent_signed_on');
            $table->date('consent_expires_on')->nullable();
            $table->uuid('created_by')->nullable();
            $table->timestampTz('activated_at')->nullable();
            $table->timestampTz('withdrawn_at')->nullable();
            $table->string('withdrawn_reason', 200)->nullable();
            $table->timestampTz('copy_deleted_at')->nullable(); // HQ confirms the copy is deleted at the service
            $table->timestampsTz();
            $table->index(['tenant_id', 'status']);
        });
        Rls::enable('academy_presenters');

        // Which trainer presents which programme in this academy (one per programme).
        Schema::create('presenter_programmes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('programme_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('presenter_id')->constrained('academy_presenters')->cascadeOnDelete();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'programme_id']);
        });
        Rls::enable('presenter_programmes');

        // The trainer's version of each lesson intro. The script's hash keeps an edited script from showing an old video.
        Schema::create('presenter_videos', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('presenter_id')->constrained('academy_presenters')->cascadeOnDelete();
            $table->foreignUuid('activity_id')->constrained()->cascadeOnDelete();
            $table->string('block_id', 40);
            $table->char('script_hash', 40);
            $table->string('status', 12)->default('making'); // making · ready · failed
            $table->string('ref', 120)->nullable();
            $table->uuid('asset_id')->nullable();
            $table->timestampsTz();
            $table->unique(['presenter_id', 'activity_id', 'block_id', 'script_hash']);
            $table->index(['tenant_id', 'activity_id']);
        });
        Rls::enable('presenter_videos');
    }

    public function down(): void
    {
        foreach (['presenter_videos', 'presenter_programmes', 'academy_presenters'] as $t) {
            Rls::disable($t);
            Schema::dropIfExists($t);
        }
    }
};
