<?php

declare(strict_types=1);

namespace Tests\Feature\Billing;

use App\Http\Controllers\Api\V1\Billing\SignupController;
use App\Identity\OtpService;
use App\Models\BillingSetting;
use App\Models\Centre;
use App\Models\Invoice;
use App\Models\LicencePool;
use App\Models\Signup;
use App\Models\Tenant;
use App\Programmes\GuideImporter;
use App\Tenancy\TenantContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Access\AccessTestCase;

/** CP-5: public sign-up without approval, the free trial, and renewing (or starting the paid plan) from Plan & seats. */
final class TrialRenewalTest extends AccessTestCase
{
    private const ADDRESS = ['line1' => '12 Vilakazi Street', 'city' => 'Soweto', 'province' => 'Gauteng', 'postal_code' => '1804'];

    private string $super;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Carbon::setTestNow('2027-04-01 09:00:00');
        app(GuideImporter::class)->import(publish: true);
        app(TenantContext::class)->clear();
        [, $this->super] = $this->person(null, 'super_admin', ['email' => 'srini@hq.test']);
        BillingSetting::current()->update(['vat_rate' => 15, 'public_signup' => true]);
        $this->fresh()->putJson($this->url('/platform/price-list', self::HQ), ['centre_year_cents' => 1200000], $this->bearer($this->super))
            ->assertOk()->assertJsonPath('data.trial_days', 30)->assertJsonPath('data.trial_programmes', 2)->assertJsonPath('data.signup_approval', false);
        foreach (['technical-support', 'systems-support', 'data-analytics'] as $code) {
            $this->fresh()->putJson($this->url("/platform/price-list/programmes/{$code}", self::HQ), [
                'min_seats' => 10, 'prices' => [['from_seats' => 10, 'unit_price_cents' => 240000], ['from_seats' => 50, 'unit_price_cents' => 200000]],
            ], $this->bearer($this->super))->assertOk();
        }
    }

    /** OB-1: the email and phone codes, sent as the form does (test mode: 123456). @return array{email_code: string, phone_code: string} */
    private function codes(?string $email): array
    {
        config(['identity.otp.test_code' => '123456', 'identity.otp.max_sends_per_window' => 100]);
        app(TenantContext::class)->runAs(null, function () use ($email): void {
            $email !== null && app(OtpService::class)->sendEmail($email, 'signup');
            app(OtpService::class)->send('+27821234567', 'signup');
        });

        return ['email_code' => '123456', 'phone_code' => '123456'];
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @param list<string> $programmes */
    private function form(array $programmes = ['technical-support', 'systems-support'], string $payment = 'trial'): array
    {
        return [
            'academy' => ['name' => 'Kasi Skills Academy', 'address' => self::ADDRESS], 'name' => 'Thandi Mokoena', 'email' => 'owner@kasi.test', 'phone' => '0821234567', 'payment' => $payment,
            'password' => 'a-strong-pass-1', 'password_confirmation' => 'a-strong-pass-1', ...$this->codes('owner@kasi.test'),
            'centres' => [['ref' => 'c1', 'name' => 'Soweto'], ['ref' => 'c2', 'name' => 'Durban']],
            'cart' => array_map(fn ($p) => ['type' => 'seats', 'centre' => 'c1', 'programme' => $p, 'seats' => 20], $programmes),
            'consents' => ['terms' => true, 'popia_processing' => true],
        ];
    }

    private function in(Tenant $tenant, callable $fn): mixed
    {
        return app(TenantContext::class)->runAs($tenant, $fn);
    }

    private function admin(Tenant $tenant): string
    {
        return $this->person($tenant, 'tp_admin')[1];
    }

    public function test_a_public_free_trial_opens_at_once_with_nothing_to_pay(): void
    {
        $this->fresh()->postJson($this->url('/signup', self::HQ), $this->form(['technical-support', 'systems-support', 'data-analytics']))
            ->assertUnprocessable()->assertJsonPath('errors.cart.0', 'The free trial includes up to 2 programmes. Remove one, or choose Pay now.');

        $r = $this->fresh()->postJson($this->url('/signup', self::HQ), $this->form())->assertCreated()->json('data');
        $this->assertSame(['approved', true, '2027-05-01'], [$r['status'], $r['trial'], $r['trial_ends_on']]);
        $this->assertSame('approved', Signup::query()->sole()->status); // no HQ approval needed

        $tenant = Tenant::query()->where('slug', 'kasi-skills-academy')->firstOrFail();
        $this->assertSame(Tenant::STATUS_TRIAL, $tenant->status);
        $this->assertSame(0, $this->in($tenant, fn () => Invoice::query()->count()));
        $this->assertSame(2, $this->in($tenant, fn () => Centre::query()->count()));
        $pools = $this->in($tenant, fn () => LicencePool::query()->get());
        $this->assertSame([20, 20], $pools->pluck('seats')->all());
        $this->assertSame(['2027-04-30'], $pools->map(fn ($p) => $p->ends_on?->toDateString())->unique()->values()->all());

        $plan = $this->fresh()->getJson($this->url('/plan', 'kasi-skills-academy.simuwork.test'), $this->bearer($this->admin($tenant)))->assertOk()->json('data');
        $this->assertTrue($plan['trial']);
        $this->assertSame('2027-05-01', $plan['renews_on']);
    }

    public function test_ob1_codes_password_vat_address_and_only_ready_programmes(): void
    {
        // Only programmes ready for learners are offered; HQ's pilot switch counts as ready.
        $this->assertSame([], $this->fresh()->getJson($this->url('/signup/offer', self::HQ))->assertOk()->json('data.programmes'));
        DB::table('programmes')->where('code', 'technical-support')->update(['pilot_live' => true]);
        Cache::forget('readiness:live-codes');
        $offer = $this->fresh()->getJson($this->url('/signup/offer', self::HQ))->json('data');
        $this->assertSame(['technical-support'], array_column($offer['programmes'], 'code'));
        $this->assertTrue($offer['checks']); // registration and accreditation formats are checked by default

        // Codes: a wrong one is refused; formats are checked.
        $bad = $this->form(['technical-support']);
        $bad['phone_code'] = '000000';
        $this->fresh()->postJson($this->url('/signup', self::HQ), $bad)->assertUnprocessable()->assertJsonValidationErrors('phone_code');
        $bad = $this->form(['technical-support']);
        $bad['academy'] += ['registration_number' => '12345', 'vat_number' => '1234'];
        unset($bad['academy']['address']['postal_code']);
        $this->fresh()->postJson($this->url('/signup', self::HQ), $bad)->assertUnprocessable()
            ->assertJsonValidationErrors(['academy.registration_number', 'academy.vat_number', 'academy.address.postal_code']);
        $this->assertSame('+27722947896', SignupController::saMobile('72 294 7896')); // no leading 0, as Srini typed it
        $this->assertNull(SignupController::saMobile('012 345 6789')); // a landline is not a mobile
        // 21 Dec 2026: sign-up takes the country code like sign-in (an Indian number, and one missing digits).
        $this->assertSame('+919876543210', SignupController::mobile('+91 98765 43210'));
        $this->assertNull(SignupController::mobile('+913511765'));
        $this->assertSame('+27722947896', SignupController::mobile('+27 72 294 7896'));
        $this->assertSame(['sent' => ['email', 'phone'], 'test' => true], $this->fresh()->postJson($this->url('/signup/codes', self::HQ), ['email' => 'x@kasi.test', 'phone' => '0821234567'])->assertOk()->json('data'));

        // The academy exists at once with the admin's password, VAT number and billing address.
        $form = $this->form(['technical-support']);
        $form['academy']['vat_number'] = '4123456789';
        $this->fresh()->postJson($this->url('/signup', self::HQ), $form)->assertCreated();
        $tenant = Tenant::query()->where('slug', 'kasi-skills-academy')->firstOrFail();
        $this->assertSame(['4123456789', '1804'], [$tenant->vat_number, $tenant->address['postal_code'] ?? null]);
        $this->fresh()->postJson($this->url('/auth/login', 'kasi-skills-academy.simuwork.test'), ['email' => 'owner@kasi.test', 'password' => 'a-strong-pass-1'])->assertOk();
        $this->assertNull(DB::table('signups')->value('admin_password')); // the hash is not kept once the account exists
        // Its address opens its own starter website at once, with its contact details (not the sign-in page).
        $this->fresh()->get('http://kasi-skills-academy.simuwork.test/')->assertOk()->assertSee('Kasi Skills Academy')->assertSee('owner@kasi.test')
            ->assertSee('Developed and Maintained by Mayura Consultancy Services');
    }

    public function test_after_the_trial_the_paid_plan_is_one_renewal_invoice_and_payment_keeps_the_same_seats(): void
    {
        $this->fresh()->postJson($this->url('/signup', self::HQ), $this->form())->assertCreated();
        $tenant = Tenant::query()->where('slug', 'kasi-skills-academy')->firstOrFail();
        $host = 'kasi-skills-academy.simuwork.test';
        $admin = $this->admin($tenant);

        // Buying more is for after the trial.
        $this->fresh()->postJson($this->url('/plan/orders', $host), ['cart' => [['type' => 'bundle', 'kind' => 'sms']]], $this->bearer($admin))
            ->assertUnprocessable()->assertJsonPath('errors.cart.0', 'During the free trial, start your paid plan first (Plan & seats → Start my paid plan). Then you can add more.');

        Carbon::setTestNow('2027-04-20 09:00:00');
        $renewal = $this->fresh()->getJson($this->url('/plan/renewal/quote', $host), $this->bearer($admin))->assertOk()->json('data');
        $this->assertCount(2, $renewal['items']);
        $this->assertSame('2027-04-20', $renewal['quote']['starts_on']); // a trial converts from today
        $this->assertSame('2028-04-20', $renewal['quote']['renews_on']);
        $soweto = $renewal['items'][0]['centre'];
        $key = "{$soweto}|technical-support";
        $quote = $this->fresh()->postJson($this->url('/plan/renewal/quote', $host), ['seats' => [$key => 30]], $this->bearer($admin))->assertOk()->json('data.quote');
        // 2 centres for a year, and 30 + 20 seats (bands count per programme across centres: both under 50).
        $this->assertSame(2 * 1200000 + 50 * 240000, $quote['subtotal_cents']);

        $r = $this->fresh()->postJson($this->url('/plan/renewal', $host), ['seats' => [$key => 30]], $this->bearer($admin))->assertCreated()->json('data');
        $this->assertFalse($r['opened']);
        $this->fresh()->postJson($this->url('/plan/renewal', $host), [], $this->bearer($admin))->assertUnprocessable()->assertJsonValidationErrors('renewal');

        $invoice = $this->in($tenant, fn () => Invoice::query()->findOrFail($r['invoice']['id']));
        $this->assertStringStartsWith('Renewal: Centre plan: Soweto', $invoice->lines[0]['description']);
        $this->fresh()->postJson($this->url("/platform/billing/invoices/{$invoice->id}/payments", self::HQ), [
            'amount_cents' => $invoice->total_cents, 'reference' => 'EFT KASI', 'paid_on' => today()->toDateString(),
        ], $this->bearer($this->super))->assertSuccessful();

        $tenant->refresh();
        $this->assertSame([Tenant::STATUS_ACTIVE, '2028-04-20'], [$tenant->status, $tenant->renews_on?->toDateString()]);
        $pools = $this->in($tenant, fn () => LicencePool::query()->orderByDesc('seats')->get());
        $this->assertCount(2, $pools); // the same pools, extended: learners keep their seats
        $this->assertSame([30, 20], $pools->pluck('seats')->all());
        $this->assertSame(['2028-04-19'], $pools->map(fn ($p) => $p->ends_on?->toDateString())->unique()->values()->all());
        $this->assertSame([240000], $pools->pluck('unit_price_cents')->unique()->values()->all());
        $this->assertSame(['2028-04-20'], $this->in($tenant, fn () => Centre::query()->get()->map(fn ($c) => $c->plan_until?->toDateString())->unique()->values()->all()));
        $this->assertFalse($this->fresh()->getJson($this->url('/plan', $host), $this->bearer($admin))->json('data.trial'));
    }

    public function test_a_paid_academy_renews_early_from_its_renewal_date(): void
    {
        $this->fresh()->postJson($this->url('/signup', self::HQ), $this->form(['technical-support'], 'pay'))->assertCreated();
        $tenant = Tenant::query()->where('slug', 'kasi-skills-academy')->firstOrFail();
        $invoice = $this->in($tenant, fn () => Invoice::query()->sole());
        $this->fresh()->postJson($this->url("/platform/billing/invoices/{$invoice->id}/payments", self::HQ), [
            'amount_cents' => $invoice->total_cents, 'reference' => 'EFT 1', 'paid_on' => today()->toDateString(),
        ], $this->bearer($this->super))->assertSuccessful();
        $this->assertSame('2028-04-01', $tenant->refresh()->renews_on?->toDateString());

        Carbon::setTestNow('2028-03-10 09:00:00');
        $quote = $this->fresh()->getJson($this->url('/plan/renewal/quote', 'kasi-skills-academy.simuwork.test'), $this->bearer($this->admin($tenant)))->assertOk()->json('data.quote');
        $this->assertSame(['2028-04-01', '2029-04-01', 12], [$quote['starts_on'], $quote['renews_on'], $quote['months']]);
    }

    public function test_hq_starts_the_free_trial_for_an_academy_with_no_seats_and_the_academy_then_sees_its_programmes(): void
    {
        // 21 Dec 2026 (Srini: an academy on "trial" had no programmes): one HQ added by hand starts with no seats.
        DB::table('programmes')->whereIn('code', ['technical-support', 'systems-support'])->update(['pilot_live' => true]);
        Cache::forget('readiness:live-codes');
        $r = $this->fresh()->postJson($this->url('/platform/providers', self::HQ), ['name' => 'Muzi Academy', 'admin_name' => 'Muzi', 'admin_email' => 'muzi@academy.test'], $this->bearer($this->super))->assertCreated();
        $id = (string) $r->json('data.id');
        $this->fresh()->getJson($this->url("/platform/providers/{$id}", self::HQ), $this->bearer($this->super))->assertOk()->assertJsonPath('data.seats', []);
        $tenant = Tenant::query()->findOrFail($id);
        $admin = $this->admin($tenant);
        // Its catalogue shows only programmes ready for learners, none in its plan yet.
        $list = collect($this->fresh()->getJson($this->url('/programmes', $tenant->slug.'.simuwork.test'), $this->bearer($admin))->assertOk()->json('data'));
        $this->assertSame(['systems-support', 'technical-support'], $list->pluck('code')->sort()->values()->all());
        $this->assertSame([false], $list->pluck('held')->unique()->values()->all());

        // Up to the trial's number of ready programmes.
        $this->fresh()->postJson($this->url("/platform/providers/{$id}/trial", self::HQ), ['programmes' => ['technical-support', 'systems-support', 'data-analytics'], 'seats' => 20], $this->bearer($this->super))
            ->assertUnprocessable()->assertJsonValidationErrors('programmes');
        $this->fresh()->postJson($this->url("/platform/providers/{$id}/trial", self::HQ), ['programmes' => ['data-analytics'], 'seats' => 20], $this->bearer($this->super))
            ->assertUnprocessable()->assertJsonPath('errors.programmes.0', 'data-analytics is not ready for learners yet.');
        $this->fresh()->postJson($this->url("/platform/providers/{$id}/trial", self::HQ), ['programmes' => ['technical-support', 'systems-support'], 'seats' => 15], $this->bearer($this->super))
            ->assertOk()->assertJsonPath('data.on_trial', true)->assertJsonPath('data.renews_on', '2027-05-01')->assertJsonCount(2, 'data.seats')->assertJsonPath('data.seats.0.seats', 15);
        $this->fresh()->postJson($this->url("/platform/providers/{$id}/trial", self::HQ), ['programmes' => ['technical-support'], 'seats' => 15], $this->bearer($this->super))->assertUnprocessable();

        // Now it can make a class for them, and they are "in its plan".
        $options = $this->fresh()->getJson($this->url('/cohorts/options', $tenant->slug.'.simuwork.test'), $this->bearer($admin))->assertOk()->json('data.programmes');
        $this->assertSame(['systems-support', 'technical-support'], collect($options)->pluck('code')->sort()->values()->all());
        $this->assertSame([true], collect($this->fresh()->getJson($this->url('/programmes', $tenant->slug.'.simuwork.test'), $this->bearer($admin))->json('data'))->pluck('held')->unique()->values()->all());
        $this->assertSame(1, $this->in($tenant, fn () => Centre::query()->count())); // a "Main centre" was made for the seats
    }
}
