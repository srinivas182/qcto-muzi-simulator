<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Billing;

use App\Billing\PlanPricing;
use App\Billing\PriceList;
use App\Billing\Signups;
use App\Http\Controllers\Controller;
use App\Models\Signup;
use App\Models\User;
use App\Tenancy\DomainService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** CP-3: the "Set up your academy" form (public or HQ link) and HQ's sign-ups list. */
final class SignupController extends Controller
{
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
        $data = $request->validate($this->cartRules() + [
            'academy' => ['required', 'array'], 'academy.name' => ['required', 'string', 'min:2', 'max:120'], 'academy.slug' => ['nullable', 'string', 'max:40'],
            'academy.registration_number' => ['nullable', 'string', 'max:40'], 'academy.accreditation_number' => ['nullable', 'string', 'max:40'],
            'name' => ['required', 'string', 'min:2', 'max:120'], 'email' => [$link === null ? 'required' : 'nullable', 'email:rfc', 'max:190'], 'phone' => ['nullable', 'string', 'max:30'], 'payment' => ['sometimes', 'in:trial,pay'],
            'consents' => ['required', 'array'], 'consents.terms' => ['accepted'], 'consents.popia_processing' => ['accepted'],
        ]);
        $data['centres'] ??= [];
        $data['cart'] ??= [];
        $data['email'] ??= '';
        /** @var array{academy: array<string, mixed>, name: string, email: string, phone?: string|null, centres: list<array{ref: string, name: string, town?: string|null}>, cart: list<array<string, mixed>>} $data */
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
        unset($prices['public_signup'], $prices['signup_approval']);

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

    private function actor(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
