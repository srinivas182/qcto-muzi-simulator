<?php

declare(strict_types=1);

use App\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * U7-6: apply-to-exit prices (set by HQ; null = not charged) and the usage meter for paid add-ons
 * (Home Affairs checks, SMS and WhatsApp messages), counted per provider per day.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('billing_settings', function (Blueprint $t): void {
            $t->unsignedInteger('a2e_centre_cents')->nullable(); // per training centre per month
            $t->unsignedInteger('a2e_learner_cents')->nullable(); // per active learner per month
            $t->unsignedInteger('addon_home_affairs_cents')->nullable(); // per check
            $t->unsignedInteger('addon_sms_cents')->nullable(); // per message
            $t->unsignedInteger('addon_whatsapp_cents')->nullable(); // per message
        });
        Schema::create('usage_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20); // home_affairs · sms · whatsapp
            $table->string('purpose', 30)->nullable(); // code · reminder · check
            $table->date('occurred_on');
            $table->timestamp('created_at')->useCurrent();
            $table->index(['tenant_id', 'kind', 'occurred_on']);
        });
        Rls::enable('usage_events');
    }

    public function down(): void
    {
        Rls::disable('usage_events');
        Schema::dropIfExists('usage_events');
        Schema::table('billing_settings', fn (Blueprint $t) => $t->dropColumn(['a2e_centre_cents', 'a2e_learner_cents', 'addon_home_affairs_cents', 'addon_sms_cents', 'addon_whatsapp_cents']));
    }
};
