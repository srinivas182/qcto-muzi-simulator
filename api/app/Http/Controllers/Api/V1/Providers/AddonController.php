<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Providers;

use App\Audit\AuditLogger;
use App\Billing\ApplyExitBilling;
use App\Billing\UsageMeter;
use App\Http\Controllers\Controller;
use App\Models\BillingSetting;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * U7-3c: the provider's add-ons. The live Home Affairs ID check can be switched on only once HQ has set up a
 * verification service; it is billed per check (U7-6). The signing distance alert limit is the provider's choice.
 * U7-6: SMS and WhatsApp reminders on or off, monthly caps, this month's use and cost so far.
 */
final class AddonController extends Controller
{
    public function __construct(private readonly TenantContext $context, private readonly UsageMeter $meter, private readonly ApplyExitBilling $billing) {}

    public function show(): JsonResponse
    {
        return response()->json(['data' => $this->state($this->tenant())]);
    }

    public function update(Request $request, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'home_affairs' => ['sometimes', 'boolean'], 'sign_distance_km' => ['sometimes', 'integer', 'min:5', 'max:2000'],
            // U7-6: reminders by SMS / WhatsApp on or off, and a monthly cap per add-on (null = no cap)
            'addons' => ['sometimes', 'array'], 'addons.sms' => ['sometimes', 'boolean'], 'addons.whatsapp' => ['sometimes', 'boolean'],
            'caps' => ['sometimes', 'array'], 'caps.sms' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:1000000'], 'caps.whatsapp' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:1000000'],
            'caps.home_affairs' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:1000000'],
        ]);
        $tenant = $this->tenant();
        if (($data['home_affairs'] ?? false) && ! $this->available()) {
            throw ValidationException::withMessages(['home_affairs' => 'The Home Affairs check is not set up by HQ yet.']);
        }
        $settings = $tenant->settings ?? [];
        foreach (['addons', 'caps'] as $group) {
            if (isset($data[$group])) {
                $data[$group] = array_merge((array) ($settings[$group] ?? []), (array) $data[$group]);
            }
        }
        $tenant->update(['settings' => array_merge($settings, array_intersect_key($data, array_flip(['home_affairs', 'sign_distance_km', 'addons', 'caps'])))]);
        /** @var User $actor */
        $actor = $request->user();
        $audit->record('academy.addons_changed', $tenant, null, $data, $actor);

        return response()->json(['data' => $this->state($tenant)]);
    }

    /** @return array<string, mixed> */
    private function state(Tenant $tenant): array
    {
        $s = BillingSetting::current();

        return ['home_affairs' => ['available' => $this->available(), 'on' => (bool) ($tenant->settings['home_affairs'] ?? false) && $this->available()],
            'sign_distance_km' => (int) ($tenant->settings['sign_distance_km'] ?? 50),
            // U7-6: the apply-to-exit package, this month's use against the caps, the prices and what this month costs so far
            'apply_exit' => ($tenant->settings['apply_exit'] ?? false) === true, 'usage' => $this->meter->summary($tenant),
            'prices' => ['centre' => $s->a2e_centre_cents, 'learner' => $s->a2e_learner_cents, 'home_affairs' => $s->addon_home_affairs_cents, 'sms' => $s->addon_sms_cents, 'whatsapp' => $s->addon_whatsapp_cents],
            'this_month' => ($tenant->settings['apply_exit'] ?? false) === true ? $this->billing->lines(today()) : []];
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
