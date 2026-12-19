<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CP-2: HQ's price list for centre plans (yearly, with an optional monthly price), bundles and public sign-up; each
 * provider's one renewal date; each centre's plan end date (its apply-to-exit workflow is paid up to then).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('billing_settings', function (Blueprint $t): void {
            $t->unsignedInteger('centre_year_cents')->nullable(); // centre plan, per centre per year
            $t->unsignedInteger('centre_month_cents')->nullable(); // optional monthly plan, per centre per month
            $t->jsonb('bundle_prices')->default('{}'); // {"sms": {"size": 1000, "cents": 35000}, ...}
            $t->boolean('public_signup')->default(false);
        });
        Schema::table('tenants', function (Blueprint $t): void {
            $t->date('renews_on')->nullable(); // CP-2: one renewal date for everything the provider buys
            $t->string('plan_billing', 8)->default('yearly'); // yearly · monthly (the centre fee)
        });
        Schema::table('centres', function (Blueprint $t): void {
            $t->date('plan_until')->nullable(); // CP-2: the centre plan is paid up to this date
        });
    }

    public function down(): void
    {
        Schema::table('centres', fn (Blueprint $t) => $t->dropColumn('plan_until'));
        Schema::table('tenants', fn (Blueprint $t) => $t->dropColumn(['renews_on', 'plan_billing']));
        Schema::table('billing_settings', fn (Blueprint $t) => $t->dropColumn(['centre_year_cents', 'centre_month_cents', 'bundle_prices', 'public_signup']));
    }
};
