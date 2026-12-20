<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Billing;

use App\Billing\PlanPricing;
use App\Billing\PriceList;
use App\Http\Controllers\Controller;
use App\Models\Programme;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** CP-2: HQ's one-page price list, and the price of a cart for a provider (Plan & seats, onboarding). */
final class PriceListController extends Controller
{
    public function __construct(private readonly PriceList $prices) {}

    public function show(): JsonResponse
    {
        return response()->json(['data' => $this->prices->present()]);
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'centre_year_cents' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:1000000000'], 'centre_month_cents' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:100000000'],
            'public_signup' => ['sometimes', 'boolean'], 'signup_approval' => ['sometimes', 'boolean'], 'signup_validate_numbers' => ['sometimes', 'boolean'],
            'trial_days' => ['sometimes', 'integer', 'min:0', 'max:90'], 'trial_programmes' => ['sometimes', 'integer', 'min:1', 'max:20'], 'bundles' => ['sometimes', 'array'], 'bundles.*.kind' => ['required', 'string'],
            'bundles.*.size' => ['required', 'integer', 'min:0', 'max:10000000'], 'bundles.*.cents' => ['required', 'integer', 'min:0', 'max:1000000000'],
        ]);
        $this->prices->update($data, $this->actor($request));

        return $this->show();
    }

    public function seats(Request $request, string $code): JsonResponse
    {
        $data = $request->validate(['min_seats' => ['required', 'integer', 'min:1', 'max:10000'], 'prices' => ['required', 'array', 'min:1', 'max:10'],
            'prices.*.from_seats' => ['required', 'integer', 'min:1', 'max:100000'], 'prices.*.unit_price_cents' => ['required', 'integer', 'min:1', 'max:1000000000']]);
        $programme = Programme::query()->where('code', $code)->firstOrFail();
        /** @var list<array{from_seats: int, unit_price_cents: int}> $bands */
        $bands = array_map(fn (array $b) => ['from_seats' => (int) $b['from_seats'], 'unit_price_cents' => (int) $b['unit_price_cents']], array_values($data['prices']));
        $this->prices->setSeatPrices($programme, (int) $data['min_seats'], $bands, $this->actor($request));

        return $this->show();
    }

    /** A provider's cart, priced (nothing is bought). */
    public function quote(Request $request, PlanPricing $pricing, TenantContext $context): JsonResponse
    {
        $data = $request->validate(['cart' => ['required', 'array', 'min:1', 'max:200'], 'cart.*.type' => ['required', 'in:centre,seats,bundle'],
            'cart.*.ref' => ['nullable', 'string', 'max:64'], 'cart.*.name' => ['nullable', 'string', 'max:120'], 'cart.*.centre' => ['nullable', 'string', 'max:64'],
            'cart.*.programme' => ['nullable', 'string', 'max:64'], 'cart.*.seats' => ['nullable', 'integer', 'min:0', 'max:100000'], 'cart.*.kind' => ['nullable', 'string', 'max:32']]);

        return response()->json(['data' => $pricing->quote($context->tenant(), array_values($data['cart']))]);
    }

    private function actor(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
