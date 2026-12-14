<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * P2d (14 Dec 2026): coding practice jobs made by AI from a published job, each proven by the code runner before a
 * learner sees it. Programme content only: no learner or provider data is kept here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('practice_jobs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('activity_id')->constrained()->cascadeOnDelete(); // the published job it was made from
            $table->string('language', 12);
            $table->jsonb('targets'); // the mistake types it practises
            $table->jsonb('content'); // a cleaned scenario, with the solution (never sent to learners)
            $table->unsignedInteger('content_version'); // the source job's version it was made from
            $table->unsignedInteger('served')->default(0);
            $table->timestamp('retired_at')->nullable();
            $table->timestamps();
            $table->index(['activity_id', 'retired_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('practice_jobs');
    }
};
