<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Providers;

use App\Audit\AuditLogger;
use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * U7-3c: the provider's add-ons. The live Home Affairs ID check can be switched on only once HQ has set up a
 * verification service; it is billed per check (U7-6). The signing distance alert limit is the provider's choice.
 */
final class AddonController extends Controller
{
    public function __construct(private readonly TenantContext $context) {}

    public function show(): JsonResponse
    {
        return response()->json(['data' => $this->state($this->tenant())]);
    }

    public function update(Request $request, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate(['home_affairs' => ['sometimes', 'boolean'], 'sign_distance_km' => ['sometimes', 'integer', 'min:5', 'max:2000']]);
        $tenant = $this->tenant();
        if (($data['home_affairs'] ?? false) && ! $this->available()) {
            throw ValidationException::withMessages(['home_affairs' => 'The Home Affairs check is not set up by HQ yet.']);
        }
        $tenant->update(['settings' => array_merge($tenant->settings ?? [], array_intersect_key($data, array_flip(['home_affairs', 'sign_distance_km'])))]);
        /** @var User $actor */
        $actor = $request->user();
        $audit->record('academy.addons_changed', $tenant, null, $data, $actor);

        return response()->json(['data' => $this->state($tenant)]);
    }

    /** @return array<string, mixed> */
    private function state(Tenant $tenant): array
    {
        return ['home_affairs' => ['available' => $this->available(), 'on' => (bool) ($tenant->settings['home_affairs'] ?? false) && $this->available()],
            'sign_distance_km' => (int) ($tenant->settings['sign_distance_km'] ?? 50)];
    }

    private function available(): bool
    {
        return filled(config('services.home_affairs.provider')) && filled(config('services.home_affairs.key'));
    }

    private function tenant(): Tenant
    {
        /** @var Tenant $t */
        $t = $this->context->tenant();

        return $t;
    }
}
