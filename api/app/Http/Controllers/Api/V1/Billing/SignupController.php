<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Billing;

use App\Audit\AuditLogger;
use App\Billing\PlanPricing;
use App\Billing\PriceList;
use App\Billing\Signups;
use App\Branding\BrandingService;
use App\Http\Controllers\Controller;
use App\Identity\OtpService;
use App\Identity\PhoneNumber;
use App\Models\BillingSetting;
use App\Models\DemoRequest;
use App\Models\Signup;
use App\Models\User;
use App\Platform\AddressLookup;
use App\Programmes\Readiness;
use App\Sites\ProviderSite;
use App\Sites\SitePages;
use App\Tenancy\DomainService;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** CP-3: the "Set up your academy" form (public or HQ link) and HQ's sign-ups list. */
final class SignupController extends Controller
{
    /** CIPC company registration number, e.g. 2015/123456/07 (OB-1, when HQ switches the checks on). */
    private const CIPC = '/^\d{4}\/\d{6}\/\d{2}$/';

    /** SETA or QCTO accreditation reference: letters, digits, slashes, dots and dashes. */
    private const ACCREDITATION = '/^[A-Za-z0-9][A-Za-z0-9 \/.-]{3,39}$/';

    public function __construct(private readonly Signups $signups, private readonly PriceList $prices) {}

    /** What can be bought, for the form (public). */
    public function offer(): JsonResponse
    {
        return response()->json(['data' => $this->offerData(null)]);
    }

    public function link(string $token): JsonResponse
    {
        $signup = $this->signups->byToken($token);

        return response()->json(['data' => $this->offerData($signup)]);
    }

    /** Price a cart before submitting (public, no academy yet). */
    public function quote(Request $request, PlanPricing $pricing): JsonResponse
    {
        $data = $request->validate($this->cartRules());
        $cart = array_merge(array_map(fn (array $c) => ['type' => 'centre'] + $c, $data['centres'] ?? []), $data['cart'] ?? []);

        return response()->json(['data' => $pricing->quote(null, array_values($cart))]);
    }

    /** South African address suggestions while typing (OpenStreetMap / Geoapify / LocationIQ as HQ set them). */
    /**
     * WT-2: the website the academy will get, in the design it is looking at, before it signs up: its name, colours and
     * chosen programmes with the starter text. Rendered by the same pages as the live site; nothing is saved.
     */
    public function websitePreview(Request $request, ProviderSite $sites, SitePages $pages): JsonResponse
    {
        $data = $request->validate(self::websiteRules() + [
            'name' => ['required', 'string', 'min:2', 'max:120'], 'page' => ['sometimes', 'in:home,programme'],
            'programmes' => ['sometimes', 'array', 'max:'.ProviderSite::MAX_PROGRAMMES], 'programmes.*' => ['string', 'max:40'],
        ]);
        $w = (array) ($data['website'] ?? []);
        ['tenant' => $tenant, 'site' => $site] = $sites->preview((string) $data['name'], (string) ($w['layout'] ?? 'jacaranda'), array_values((array) ($data['programmes'] ?? [])),
            (string) ($w['primary'] ?? '#4B45D6'), (string) ($w['accent'] ?? '#C9A24B'));
        $page = ($data['page'] ?? 'home') === 'programme' && $site['list'] !== [] ? 'programme' : 'home';
        $html = $pages->render($tenant, $site, $page, 'en', $page === 'programme' ? ['p' => $site['list'][0]] : ['openings' => collect()], preview: true);

        return response()->json(['data' => ['html' => $html, 'page' => $page]]);
    }

    /**
     * WT-2: the website design and colours chosen at sign-up. The main colour must keep white text readable (as in
     * Branding).
     *
     * @return array<string, list<mixed>>
     */
    public static function websiteRules(): array
    {
        return [
            'website' => ['sometimes', 'array'], 'website.layout' => ['sometimes', 'in:'.implode(',', ProviderSite::THEMES)],
            'website.primary' => ['sometimes', 'regex:/^#[0-9A-Fa-f]{6}$/', function (string $attr, mixed $v, \Closure $fail): void {
                if (is_string($v) && BrandingService::contrastWithWhite($v) < 4.5) {
                    $fail('This colour is too light for white text. Choose a darker shade.');
                }
            }],
            'website.accent' => ['sometimes', 'regex:/^#[0-9A-Fa-f]{6}$/'],
        ];
    }

    public function address(Request $request, AddressLookup $lookup): JsonResponse
    {
        $data = $request->validate(['q' => ['required', 'string', 'min:3', 'max:120']]);

        return response()->json(['data' => $lookup->search((string) $data['q'])]);
    }

