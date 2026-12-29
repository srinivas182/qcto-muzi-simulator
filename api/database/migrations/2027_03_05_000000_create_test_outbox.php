<?php

declare(strict_types=1);

use App\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Test outbox (Srini, 29 Dec 2026): on a TEST server only (one-time codes in test mode, or TEST_OUTBOX=true), every
 * SMS, WhatsApp and email the platform would send is kept here so testers can follow links (a mentor's link) without
 * real SMS or email. Never written on a live server. Kept 7 days.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('test_outbox', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->index();
            $table->string('channel', 16); // sms · email
            $table->string('recipient', 190);
            $table->string('subject', 255)->nullable();
            $table->text('body');
            $table->timestampsTz();
        });
        Rls::enable('test_outbox');
    }

    public function down(): void
    {
        Schema::dropIfExists('test_outbox');
    }
};
