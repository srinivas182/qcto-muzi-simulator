<?php

declare(strict_types=1);

use App\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SEC-1c (approved by Srini, 25 Dec 2026): passkeys (Face ID, fingerprint, Windows Hello, the phone's screen lock)
 * with the WebAuthn standard. Only the public key is stored; the private key never leaves the person's device.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('passkeys', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->nullable()->constrained()->cascadeOnDelete(); // null = HQ staff
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->string('credential_id', 512)->unique(); // base64url
            $table->text('public_key'); // PEM
            $table->unsignedBigInteger('sign_count')->default(0);
            $table->string('rp_id', 255); // the address it was made for (academy subdomain, own domain or HQ)
            $table->string('name', 100);
            $table->timestampTz('last_used_at')->nullable();
            $table->timestampsTz();
            $table->index(['user_id']);
        });
        Rls::enable('passkeys');
    }

    public function down(): void
    {
        Rls::disable('passkeys');
        Schema::dropIfExists('passkeys');
    }
};
