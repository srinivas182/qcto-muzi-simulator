<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 20 Dec 2026 (Srini: "invite email to staff didn't go"): whether each invitation email was handed to the email
 * service, the service's message id (to look it up in Brevo's logs), or why it could not be sent.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invitations', function (Blueprint $t): void {
            $t->timestamp('email_sent_at')->nullable();
            $t->timestamp('email_failed_at')->nullable();
            $t->string('email_error', 300)->nullable();
            $t->string('email_message_id', 200)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('invitations', function (Blueprint $t): void {
            $t->dropColumn(['email_sent_at', 'email_failed_at', 'email_error', 'email_message_id']);
        });
    }
};