    /** OB-1: send the codes that confirm the admin's email and mobile number (test mode: 123456, nothing sent). */
    public function codes(Request $request, OtpService $otp): JsonResponse
    {
        $data = $request->validate(['email' => ['nullable', 'email:rfc,strict', 'max:190'], 'phone' => ['nullable', 'string', 'max:30']]);
        $sent = [];
        if (filled($data['email'] ?? null)) {
            $otp->sendEmail((string) $data['email'], 'signup');
            $sent[] = 'email';
        }
        if (filled($data['phone'] ?? null)) {
            $phone = self::mobile((string) $data['phone']) ?? throw ValidationException::withMessages(['phone' => 'Enter a mobile number: pick the country and type the number, e.g. 082 123 4567.']);
            $otp->send($phone, 'signup');
            $sent[] = 'phone';
        }

        return response()->json(['data' => ['sent' => $sent, 'test' => OtpService::testCode() !== null]]);
    }

    public function store(Request $request): JsonResponse
    {
        return $this->submit($request, null);
    }

    public function storeLink(Request $request, string $token): JsonResponse
    {
        return $this->submit($request, $this->signups->byToken($token));
    }

    public function index(Request $request): JsonResponse
    {
        $status = $request->query('status');
        $rows = Signup::query()->with('tenant')->when(is_string($status) && $status !== '', fn ($q) => $q->where('status', $status))->latest()->limit(200)->get();

        return response()->json(['data' => $rows->map(fn (Signup $s) => $this->signups->present($s))->values(), 'public_signup' => Signups::publicOpen()]);
    }

    /** OB-1: demo requests from the platform's landing page. */
    public function demos(): JsonResponse
    {
        return response()->json(['data' => DemoRequest::query()->latest()->limit(200)->get(['id', 'name', 'email', 'phone', 'academy', 'learners', 'message', 'status', 'created_at'])]);
    }

    public function demoStatus(Request $request, DemoRequest $demo): JsonResponse
    {
        $data = $request->validate(['status' => ['required', 'in:'.implode(',', DemoRequest::STATUSES)]]);
        $demo->update($data);
        app(TenantContext::class)->runAs(null, fn () => app(AuditLogger::class)->record('demo_requests.status', $demo, null, ['status' => $data['status']], $this->actor($request)), platform: true);

        return response()->json(['data' => $demo]);
    }

