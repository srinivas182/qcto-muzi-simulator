<?php

declare(strict_types=1);

use App\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PUSH-1: browsers that agreed to receive "Are you still here?" notifications (web push, no app). Only the browser's
 * push address and its keys are kept, tied to the learner; deleted when turned off or when the browser says it ended.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('push_subscriptions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->index();
            $table->uuid('learner_id')->index();
            $table->uuid('user_id')->nullable();
            $table->uuid('device_id')->nullable(); // the registered attendance phone, when it came from the check-in page
            $table->text('endpoint');
            $table->string('endpoint_hash', 64);
            $table->string('p256dh', 200);
            $table->string('auth', 60);
            $table->timestampTz('last_sent_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'endpoint_hash']);
        });
        Rls::enable('push_subscriptions');

        // How each learner was reached for each check: {"<ping id>": ["push", "whatsapp" | "sms"]}.
        Schema::table('attendance_marks', function (Blueprint $table) {
            $table->jsonb('reach')->default('{}');
        });
    }

    public function down(): void
    {
        Schema::table('attendance_marks', fn (Blueprint $table) => $table->dropColumn('reach'));
        Rls::disable('push_subscriptions');
        Schema::dropIfExists('push_subscriptions');
    }
};
