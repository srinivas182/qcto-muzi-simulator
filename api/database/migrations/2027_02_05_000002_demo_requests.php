<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** OB-1: "Book a demo" on the platform's landing page is a form (Cloudflare broke the email link); HQ gets each request. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('demo_requests', function (Blueprint $t) {
            $t->uuid('id')->primary(); // platform-level (no academy yet), like sign-ups
            $t->string('name', 120);
            $t->string('email', 190);
            $t->string('phone', 30)->nullable();
            $t->string('academy', 160);
            $t->unsignedInteger('learners')->nullable();
            $t->text('message')->nullable();
            $t->string('status', 12)->default('new'); // new | contacted | closed
            $t->timestamps();
            $t->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('demo_requests');
    }
};
