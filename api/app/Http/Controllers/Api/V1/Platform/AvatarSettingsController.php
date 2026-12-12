<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Platform;

use App\Avatar\AvatarVideos;
use App\Avatar\HeyGen;
use App\Avatar\Synthesia;
use App\Http\Controllers\Controller;
use App\Jobs\WarmHeyGenCatalogue;
use App\Models\User;
use App\Platform\PlatformSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * HQ settings for presenter videos (Sprint W4.1; Synthesia added in A2): which service makes them, each service's key
 * (write-only) and each presenter's look at that service.
 */
final class AvatarSettingsController extends Controller
{
    private const ID = '[A-Za-z0-9_\-.]+';

    public function __construct(private readonly PlatformSettings $settings, private readonly HeyGen $heygen, private readonly Synthesia $synthesia, private readonly AvatarVideos $videos) {}

    public function show(): JsonResponse
    {
        return response()->json(['data' => $this->present()]);
    }

    /** A5: HeyGen's presenters and voices for the picker, using the saved key. */
    public function catalogue(): JsonResponse
    {
        try {
            return response()->json(['data' => $this->heygen->catalogue()]);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    /** P6: a presenter just made in HeyGen shows at once, without waiting for the daily read. */
    public function refreshOwn(): JsonResponse
    {
        try {
            return response()->json(['data' => $this->heygen->refreshOwn()]);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function update(Request $request): JsonResponse
    {
        $id = self::ID;
        $data = $request->validate([
            'provider' => ['sometimes', 'nullable', Rule::in(AvatarVideos::PROVIDERS)],
            'key' => ['sometimes', 'nullable', 'string', 'min:16', 'max:300', 'regex:/^[A-Za-z0-9_\-=]+$/'],
            'thandi' => ['sometimes', 'nullable', 'string', 'max:200', "regex:/^{$id}\\|{$id}$/"],
            'sipho' => ['sometimes', 'nullable', 'string', 'max:200', "regex:/^{$id}\\|{$id}$/"],
            'heygen_engine' => ['sometimes', Rule::in(HeyGen::ENGINES)], // A6: Avatar III (cheapest) or Avatar IV (more lifelike)
            'synthesia_key' => ['sometimes', 'nullable', 'string', 'min:16', 'max:300', 'regex:/^[A-Za-z0-9_\-=]+$/'],
            'synthesia_thandi' => ['sometimes', 'nullable', 'string', 'max:200', "regex:/^{$id}(\\|{$id})?$/"],
            'synthesia_sipho' => ['sometimes', 'nullable', 'string', 'max:200', "regex:/^{$id}(\\|{$id})?$/"],
        ]);
        /** @var User $actor */
        $actor = $request->user();
        array_key_exists('provider', $data) && $this->settings->put(AvatarVideos::SETTING_PROVIDER, $data['provider'], $actor);
        array_key_exists('key', $data) && $this->settings->put(HeyGen::SETTING_KEY, $data['key'] !== null ? trim($data['key']) : null, $actor);
        // P3: the picker's list is ready by the time HQ opens it (only with a real queue: on "sync" it would hold up saving).
        ($data['key'] ?? null) !== null && config('queue.default') !== 'sync' && WarmHeyGenCatalogue::dispatch();
        array_key_exists('synthesia_key', $data) && $this->settings->put(Synthesia::SETTING_KEY, $data['synthesia_key'] !== null ? trim($data['synthesia_key']) : null, $actor);
        array_key_exists('heygen_engine', $data) && $this->settings->put(HeyGen::SETTING_ENGINE, $data['heygen_engine'], $actor);
        foreach (HeyGen::PRESENTERS as $who => $setting) {
            array_key_exists($who, $data) && $this->settings->put($setting, $data[$who], $actor);
        }
        foreach (Synthesia::PRESENTERS as $who => $setting) {
            array_key_exists("synthesia_{$who}", $data) && $this->settings->put($setting, $data["synthesia_{$who}"], $actor);
        }

        return response()->json(['data' => $this->present()]);
    }

    /** @return array<string, mixed> */
    private function present(): array
    {
        $key = $this->heygen->key();
        $skey = $this->synthesia->key();

        return [
            // The HeyGen fields keep their original names, so older screens still work.
            'configured' => $this->heygen->configured(), 'last4' => $key !== '' ? substr($key, -4) : null, 'saved' => $this->settings->meta(HeyGen::SETTING_KEY),
            'presenters' => array_map(fn ($s) => $this->settings->get($s) !== null, HeyGen::PRESENTERS),
            // A5: the chosen HeyGen ids (not secret), so the picker can show who is chosen.
            'looks' => array_map(fn ($s) => $this->settings->get($s), HeyGen::PRESENTERS),
            'engine' => $this->heygen->engine(),
            'provider' => $this->videos->provider(), 'ready' => $this->videos->configured(),
            'synthesia' => [
                'configured' => $this->synthesia->configured(), 'last4' => $skey !== '' ? substr($skey, -4) : null, 'saved' => $this->settings->meta(Synthesia::SETTING_KEY),
                'presenters' => array_map(fn ($s) => $this->settings->get($s) !== null, Synthesia::PRESENTERS),
            ],
        ];
    }
}
