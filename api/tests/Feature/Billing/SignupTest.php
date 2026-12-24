<?php

declare(strict_types=1);

namespace Tests\Feature\Billing;

use App\Identity\OtpService;
use App\Models\BillingSetting;
use App\Models\Centre;
use App\Models\Invoice;
use App\Models\LicencePool;
use App\Models\PlanOrder;
use App\Models\Signup;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\InvitationLink;
use App\Notifications\SignupDecided;
use App\Notifications\SignupLink;
use App\Programmes\GuideImporter;
use App\Tenancy\TenantContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Access\AccessTestCase;

/** CP-3: onboarding by HQ link or public sign-up, one invoice, and payment opening everything at once. */
final class SignupTest extends AccessTestCase
{
    private const ADDRESS = ['line1' => '12 Vilakazi Street', 'city' => 'Soweto', 'province' => 'Gauteng', 'postal_code' => '1804'];

    private string $super;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Carbon::setTestNow('2027-02-01 09:00:00');
        app(GuideImporter::class)->import(publish: true);
        app(TenantContext::class)->clear();
        [, $this->super] = $this->person(null, 'super_admin', ['email' => 'srini@hq.test']);
        BillingSetting::current()->update(['vat_rate' => 15]);
        $this->fresh()->putJson($this->url('/platform/price-list', self::HQ), [
            'centre_year_cents' => 1200000, 'bundles' => [['kind' => 'sms', 'size' => 1000, 'cents' => 35000]],
        ], $this->bearer($this->super))->assertOk();
        $this->fresh()->putJson($this->url('/platform/price-list/programmes/technical-support', self::HQ), [
            'min_seats' => 10, 'prices' => [['from_seats' => 10, 'unit_price_cents' => 250000], ['from_seats' => 50, 'unit_price_cents' => 210000]],
        ], $this->bearer($this->super))->assertOk();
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

    /** @return array<string, mixed> */
    private function form(string $academy = 'Kasi Skills Academy', ?string $email = 'owner@kasi.test'): array
    {
        return [
            'academy' => ['name' => $academy, 'registration_number' => '2019/123456/07', 'vat_number' => '4123456789', 'address' => self::ADDRESS], 'name' => 'Thandi Mokoena', 'email' => $email, 'phone' => '0821234567',
            'password' => 'a-strong-pass-1', 'password_confirmation' => 'a-strong-pass-1', ...$this->codes($email),
            'centres' => [['ref' => 'c1', 'name' => 'Soweto', 'town' => 'Johannesburg'], ['ref' => 'c2', 'name' => 'Durban']],
            'cart' => [
                ['type' => 'seats', 'centre' => 'c1', 'programme' => 'technical-support', 'seats' => 30],
                ['type' => 'seats', 'centre' => 'c2', 'programme' => 'technical-support', 'seats' => 25],
                ['type' => 'bundle', 'kind' => 'sms'],
            ],
            'consents' => ['terms' => true, 'popia_processing' => true],
        ];
    }

    private function token(): string
    {
        $url = (string) $this->fresh()->postJson($this->url('/platform/signups', self::HQ), ['email' => 'Owner@Kasi.test', 'academy' => 'Kasi Skills Academy'], $this->bearer($this->super))
            ->assertCreated()->json('url');
        $this->assertStringStartsWith('https://admin.simuwork.test/start/', $url);
        Notification::assertSentOnDemand(SignupLink::class);

        return substr($url, strrpos($url, '/') + 1);
    }

    private function tenant(string $slug): Tenant
    {
        return Tenant::query()->where('slug', $slug)->firstOrFail();
    }

    private function in(Tenant $tenant, callable $fn): mixed
    {
        return app(TenantContext::class)->runAs($tenant, $fn);
    }

    private function pay(Invoice $invoice): TestResponse
    {
        return $this->fresh()->postJson($this->url("/platform/billing/invoices/{$invoice->id}/payments", self::HQ), [
            'amount_cents' => $invoice->total_cents, 'reference' => 'FNB 0099', 'paid_on' => today()->toDateString(),
        ], $this->bearer($this->super));
    }

