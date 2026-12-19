<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CP-5: free trial (30 days, the centre plan and up to 2 programmes by default), public sign-up without HQ approval
 * unless HQ asks for it, and renewal from the academy's Plan & seats.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('billing_settings', function (Blueprint $t): void {
            $t->unsignedSmallInteger('trial_days')->default(30); // 0 = no free trial
            $t->unsignedSmallInteger('trial_programmes')->default(2);
            $t->boolean('signup_approval')->default(false); // public sign-ups wait for HQ only when on
        });
        Schema::table('plan_orders', function (Blueprint $t): void {
            $t->string('kind', 10)->default('purchase'); // purchase · trial · renewal
            $t->date('starts_on')->nullable(); // renewal: the new period starts here
        });
        Schema::table('signups', function (Blueprint $t): void {
            $t->boolean('trial')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('signups', fn (Blueprint $t) => $t->dropColumn('trial'));
        Schema::table('plan_orders', fn (Blueprint $t) => $t->dropColumn(['kind', 'starts_on']));
        Schema::table('billing_settings', fn (Blueprint $t) => $t->dropColumn(['trial_days', 'trial_programmes', 'signup_approval']));
    }
};
