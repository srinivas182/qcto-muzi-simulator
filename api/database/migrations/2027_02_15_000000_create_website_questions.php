<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * LP-2: questions visitors ask "Ask Julo" on the platform website, and the answers they got. Platform-level (no
 * academy), and nothing about the visitor: no IP address, no name. Questions with personal details are never stored.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('website_questions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('question', 300);
            $table->text('answer')->nullable();
            $table->boolean('answered')->default(false);
            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('website_questions');
    }
};
