<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Platform;

use App\Ai\Claude;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Platform\PlatformSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * HQ → Settings → AI provider (Sprint 6.5a). The key is write-only: it is stored encrypted and only its last
 * four characters ever come back. It powers the coach, AI roleplay, Course Studio and batch drafting.
 */
final class AiSettingsController extends Controller
{
    public function __construct(private readonly PlatformSettings $settings) {}

    public function show(Claude $ai): JsonResponse
    {
        return response()->json(['data' => $this->present($ai)]);
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'key' => ['sometimes', 'nullable', 'string', 'min:20', 'max:300', 'regex:/^[A-Za-z0-9_\-]+$/'],
            'model' => ['sometimes', 'nullable', 'string', 'max:80', 'regex:/^[a-z0-9.\-]+$/'],
        ]);
        /** @var User $actor */
        $actor = $request->user();
        array_key_exists('key', $data) && $this->settings->put(Claude::SETTING_KEY, $data['key'] !== null ? trim($data['key']) : null, $actor);
        array_key_exists('model', $data) && $this->settings->put(Claude::SETTING_MODEL, $data['model'], $actor);

        return response()->json(['data' => $this->present(app(Claude::class))]);
    }

    /** A tiny request to check the key and model work. Nothing about any learner or provider is sent. */
    public function test(Claude $ai): JsonResponse
    {
        try {
            $ai->json('You check that an API connection works.', 'Return {"ok": true}.', 20);
        } catch (RuntimeException $e) {
            return response()->json(['data' => ['ok' => false, 'message' => $e->getMessage()]]);
        }

        return response()->json(['data' => ['ok' => true, 'message' => null]]);
    }

    /** @return array<string, mixed> */
    private function present(Claude $ai): array
    {
        $key = $ai->key();

        return [
            'configured' => $ai->configured(), 'source' => $ai->source(), 'last4' => $key !== '' ? substr($key, -4) : null,
            'model' => $ai->model(), 'saved' => $this->settings->meta(Claude::SETTING_KEY),
        ];
    }
}
