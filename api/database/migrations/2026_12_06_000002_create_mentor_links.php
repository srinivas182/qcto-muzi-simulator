<?php

declare(strict_types=1);

use App\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 5.3b: a workplace mentor's link (sent by WhatsApp or SMS). Opening it needs a one-time code sent to the
 * mentor's phone, so a forwarded link is useless. Only a hash of the link is kept.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mentor_links', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('workplace_id')->constrained()->cascadeOnDelete();
            $table->string('token_hash', 64)->unique();
            $table->timestampTz('expires_at');
            $table->timestampTz('revoked_at')->nullable();
            $table->timestampTz('last_used_at')->nullable();
            $table->string('channel', 10)->nullable();   // whatsapp · sms · log
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
        });
        Rls::enable('mentor_links');
    }

    public function down(): void
    {
        Rls::disable('mentor_links');
        Schema::dropIfExists('mentor_links');
    }
};
