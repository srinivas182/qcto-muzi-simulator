<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Platform;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Platform\PlatformSettings;
use App\Video\SlidePictures;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * V-3: HQ → Settings → Pictures for classroom videos. A Pixabay key (free stock photos; Pexels for an existing key) and, for slides stock has no
 * photo for, an OpenAI key (AI pictures, about two US cents each). Keys are write-only: stored encrypted, and only
 * their last four characters come back.
 */
final class PictureSettingsController extends Controller
{
    public function __construct(private readonly PlatformSettings $settings, private readonly SlidePictures $pictures) {}

    public function show(): JsonResponse
    {
        return response()->json(['data' => $this->present()]);
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'pixabay_key' => ['sometimes', 'nullable', 'string', 'min:20', 'max:200', 'regex:/^[A-Za-z0-9_\-]+$/'],
            'pexels_key' => ['sometimes', 'nullable', 'string', 'min:20', 'max:200', 'regex:/^[A-Za-z0-9_\-]+$/'],
            'openai_key' => ['sometimes', 'nullable', 'string', 'min:20', 'max:300', 'regex:/^[A-Za-z0-9_\-]+$/'],
        ]);
        /** @var User $actor */
        $actor = $request->user();
        array_key_exists('pixabay_key', $data) && $this->settings->put(SlidePictures::SETTING_PIXABAY, $data['pixabay_key'], $actor);
        array_key_exists('pexels_key', $data) && $this->settings->put(SlidePictures::SETTING_PEXELS, $data['pexels_key'], $actor);
        array_key_exists('openai_key', $data) && $this->settings->put(SlidePictures::SETTING_OPENAI, $data['openai_key'], $actor);

        return response()->json(['data' => $this->present()]);
    }

    /** @return array<string, mixed> */
    private function present(): array
    {
        $last4 = fn (string $k) => $k === '' ? null : substr($k, -4);

        return ['pixabay' => $last4($this->pictures->pixabayKey()), 'pexels' => $last4($this->pictures->pexelsKey()), 'openai' => $last4($this->pictures->openAiKey()), 'configured' => $this->pictures->configured()];
    }
}