    public function test_an_hq_link_creates_the_academy_and_payment_opens_centres_seats_and_bundles(): void
    {
        $token = $this->token();
        $this->fresh()->getJson($this->url("/signup/link/{$token}", self::HQ))->assertOk()
            ->assertJsonPath('data.open', true)->assertJsonPath('data.link.email', 'owner@kasi.test')->assertJsonPath('data.centre_year_cents', 1200000);

        $done = $this->fresh()->postJson($this->url("/signup/link/{$token}", self::HQ), $this->form(email: null))->assertCreated()->json('data');
        $this->assertSame('approved', $done['status']);
        $this->assertSame('https://kasi-skills-academy.simuwork.test', $done['academy_url']);
        Notification::assertSentOnDemand(InvitationLink::class);
        $this->fresh()->getJson($this->url("/signup/link/{$token}", self::HQ))->assertNotFound(); // used

        $tenant = $this->tenant('kasi-skills-academy');
        $this->assertSame(Tenant::STATUS_TRIAL, $tenant->status);
        // OB-11 (Varad #13): the mobile number proved at sign-up signs the admin in with a phone code too.
        $this->assertSame('+27821234567', $this->in($tenant, fn () => User::query()->where('email', 'owner@kasi.test')->value('phone')));
        $this->fresh()->postJson($this->url('/auth/otp/request', 'kasi-skills-academy.simuwork.test'), ['phone' => '082 123 4567'])->assertStatus(202);
        $this->fresh()->postJson($this->url('/auth/otp/verify', 'kasi-skills-academy.simuwork.test'), ['phone' => '082 123 4567', 'code' => '123456'])->assertOk()->assertJsonStructure(['token']);
        /** @var Invoice $invoice */
        $invoice = $this->in($tenant, fn () => Invoice::query()->sole());
        $this->assertSame(2 * 1200000 + 55 * 210000 + 35000, $invoice->subtotal_cents);
        $this->assertCount(5, $invoice->lines);
        $this->assertSame(0, $this->in($tenant, fn () => Centre::query()->count())); // nothing opens before payment

        $this->pay($invoice)->assertSuccessful();
        $this->pay($invoice)->assertUnprocessable(); // already paid

        $tenant->refresh();
        $this->assertSame(Tenant::STATUS_ACTIVE, $tenant->status);
        $this->assertSame('2028-02-01', $tenant->renews_on?->toDateString());
        $this->assertSame(['sms' => 1000], $tenant->bundle_credits);
        $centres = $this->in($tenant, fn () => Centre::query()->orderBy('name')->get());
        $this->assertSame(['Durban', 'Soweto'], $centres->pluck('name')->all());
        $this->assertSame('2028-02-01', $centres[0]->plan_until?->toDateString());
        $pools = $this->in($tenant, fn () => LicencePool::query()->with('centre')->orderBy('seats')->get());
        $this->assertSame([25, 30], $pools->pluck('seats')->all());
        $this->assertSame(['Durban', 'Soweto'], $pools->map(fn ($p) => $p->centre?->name)->all());
        $this->assertSame([LicencePool::ACTIVE], $pools->pluck('status')->unique()->values()->all());
        $this->assertSame('2028-01-31', $pools[0]->ends_on?->toDateString());
        $this->assertSame(210000, $pools[0]->unit_price_cents);
        $this->assertSame(PlanOrder::PAID, $this->in($tenant, fn () => PlanOrder::query()->sole()->status));
    }

    public function test_wt2_the_academy_previews_its_website_designs_and_the_chosen_one_is_live_on_day_one(): void
    {
        // The preview is the real page in the chosen design, with the academy's name, colours and programmes. Nothing is saved.
        $preview = $this->fresh()->postJson($this->url('/signup/website-preview', self::HQ), ['name' => 'Kasi Skills Academy', 'programmes' => ['technical-support'],
            'website' => ['layout' => 'vivid', 'primary' => '#0B5D4B', 'accent' => '#F2B33D']])->assertOk()->assertJsonPath('data.page', 'home')->json('data.html');
        foreach (['class="t-vivid themed is-home"', 'Kasi Skills Academy', 'Technical Support', '--p:#0B5D4B', 'noindex', 'Developed and Maintained by Mayura Consultancy Services'] as $part) {
            $this->assertStringContainsString($part, (string) $preview);
        }
        $this->fresh()->postJson($this->url('/signup/website-preview', self::HQ), ['name' => 'Kasi Skills Academy', 'programmes' => ['technical-support'], 'page' => 'programme'])
            ->assertOk()->assertJsonPath('data.page', 'programme')->assertSee('What you will be able to do');
        $this->fresh()->postJson($this->url('/signup/website-preview', self::HQ), ['name' => 'Kasi', 'website' => ['layout' => 'bold']])->assertUnprocessable()->assertJsonValidationErrors('website.layout');
        $this->fresh()->postJson($this->url('/signup/website-preview', self::HQ), ['name' => 'Kasi', 'website' => ['primary' => '#F5F5F5']])->assertUnprocessable()->assertJsonValidationErrors('website.primary');
        $this->assertFalse(Tenant::query()->where('slug', 'kasi-skills-academy')->exists());

        // Signing up with a design: the academy's site opens in it, in its colours, on day one.
        $token = $this->token();
        $this->fresh()->postJson($this->url("/signup/link/{$token}", self::HQ), $this->form(email: null) + ['website' => ['layout' => 'corporate', 'primary' => '#0B5D4B', 'accent' => '#F2B33D']])->assertCreated();
        $tenant = $this->tenant('kasi-skills-academy');
        $this->assertSame('corporate', $tenant->site['layout'] ?? null);
        $this->assertNotNull($tenant->site_published_at);
        $this->assertSame('#0B5D4B', $tenant->branding['primary'] ?? null);
        $this->assertSame('#F2B33D', $tenant->branding['accent'] ?? null);
    }

