<?php

declare(strict_types=1);

use App\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CP-3: onboarding and one checkout.
 *  - signups: a new academy's details, centres and cart, from an HQ link or a public sign-up (HQ approves);
 *  - plan_orders: one cart bought by an academy (centres, seats per centre, bundles) behind one invoice;
 *  - invoices.plan_order_id: paying that invoice opens everything in the cart;
 *  - tenants.bundle_credits: messages and ID checks bought (used from CP-5).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('signups', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->string('source', 10); // hq_link · public
            $t->string('token_hash', 64)->nullable()->unique(); // HQ link (the token itself is only in the email)
            $t->string('status', 16)->default('invited'); // invited · pending · approved · rejected
            $t->string('email');
            $t->string('name')->nullable(); // the admin's name
            $t->jsonb('academy')->default('{}'); // name, slug, registration_number, accreditation_number, phone
            $t->jsonb('centres')->default('[]'); // [{ref, name, town}]
            $t->jsonb('cart')->default('[]');
            $t->jsonb('quote')->nullable();
            $t->boolean('on_account')->default(false);
            $t->string('reason')->nullable(); // why HQ rejected it
            $t->foreignUuid('created_tenant_id')->nullable()->constrained('tenants')->nullOnDelete(); // the academy it created (not tenant_id: signups are platform-level)
            $t->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignUuid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('submitted_at')->nullable();
            $t->timestamp('decided_at')->nullable();
            $t->timestamp('expires_at')->nullable();
            $t->timestamps();
            $t->index(['status', 'created_at']);
        });

        Schema::create('plan_orders', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $t->jsonb('cart');
            $t->jsonb('lines');
            $t->date('renews_on');
            $t->string('status', 12)->default('pending'); // pending · paid · cancelled
            $t->jsonb('opened')->nullable(); // what payment created: centre and pool ids
            $t->foreignUuid('ordered_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['tenant_id', 'status']);
        });
        Rls::enable('plan_orders');

        Schema::table('invoices', function (Blueprint $t): void {
            $t->foreignUuid('plan_order_id')->nullable()->constrained('plan_orders'); // no ON DELETE action: invoices never change
        });
        Schema::table('tenants', function (Blueprint $t): void {
            $t->jsonb('bundle_credits')->default('{}'); // {"sms": 1000, ...}
        });
    }

    public function down(): void
    {
        Schema::table('tenants', fn (Blueprint $t) => $t->dropColumn('bundle_credits'));
        Schema::table('invoices', fn (Blueprint $t) => $t->dropConstrainedForeignId('plan_order_id'));
        Rls::disable('plan_orders');
        Schema::dropIfExists('plan_orders');
        Schema::dropIfExists('signups');
    }
};
