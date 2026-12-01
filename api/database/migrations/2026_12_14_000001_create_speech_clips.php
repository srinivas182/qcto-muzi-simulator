<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint W2.2: every voice clip made, once per sentence and voice. Platform content (lessons, scenarios), not
 * learner data, so no tenant: one clip serves every provider. `chars` adds up the month's usage for HQ.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('speech_clips', function (Blueprint $table): void {
            $table->string('hash', 64)->primary();
            $table->string('lang', 5);
            $table->string('provider', 16);
            $table->string('voice', 40);
            $table->unsignedInteger('chars');
            $table->unsignedInteger('bytes');
            $table->string('path');
            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('speech_clips');
    }
};
