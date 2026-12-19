<?php

declare(strict_types=1);

namespace Tests\Feature\Billing;

use App\Billing\PlanPricing;
use App\Models\BillingSetting;
use App\Models\Centre;
use App\Models\LicencePool;
use App\Models\Package;
use App\Programmes\GuideImporter;
use App\Tenancy\TenantContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Access\AccessTestCase;

/** CP-2: HQ's one-page price list and the price of a provider's cart (centres, seats across centres, bundles). */
final class PriceListTest extends AccessTestCase
{
    private string $super;

    private string $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2027-01-15 09:00:00');
        app(GuideImporter::class)->import(publish: true);
        app(TenantContext::class)->clear();
        [, $this->super] = $this->person(null, 'super_admin', ['email' => 'srini@hq.test']);
        [, $this->admin] = $this->person($this->ubuntu, 'tp_admin');
        BillingSetting::current()->update(['vat_rate' => 15]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function setPrices(): void
    {
        $this->fresh()->putJson($this->url('/platform/price-list', self::HQ), [
            'centre_year_cents' => 1200000, 'centre_month_cents' => 110000, 'public_signup' => true,
            'bundles' => [['kind' => 'sms', 'size' => 1000, 'cents' => 35000], ['kind' => 'whatsapp', 'size' => 0, 'cents' => 0]],
        ], $this->bearer($this->super))->assertOk()->assertJsonPath('data.centre_year_cents', 1200000)->assertJsonPath('data.public_signup', true)
            ->assertJsonPath('data.bundles.0.cents', 35000)->assertJsonPath('data.bundles.1.cents', 0);
        $this->fresh()->putJson($this->url('/platform/price-list/programmes/technical-support', self::HQ), [
            'min_seats' => 10, 'prices' => [['from_seats' => 10, 'unit_price_cents' => 250000], ['from_seats' => 50, 'unit_price_cents' => 210000]],
        ], $this->bearer($this->super))->assertOk();
    }

    public function test_hq_sets_the_price_list_and_a_new_seat_price_retires_the_old_package(): void
    {
        $this->setPrices();
        $this->fresh()->putJson($this->url('/platform/price-list/programmes/technical-support', self::HQ), [
            'min_seats' => 5, 'prices' => [['from_seats' => 5, 'unit_price_cents' => 260000]],
        ], $this->bearer($this->super))->assertOk();
        $programme = DB::table('programmes')->where('code', 'technical-support')->value('id');
        $this->assertSame(1, Package::query()->where('programme_id', $programme)->where('status', Package::PUBLISHED)->count());
        $this->assertSame(1, Package::query()->where('programme_id', $programme)->where('status', Package::RETIRED)->count());
        $row = collect($this->fresh()->getJson($this->url('/platform/price-list', self::HQ), $this->bearer($this->super))->assertOk()->json('data.programmes'))->firstWhere('code', 'technical-support');
        $this->assertSame(5, $row['min_seats']);
        $this->assertSame([['from_seats' => 5, 'unit_price_cents' => 260000]], $row['prices']);

        $this->fresh()->putJson($this->url('/platform/price-list/programmes/technical-support', self::HQ), [
            'min_seats' => 10, 'prices' => [['from_seats' => 20, 'unit_price_cents' => 1]],
        ], $this->bearer($this->super))->assertUnprocessable();
        $this->assertContains($this->fresh()->getJson($this->url('/platform/price-list', self::HQ), $this->bearer($this->admin))->status(), [401, 403]);
    }

    public function test_a_first_purchase_costs_a_full_year_with_one_renewal_date(): void
    {
        $this->setPrices();
        $quote = $this->fresh()->postJson($this->url('/plan/quote'), ['cart' => [
            ['type' => 'centre', 'ref' => 'new-1', 'name' => 'Soweto'],
            ['type' => 'centre', 'ref' => 'new-2', 'name' => 'Durban'],
            ['type' => 'seats', 'centre' => 'new-1', 'programme' => 'technical-support', 'seats' => 30],
            ['type' => 'seats', 'centre' => 'new-2', 'programme' => 'technical-support', 'seats' => 25],
            ['type' => 'bundle', 'kind' => 'sms'],
        ]], $this->bearer($this->admin))->assertOk()->json('data');

        $this->assertSame(12, $quote['months']);
        $this->assertSame('2028-01-15', $quote['renews_on']);
        // 55 seats across the two centres reach the 50+ band for both.
        $this->assertSame([1200000, 1200000, 210000 * 30, 210000 * 25, 35000], array_column($quote['lines'], 'amount_cents'));
        $this->assertSame(2400000 + 210000 * 55 + 35000, $quote['subtotal_cents']);
        $this->assertSame((int) round($quote['subtotal_cents'] * 0.15), $quote['vat_cents']);
        $this->assertStringContainsString('Technical Support', $quote['lines'][2]['description']);
        $this->assertStringContainsString('Soweto', $quote['lines'][2]['description']);
        $this->assertNotEmpty($quote['includes']);
    }

    public function test_adding_a_centre_mid_year_pays_only_the_months_to_the_renewal_date(): void
    {
        $this->setPrices();
        $this->ubuntu->forceFill(['renews_on' => '2027-07-01'])->save();
        $durban = app(TenantContext::class)->runAs($this->ubuntu, fn () => Centre::query()->create(['name' => 'Durban'])->id);
        app(TenantContext::class)->runAs($this->ubuntu, fn () => LicencePool::query()->create([
            'programme_id' => DB::table('programmes')->where('code', 'technical-support')->value('id'), 'package_id' => Package::query()->where('status', 'published')->value('id'),
            'seats' => 45, 'status' => LicencePool::ACTIVE, 'billing' => 'term', 'unit_price_cents' => 250000, 'starts_on' => '2026-07-01', 'ends_on' => '2027-07-01', 'centre_id' => $durban,
        ]));

        $quote = $this->fresh()->postJson($this->url('/plan/quote'), ['cart' => [
            ['type' => 'centre', 'ref' => 'new-1', 'name' => 'Polokwane'],
            ['type' => 'seats', 'centre' => 'new-1', 'programme' => 'technical-support', 'seats' => 10],
        ]], $this->bearer($this->admin))->assertOk()->json('data');

        $this->assertSame(6, $quote['months']); // 15 Jan to 1 Jul: five and a half months, charged as six
        $this->assertSame('2027-07-01', $quote['renews_on']);
        $this->assertSame(600000, $quote['lines'][0]['amount_cents']);
        // 45 held + 10 new = 55: the 50+ band, half a year.
        $this->assertSame(105000 * 10, $quote['lines'][1]['amount_cents']);
    }

    public function test_a_cart_is_checked_before_it_is_priced(): void
    {
        $this->fresh()->postJson($this->url('/plan/quote'), ['cart' => [['type' => 'centre', 'ref' => 'new-1', 'name' => 'Soweto']]], $this->bearer($this->admin))
            ->assertUnprocessable()->assertJsonPath('errors.cart.0', 'HQ has not set the centre plan price yet.');
        $this->setPrices();
        $this->fresh()->postJson($this->url('/plan/quote'), ['cart' => [['type' => 'seats', 'centre' => 'new-9', 'programme' => 'technical-support', 'seats' => 20]]], $this->bearer($this->admin))
            ->assertUnprocessable()->assertJsonPath('errors.cart.0', 'Each programme must be for one of your training centres.');
        $this->fresh()->postJson($this->url('/plan/quote'), ['cart' => [
            ['type' => 'centre', 'ref' => 'new-1', 'name' => 'Soweto'], ['type' => 'seats', 'centre' => 'new-1', 'programme' => 'technical-support', 'seats' => 4],
        ]], $this->bearer($this->admin))->assertUnprocessable()->assertJsonPath('errors.cart.0', 'Technical Support starts at 10 seats across your centres.');
        $this->fresh()->postJson($this->url('/plan/quote'), ['cart' => [['type' => 'bundle', 'kind' => 'whatsapp']]], $this->bearer($this->admin))
            ->assertUnprocessable()->assertJsonPath('errors.cart.0', 'That bundle is not on sale.');
    }

    public function test_months_round_part_months_up_and_never_exceed_a_year(): void
    {
        $today = Carbon::parse('2027-01-15');
        $this->assertSame(12, PlanPricing::months(null, $today));
        $this->assertSame(12, PlanPricing::months(Carbon::parse('2027-01-01'), $today));
        $this->assertSame(1, PlanPricing::months(Carbon::parse('2027-01-20'), $today));
        $this->assertSame(1, PlanPricing::months(Carbon::parse('2027-02-15'), $today));
        $this->assertSame(2, PlanPricing::months(Carbon::parse('2027-02-16'), $today));
        $this->assertSame(12, PlanPricing::months(Carbon::parse('2028-01-15'), $today));
    }
}
