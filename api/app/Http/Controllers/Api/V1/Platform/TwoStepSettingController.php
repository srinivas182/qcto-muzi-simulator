<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Platform;

use App\Http\Controllers\Controller;
use App\Identity\TwoStepAdmin;
use App\Identity\TwoStepPolicy;
use App\Models\User;
use App\Platform\PlatformSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * SEC-1d: HQ → Settings → Two-step sign-in. The go-live switch "Require two-step sign-in for everyone", with counts of
 * who has set it up (counts only across academies, POPIA). Turning it on starts the 7-day grace period.
 */
final class TwoStepSettingController extends Controller
{
    public function __construct(private readonly PlatformSettings $settings, private readonly TwoStepPolicy $policy, private readonly TwoStepAdmin $admin) {}

    public function show(): JsonResponse
    {
        return response()->json(['data' => $this->present()]);
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate(['on' => ['required', 'boolean']]);
        /** @var User $actor */
        $actor = $request->user();
        // Whoever turns it on must already have it, or they would shut themselves out of this page.
        if ($data['on'] && ! $this->policy->isSetUp($actor)) {
            throw ValidationException::withMessages(['on' => 'Set up your own two-step sign-in first (a passkey or an authenticator app on My account).']);
        }
        // Turning it on again keeps the first date, so nobody gets a fresh grace period by accident.
        $value = $data['on'] ? ($this->policy->requiredSince()?->toIso8601String() ?? now()->toIso8601String()) : null;
        $this->settings->put(TwoStepPolicy::SETTING, $value, $actor);
        $this->settings->forget();

        return response()->json(['data' => $this->present()]);
    }

    /** @return array<string, mixed> */
    private function present(): array
    {
        $since = $this->policy->requiredSince();

        return [
            'on' => $since !== null,
            'since' => $since?->toIso8601String(),
            'grace_ends' => $since?->copy()->addDays(TwoStepPolicy::GRACE_DAYS)->toIso8601String(),
            'grace_days' => TwoStepPolicy::GRACE_DAYS,
            'everyone' => $this->admin->counts(),
            'hq' => $this->admin->counts(true),
            'changed' => $this->settings->meta(TwoStepPolicy::SETTING),
        ];
    }
}