    public function test_public_sign_up_waits_for_hq_and_on_account_opens_at_once(): void
    {
        $this->fresh()->postJson($this->url('/signup', self::HQ), $this->form())->assertNotFound(); // closed by default
        $this->fresh()->getJson($this->url('/signup/offer', self::HQ))->assertOk()->assertJsonPath('data.open', false);
        BillingSetting::current()->update(['public_signup' => true, 'signup_approval' => true]);

        $this->fresh()->postJson($this->url('/signup/quote', self::HQ), ['centres' => $this->form()['centres'], 'cart' => $this->form()['cart']])
            ->assertOk()->assertJsonPath('data.months', 12)->assertJsonPath('data.renews_on', '2028-02-01');
        $this->fresh()->postJson($this->url('/signup', self::HQ), $this->form())->assertCreated()->assertJsonPath('data.status', 'pending')->assertJsonPath('data.academy_url', null);
        $this->fresh()->postJson($this->url('/signup', self::HQ), $this->form('Other Name'))->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->fresh()->postJson($this->url('/signup', self::HQ), $this->form('Kasi Skills Academy', 'two@kasi.test'))->assertUnprocessable()->assertJsonValidationErrors('academy.slug');
        $this->assertFalse(Tenant::query()->where('slug', 'kasi-skills-academy')->exists());

        $id = (string) $this->fresh()->getJson($this->url('/platform/signups?status=pending', self::HQ), $this->bearer($this->super))->assertOk()->json('data.0.id');
        $this->fresh()->postJson($this->url("/platform/signups/{$id}/approve", self::HQ), ['on_account' => true], $this->bearer($this->super))->assertOk()
            ->assertJsonPath('data.status', 'approved')->assertJsonPath('data.tenant.slug', 'kasi-skills-academy');
        $tenant = $this->tenant('kasi-skills-academy');
        $this->assertSame('on_account', $tenant->payment_terms['mode']);
        $this->assertSame(2, $this->in($tenant, fn () => Centre::query()->count()));
        $this->assertSame(55, (int) $this->in($tenant, fn () => LicencePool::query()->where('status', LicencePool::ACTIVE)->sum('seats')));

        // Crediting the invoice closes what opened on account.
        $invoice = $this->in($tenant, fn () => Invoice::query()->sole());
        $this->fresh()->postJson($this->url("/platform/billing/invoices/{$invoice->id}/credit", self::HQ), ['reason' => 'Signed up twice'], $this->bearer($this->super))->assertSuccessful();
        $this->assertSame(0, $this->in($tenant, fn () => LicencePool::query()->where('status', LicencePool::ACTIVE)->count()));
    }

    public function test_hq_turns_a_sign_up_down_with_a_reason_and_the_form_is_checked(): void
    {
        BillingSetting::current()->update(['public_signup' => true, 'signup_approval' => true]);
        $bad = $this->form();
        $bad['cart'] = [['type' => 'bundle', 'kind' => 'sms']];
        $this->fresh()->postJson($this->url('/signup', self::HQ), $bad)->assertUnprocessable()->assertJsonPath('errors.cart.0', 'Choose at least one programme and its seats.');
        $bad = $this->form();
        $bad['consents']['popia_processing'] = false;
        $this->fresh()->postJson($this->url('/signup', self::HQ), $bad)->assertUnprocessable()->assertJsonValidationErrors('consents.popia_processing');

        $this->fresh()->postJson($this->url('/signup', self::HQ), $this->form())->assertCreated();
        $signup = Signup::query()->sole();
        $this->fresh()->postJson($this->url("/platform/signups/{$signup->id}/reject", self::HQ), ['reason' => 'We could not verify the accreditation number.'], $this->bearer($this->super))
            ->assertOk()->assertJsonPath('data.status', 'rejected');
        Notification::assertSentOnDemand(SignupDecided::class);
        $this->fresh()->postJson($this->url("/platform/signups/{$signup->id}/approve", self::HQ), [], $this->bearer($this->super))->assertUnprocessable();
        $this->assertSame(0, Tenant::query()->where('slug', 'kasi-skills-academy')->count());
    }

    public function test_an_expired_link_and_provider_staff_are_refused(): void
    {
        $token = $this->token();
        Carbon::setTestNow(now()->addDays(31));
        $this->fresh()->getJson($this->url("/signup/link/{$token}", self::HQ))->assertNotFound();
        [, $admin] = $this->person($this->ubuntu, 'tp_admin');
        $this->assertContains($this->fresh()->getJson($this->url('/platform/signups', self::HQ), $this->bearer($admin))->status(), [401, 403]);
    }
}
