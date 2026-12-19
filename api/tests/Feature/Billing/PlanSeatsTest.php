<?php

declare(strict_types=1);

namespace Tests\Feature\Billing;

use App\Models\BillingSetting;
use App\Models\Centre;
use App\Models\Invoice;
use App\Models\LicencePool;
use App\Models\Package;
use App\Programmes\GuideImporter;
use App\Tenancy\TenantContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Access\AccessTestCase;

/** CP-4: an academy's Plan & seats: see it, buy a centre or seats in one checkout, move unused seats, rename a centre. */
final class PlanSeatsTest extends AccessTestCase
{
    private string $super;

    private string $admin;

    private string $soweto;

    private string $durban;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2027-03-01 09:00:00');
        app(GuideImporter::class)->import(publish: true);
        app(TenantContext::class)->clear();
        [, $this->super] = $this->person(null, 'super_admin', ['email' => 'srini@hq.test']);
        [, $this->admin] = $this->person($this->ubuntu, 'tp_admin');
        BillingSetting::current()->update(['vat_rate' => 15]);
        $this->fresh()->putJson($this->url('/platform/price-list', self::HQ), ['centre_year_cents' => 1200000, 'bundles' => [['kind' => 'sms', 'size' => 1000, 'cents' => 35000]]], $this->bearer($this->super))->assertOk();
        $this->fresh()->putJson($this->url('/platform/price-list/programmes/technical-support', self::HQ), [
            'min_seats' => 10, 'prices' => [['from_seats' => 10, 'unit_price_cents' => 240000], ['from_seats' => 50, 'unit_price_cents' => 200000]],
        ], $this->bearer($this->super))->assertOk();
        $this->ubuntu->forceFill(['renews_on' => '2027-09-01'])->save();
        [$this->soweto, $this->durban] = $this->in(fn () => [
            Centre::query()->create(['name' => 'Soweto', 'plan_until' => '2027-09-01'])->id,
            Centre::query()->create(['name' => 'Durban', 'plan_until' => '2027-09-01'])->id,
        ]);
        $this->in(fn () => LicencePool::query()->create([
            'programme_id' => DB::table('programmes')->where('code', 'technical-support')->value('id'), 'package_id' => Package::query()->where('status', 'published')->value('id'),
            'centre_id' => $this->soweto, 'seats' => 30, 'status' => LicencePool::ACTIVE, 'billing' => 'term', 'term_months' => 12, 'unit_price_cents' => 240000,
            'starts_on' => '2026-09-01', 'ends_on' => '2027-08-31',
        ]));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function in(callable $fn): mixed
    {
        return app(TenantContext::class)->runAs($this->ubuntu, $fn);
    }

    public function test_the_plan_shows_centres_seats_and_the_renewal_date(): void
    {
        $plan = $this->fresh()->getJson($this->url('/plan'), $this->bearer($this->admin))->assertOk()->json('data');
        $this->assertSame('2027-09-01', $plan['renews_on']);
        $this->assertSame(6, $plan['months_left']);
        $this->assertSame(['Soweto', 'Durban'], array_column($plan['centres'], 'name'));
        $this->assertSame([['code' => 'technical-support', 'title' => 'Technical Support', 'seats' => 30, 'used' => 0, 'free' => 30, 'ends_on' => '2027-08-31']], $plan['centres'][0]['programmes']);
        $this->assertSame([], $plan['centres'][1]['programmes']);
        $this->assertSame([], $plan['pending']);
    }

    public function test_adding_a_centre_and_seats_mid_year_is_one_invoice_that_opens_when_paid(): void
    {
        $r = $this->fresh()->postJson($this->url('/plan/orders'), ['cart' => [
            ['type' => 'centre', 'ref' => 'new-1', 'name' => 'Polokwane', 'town' => 'Limpopo'],
            ['type' => 'seats', 'centre' => 'new-1', 'programme' => 'technical-support', 'seats' => 10],
            ['type' => 'seats', 'centre' => $this->durban, 'programme' => 'technical-support', 'seats' => 15],
        ]], $this->bearer($this->admin))->assertCreated()->json('data');
        $this->assertFalse($r['opened']);
        // Six months to the renewal date; 30 held + 25 new = 55 seats: the 50+ band.
        $this->assertSame((int) round((600000 + 100000 * 25) * 1.15), $r['invoice']['total_cents']);
        $this->fresh()->getJson($this->url('/plan'), $this->bearer($this->admin))->assertOk()->assertJsonCount(1, 'data.pending')->assertJsonCount(2, 'data.centres');

        $invoice = $this->in(fn () => Invoice::query()->findOrFail($r['invoice']['id']));
        $this->fresh()->postJson($this->url("/platform/billing/invoices/{$invoice->id}/payments", self::HQ), [
            'amount_cents' => $invoice->total_cents, 'reference' => 'EFT 7', 'paid_on' => today()->toDateString(),
        ], $this->bearer($this->super))->assertSuccessful();

        $plan = $this->fresh()->getJson($this->url('/plan'), $this->bearer($this->admin))->assertOk()->json('data');
        $this->assertSame(['Soweto', 'Durban', 'Polokwane'], array_column($plan['centres'], 'name'));
        $this->assertSame(15, $plan['centres'][1]['programmes'][0]['seats']);
        $this->assertSame(10, $plan['centres'][2]['programmes'][0]['seats']);
        $this->assertSame('2027-08-31', $plan['centres'][2]['programmes'][0]['ends_on']);
        $this->assertSame('2027-09-01', $plan['centres'][2]['plan_until']);
        $this->assertSame('2027-09-01', $plan['renews_on']); // unchanged: one renewal date
        $this->assertSame([], $plan['pending']);
    }

    public function test_unused_seats_move_between_centres_and_keep_their_end_date(): void
    {
        $body = ['programme' => 'technical-support', 'from' => $this->soweto, 'to' => $this->durban];
        $this->fresh()->postJson($this->url('/plan/move'), $body + ['seats' => 31], $this->bearer($this->admin))
            ->assertUnprocessable()->assertJsonPath('errors.seats.0', 'Soweto has 30 unused Technical Support seats to move.');
        $this->fresh()->postJson($this->url('/plan/move'), ['to' => $this->soweto] + $body + ['seats' => 1], $this->bearer($this->admin))->assertUnprocessable();

        $plan = $this->fresh()->postJson($this->url('/plan/move'), $body + ['seats' => 12], $this->bearer($this->admin))->assertOk()->json('data');
        $this->assertSame(18, $plan['centres'][0]['programmes'][0]['seats']);
        $this->assertSame(12, $plan['centres'][1]['programmes'][0]['seats']);
        $this->assertSame('2027-08-31', $plan['centres'][1]['programmes'][0]['ends_on']);
    }

    public function test_a_centre_is_renamed_and_other_academies_cannot_touch_it(): void
    {
        $this->fresh()->patchJson($this->url("/plan/centres/{$this->durban}"), ['name' => 'Durban North', 'address' => '12 Umgeni Rd'], $this->bearer($this->admin))
            ->assertOk()->assertJsonPath('data.centres.1.name', 'Durban North')->assertJsonPath('data.centres.1.address', '12 Umgeni Rd');
        [, $other] = $this->person($this->lebone, 'tp_admin');
        $this->fresh()->patchJson($this->url("/plan/centres/{$this->durban}", 'lebone.simuwork.test'), ['name' => 'Hijacked'], $this->bearer($other))->assertNotFound();
        $this->fresh()->getJson($this->url('/plan', 'lebone.simuwork.test'), $this->bearer($other))->assertOk()->assertJsonCount(0, 'data.centres');
    }
}
