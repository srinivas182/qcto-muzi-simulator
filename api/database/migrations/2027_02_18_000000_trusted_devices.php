<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SEC-1b (approved by Srini, 25 Dec 2026): "Trust this device for 30 days" after two-step sign-in, so the second step
 * is asked once a month per device (7 days for HQ staff). Only a hash of the trust value is kept.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_devices', function (Blueprint $table) {
            $table->char('trust_hash', 64)->nullable();
            $table->timestampTz('trusted_until')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('user_devices', fn (Blueprint $table) => $table->dropColumn(['trust_hash', 'trusted_until']));
    }
};
