<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * OB-1 (Srini's onboarding test, 20 Dec 2026): the academy admin chooses a password at sign-up (kept hashed until the
 * academy exists), and HQ can switch on format checks for the company registration and accreditation numbers.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('signups', function (Blueprint $table) {
            $table->string('admin_password')->nullable(); // bcrypt hash, cleared once the admin account exists
        });
        Schema::table('billing_settings', function (Blueprint $table) {
            $table->boolean('signup_validate_numbers')->default(true); // on by default (Srini, 20 Dec 2026)
        });
    }

    public function down(): void
    {
        Schema::table('billing_settings', fn (Blueprint $table) => $table->dropColumn('signup_validate_numbers'));
        Schema::table('signups', fn (Blueprint $table) => $table->dropColumn('admin_password'));
    }
};
