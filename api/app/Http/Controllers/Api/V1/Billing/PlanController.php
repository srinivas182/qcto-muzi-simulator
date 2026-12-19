<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Billing;

use App\Billing\PlanCheckout;
use App\Billing\PlanSeats;
use App\Http\Controllers\Controller;
use App\Models\Centre;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** CP-4: the academy's Plan & seats: see it, buy more (one checkout), move unused seats, rename a centre. */
final class PlanController extends Controller
{
    public function __construct(private readonly PlanSeats $plan, private readonly TenantContext $context) {}

    public function show(): JsonResponse
    {
        return response()->json(['data' => $this->plan->present($this->tenant())]);
    }

    public function order(Request $request, PlanCheckout $checkout): JsonResponse
    {
        $data = $request->validate([
            'cart' => ['required', 'array', 'min:1', 'max:100'], 'cart.*.type' => ['required', 'in:centre,seats,bundle'],
            'cart.*.ref' => ['nullable', 'string', 'max:64'], 'cart.*.name' => ['nullable', 'string', 'min:2', 'max:120'], 'cart.*.town' => ['nullable', 'string', 'max:120'],
            'cart.*.centre' => ['nullable', 'string', 'max:64'], 'cart.*.programme' => ['nullable', 'string', 'max:64'], 'cart.*.seats' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'cart.*.kind' => ['nullable', 'string', 'max:32'],
        ]);
        $r = $checkout->order($this->tenant(), array_values($data['cart']), $this->actor($request));

        return response()->json(['data' => PlanSeats::orderResult($r['order'], $r['invoice'])], 201);
    }

    public function move(Request $request): JsonResponse
    {
        $data = $request->validate(['programme' => ['required', 'string', 'max:64'], 'from' => ['required', 'uuid'], 'to' => ['required', 'uuid'], 'seats' => ['required', 'integer', 'min:1', 'max:100000']]);
        $this->plan->move($data['programme'], Centre::query()->findOrFail($data['from']), Centre::query()->findOrFail($data['to']), (int) $data['seats'], $this->actor($request));

        return $this->show();
    }

    public function centre(Request $request, Centre $centre): JsonResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'min:2', 'max:120'], 'address' => ['nullable', 'string', 'max:255']]);
        $this->plan->rename($centre, $data['name'], $data['address'] ?? null, $this->actor($request));

        return $this->show();
    }

    private function tenant(): Tenant
    {
        /** @var Tenant $tenant */
        $tenant = $this->context->tenant();

        return $tenant;
    }

    private function actor(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