    public function invite(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'email:rfc', 'max:190'], 'name' => ['nullable', 'string', 'max:120'], 'academy' => ['nullable', 'string', 'max:120'], 'on_account' => ['sometimes', 'boolean']]);
        $r = $this->signups->invite($data['email'], $data['name'] ?? null, $data['academy'] ?? null, (bool) ($data['on_account'] ?? false), $this->actor($request));

        return response()->json(['data' => $this->signups->present($r['signup']), 'url' => $r['url']], 201);
    }

    public function approve(Request $request, Signup $signup): JsonResponse
    {
        $data = $request->validate(['on_account' => ['sometimes', 'boolean']]);
        $signup = $this->signups->approve($signup, $this->actor($request), isset($data['on_account']) ? (bool) $data['on_account'] : null);

        return response()->json(['data' => $this->signups->present($signup->load('tenant'))]);
    }

    public function reject(Request $request, Signup $signup): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);

        return response()->json(['data' => $this->signups->present($this->signups->reject($signup, $data['reason'], $this->actor($request)))]);
    }

    private function submit(Request $request, ?Signup $link): JsonResponse
    {
        $checks = BillingSetting::current()->signup_validate_numbers;
        $data = $request->validate($this->cartRules() + [
            'academy' => ['required', 'array'], 'academy.name' => ['required', 'string', 'min:2', 'max:120'], 'academy.slug' => ['nullable', 'string', 'max:40'],
            'academy.registration_number' => ['nullable', 'string', 'max:40', ...($checks ? ['regex:'.self::CIPC] : [])],
            'academy.accreditation_number' => ['nullable', 'string', 'max:40', ...($checks ? ['regex:'.self::ACCREDITATION] : [])],
            'academy.vat_number' => ['nullable', 'string', 'regex:/^4\d{9}$/'], // SARS VAT numbers: 10 digits starting with 4
            // OB-1: the billing address is printed on every tax invoice (SARS: buyer's name and address above R5,000)
            'academy.address' => ['required', 'array'], 'academy.address.line1' => ['required', 'string', 'min:3', 'max:120'], 'academy.address.line2' => ['nullable', 'string', 'max:120'],
            'academy.address.city' => ['required', 'string', 'min:2', 'max:80'], 'academy.address.province' => ['required', 'string', 'max:40'], 'academy.address.postal_code' => ['required', 'string', 'regex:/^\d{4}$/'],
            'name' => ['required', 'string', 'min:2', 'max:120'], 'email' => [$link === null ? 'required' : 'nullable', 'email:rfc,strict', 'max:190'],
            'phone' => ['required', 'string', 'max:30'], 'email_code' => [$link === null ? 'required' : 'nullable', 'string', 'max:10'], 'phone_code' => ['required', 'string', 'max:10'],
            'password' => ['required', 'string', 'min:10', 'max:200', 'confirmed'], 'payment' => ['sometimes', 'in:trial,pay'],
            'consents' => ['required', 'array'], 'consents.terms' => ['accepted'], 'consents.popia_processing' => ['accepted'],
        ] + self::websiteRules());
        // OB-1: the codes prove the email and the mobile number belong to the person signing up.
        $otp = app(OtpService::class);
        $phone = self::mobile((string) $data['phone']) ?? throw ValidationException::withMessages(['phone' => 'Enter a mobile number: pick the country and type the number, e.g. 082 123 4567.']);
        // Test mode: the fixed code works without pressing "Send codes" (nothing is sent anyway).
        $test = OtpService::testCode();
        $ok = fn (string $to, string $code) => ($test !== null && hash_equals($test, trim($code))) || $otp->verify($to, 'signup', $code);
        if (! $ok($phone, (string) $data['phone_code'])) {
            throw ValidationException::withMessages(['phone_code' => 'The code sent to your mobile number is not valid or has expired. Check the SMS, or tap Send codes again for a new one.']);
        }
        if ($link === null && ! $ok(mb_strtolower(trim((string) $data['email'])), (string) $data['email_code'])) {
            throw ValidationException::withMessages(['email_code' => 'The code sent to your email is not valid or has expired. Check your inbox, or tap Send codes again for a new one.']);
        }
        $data['phone'] = $phone;
        $data['centres'] ??= [];
        $data['cart'] ??= [];
        $data['email'] ??= '';
        /** @var array{academy: array<string, mixed>, name: string, email: string, phone?: string|null, password?: string|null, centres: list<array{ref: string, name: string, town?: string|null}>, cart: list<array<string, mixed>>} $data */
        $signup = $this->signups->submit($link, $data);
        $signup->load('tenant');

        return response()->json(['data' => [
            'status' => $signup->status,
            'academy_url' => $signup->tenant !== null ? 'https://'.DomainService::primaryHost($signup->tenant) : null,
            'email' => $signup->email,
            'trial' => $signup->trial,
            'trial_ends_on' => $signup->trial ? $signup->tenant?->renews_on?->toDateString() : null,
        ]], 201);
    }

    /** @return array<string, mixed> */
    private function offerData(?Signup $link): array
    {
        $prices = $this->prices->present();
        $checks = (bool) $prices['signup_validate_numbers'];
        unset($prices['public_signup'], $prices['signup_approval'], $prices['signup_validate_numbers']);
        // OB-1: only programmes ready for learners are offered (no "coming soon" after buying).
        $live = app(Readiness::class)->liveCodes();
        $prices['programmes'] = array_values(array_filter($prices['programmes'], fn (array $p) => in_array($p['code'], $live, true)));
        $prices['checks'] = $checks;
        $prices['test_codes'] = OtpService::testCode() !== null;
        $prices['brand_name'] = (string) config('app.name');
        $prices['address_lookup'] = app(AddressLookup::class)->enabled();
        $prices['home_url'] = 'https://'.config('tenancy.platform_domain');

        return $prices + ['open' => $link !== null || Signups::publicOpen(), 'renews_on' => PlanPricing::renewsOn(null)->toDateString(), 'platform_domain' => config('tenancy.platform_domain'),
            'link' => $link !== null ? ['email' => $link->email, 'name' => $link->name, 'academy' => $link->academy['name'] ?? null] : null];
    }

    /** @return array<string, mixed> */
    private function cartRules(): array
    {
        return [
            'centres' => ['sometimes', 'array', 'max:50'], 'centres.*.ref' => ['required', 'string', 'max:64', 'distinct'], 'centres.*.name' => ['required', 'string', 'min:2', 'max:120'],
            'centres.*.town' => ['nullable', 'string', 'max:120'], 'cart' => ['sometimes', 'array', 'max:200'], 'cart.*.type' => ['required', 'in:seats,bundle'],
            'cart.*.centre' => ['nullable', 'string', 'max:64'], 'cart.*.programme' => ['nullable', 'string', 'max:64'], 'cart.*.seats' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'cart.*.kind' => ['nullable', 'string', 'max:32'],
        ];
    }

    /**
     * Srini, 21 Dec 2026: sign-up takes the country code like sign-in does. A number from another country (sent with
     * its + code) is checked for that country's length; a South African one must be a mobile.
     */
    public static function mobile(string $input): ?string
    {
        $digits = preg_replace('/\D+/', '', $input) ?? '';
        if (str_starts_with(trim($input), '+') && ! str_starts_with($digits, '27')) {
            return PhoneNumber::normalise($input);
        }

        return self::saMobile($input);
    }

    /** A South African mobile as +27…: "082 123 4567", "+27 82 123 4567" and "82 123 4567" (no leading 0) all work. */
    public static function saMobile(string $input): ?string
    {
        $digits = preg_replace('/\D+/', '', $input) ?? '';
        if (preg_match('/^[6-8]\d{8}$/', $digits) === 1) {
            $digits = '0'.$digits;
        }
        $phone = PhoneNumber::normalise(str_starts_with(trim($input), '+') ? $input : $digits);

        return $phone !== null && preg_match('/^\+27[6-8]\d{8}$/', $phone) === 1 ? $phone : null;
    }

    private function actor(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
