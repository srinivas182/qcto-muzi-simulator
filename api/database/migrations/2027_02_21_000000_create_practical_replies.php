<?php

declare(strict_types=1);

use App\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PE-1b (approved by Srini, 25 Dec 2026): the learner sees each practical record from class and can answer it, with a
 * photo, or say "That's not right"; staff answer in the same thread. Every reply keeps where, when, IP and device.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('practical_replies', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('practical_record_id')->constrained('practical_records')->cascadeOnDelete();
            $table->foreignUuid('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('author', 10); // learner · staff
            $table->string('body', 1000);
            $table->boolean('not_right')->default(false); // the learner says the record is wrong
            $table->string('photo_path', 300)->nullable();
            $table->char('photo_sha256', 64)->nullable();
            $table->jsonb('capture');
            $table->uuid('client_id')->nullable()->unique();
            $table->timestampsTz();
            $table->index(['practical_record_id', 'created_at']);
        });
        Rls::enable('practical_replies');
    }

    public function down(): void
    {
        Rls::disable('practical_replies');
        Schema::dropIfExists('practical_replies');
    }
};
