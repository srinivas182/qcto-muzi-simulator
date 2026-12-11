<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint A3: the presenter trial. HQ makes the same short lesson intro at HeyGen and at Synthesia, and the prospect
 * picks the better one blind ("A" or "B"). HQ content, so no tenant and no row-level security (like platform_settings).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('presenter_trials', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('title', 160);
            $table->text('script');
            $table->string('presenter', 20);
            $table->jsonb('sides');                       // per service: status, reference, asset id
            $table->string('a_is', 12);                   // which service is shown as "A" (random, so the choice is blind)
            $table->string('choice', 12)->nullable();     // the service the reviewer picked
            $table->text('comment')->nullable();
            $table->timestampTz('chosen_at')->nullable();
            $table->uuid('created_by')->nullable();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('presenter_trials');
    }
};
