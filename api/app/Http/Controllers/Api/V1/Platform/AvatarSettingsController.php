<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Platform;

use App\Avatar\HeyGen;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Platform\PlatformSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** HQ settings for presenter videos (Sprint W4.1): the HeyGen key (write-only) and each presenter's look. */
final class AvatarSettingsController extends Controller
{
    public function __construct(private readonly PlatformSettings $settings) {}

    public function show(HeyGen $heygen): JsonResponse
    {
        return response()->json(['data' => $this->present($heygen)]);
    }

    public function update(Request $request, HeyGen $heygen): JsonResponse
    {
        $data = $request->validate([
            'key' => ['sometimes', 'nullable', 'string', 'min:16', 'max:300', 'regex:/^[A-Za-z0-9_\-=]+$/'],
            'thandi' => ['sometimes', 'nullable', 'string', 'max:200', 'regex:/^[A-Za-z0-9_\-]+\|[A-Za-z0-9_\-]+$/'],
            'sipho' => ['sometimes', 'nullable', 'string', 'max:200', 'regex:/^[A-Za-z0-9_\-]+\|[A-Za-z0-9_\-]+$/'],
        ]);
        /** @var User $actor */
        $actor = $request->user();
        array_key_exists('key', $data) && $this->settings->put(HeyGen::SETTING_KEY, $data['key'] !== null ? trim($data['key']) : null, $actor);
        foreach (HeyGen::PRESENTERS as $who => $setting) {
            array_key_exists($who, $data) && $this->settings->put($setting, $data[$who], $actor);
        }

        return response()->json(['data' => $this->present($heygen)]);
    }

    /** @return array<string, mixed> */
    private function present(HeyGen $heygen): array
    {
        $key = $heygen->key();

        return ['configured' => $heygen->configured(), 'last4' => $key !== '' ? substr($key, -4) : null, 'saved' => $this->settings->meta(HeyGen::SETTING_KEY),
            'presenters' => array_map(fn ($s) => $this->settings->get($s) !== null, HeyGen::PRESENTERS)];
    }
}
