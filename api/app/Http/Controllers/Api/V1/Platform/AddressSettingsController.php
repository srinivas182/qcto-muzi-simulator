<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Platform;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Platform\AddressLookup;
use App\Platform\PlatformSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * HQ → Integrations → Address lookup (20 Dec 2026): the free OpenStreetMap lookup (Photon) on or off, and optional
 * Geoapify and LocationIQ keys (free tiers). Keys are write-only: stored encrypted, only their last four characters come back.
 */
final class AddressSettingsController extends Controller
{
    public function __construct(private readonly PlatformSettings $settings, private readonly AddressLookup $lookup) {}

    public function show(): JsonResponse
    {
        return response()->json(['data' => $this->present()]);
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'photon' => ['sometimes', 'boolean'],
            'geoapify_key' => ['sometimes', 'nullable', 'string', 'min:16', 'max:200', 'regex:/^[A-Za-z0-9_\-.]+$/'],
            'locationiq_key' => ['sometimes', 'nullable', 'string', 'min:16', 'max:200', 'regex:/^[A-Za-z0-9_\-.]+$/'],
        ]);
        /** @var User $actor */
        $actor = $request->user();
        array_key_exists('photon', $data) && $this->settings->put(AddressLookup::SETTING_PHOTON, $data['photon'] ? null : '1', $actor);
        array_key_exists('geoapify_key', $data) && $this->settings->put(AddressLookup::SETTING_GEOAPIFY, $data['geoapify_key'], $actor);
        array_key_exists('locationiq_key', $data) && $this->settings->put(AddressLookup::SETTING_LOCATIONIQ, $data['locationiq_key'], $actor);

        return response()->json(['data' => $this->present()]);
    }

    /** @return array<string, mixed> */
    private function present(): array
    {
        $last4 = fn (?string $k) => $k === null || $k === '' ? null : substr($k, -4);

        return ['photon' => $this->settings->get(AddressLookup::SETTING_PHOTON) !== '1', 'geoapify' => $last4($this->settings->get(AddressLookup::SETTING_GEOAPIFY)),
            'locationiq' => $last4($this->settings->get(AddressLookup::SETTING_LOCATIONIQ)), 'providers' => $this->lookup->providers()];
    }
}
