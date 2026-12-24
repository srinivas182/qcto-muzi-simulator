<?php

declare(strict_types=1);

use App\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SEC-1a (approved by Srini, 25 Dec 2026): the devices each person has signed in on, so a sign-in on a new device
 * sends an alert with a "This wasn't me, secure my account" link. Only a hash of the device id is kept, plus the
 * device's name and last IP address (POPIA: no location history). A password locked by "This wasn't me" stays
 * locked until a new password is set.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_devices', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->nullable()->constrained()->cascadeOnDelete(); // null = HQ staff
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->char('device_key', 64); // sha256 of the device's own id (or of its normalised name)
            $table->string('name', 100);
            $table->string('client', 10); // web · mobile
            $table->string('last_ip', 45)->nullable();
            $table->timestampTz('first_seen_at');
            $table->timestampTz('last_seen_at');
            $table->char('secure_token_hash', 64)->nullable(); // the "This wasn't me" link, sha256
            $table->timestampTz('secure_expires_at')->nullable();
            $table->timestampsTz();
            $table->unique(['user_id', 'device_key']);
            $table->index('secure_token_hash');
        });
        Rls::enable('user_devices');

        Schema::table('users', function (Blueprint $table) {
            $table->timestampTz('password_locked_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('password_locked_at'));
        Rls::disable('user_devices');
        Schema::dropIfExists('user_devices');
    }
};
