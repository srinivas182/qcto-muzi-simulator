<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Platform;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Platform\PlatformSettings;
use App\Speech\AzureSpeech;
use App\Speech\ReadSpeakerSpeech;
use App\Speech\Speech;
use App\Speech\SpeechFailed;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Validation\Rule;

/**
 * HQ → Settings → Voices (Sprint W2.2). Keys are write-only: stored encrypted, only their last four characters
 * come back. "Test the voice" makes a short sample clip in one language and returns it to play.
 */
final class SpeechSettingsController extends Controller
{
    public function __construct(private readonly PlatformSettings $settings, private readonly Speech $speech) {}

    public function show(AzureSpeech $azure, ReadSpeakerSpeech $readspeaker): JsonResponse
    {
        return response()->json(['data' => $this->present($azure, $readspeaker)]);
    }

    public function update(Request $request, AzureSpeech $azure, ReadSpeakerSpeech $readspeaker): JsonResponse
    {
        $data = $request->validate([
            'azure_key' => ['sometimes', 'nullable', 'string', 'min:20', 'max:200', 'regex:/^[A-Za-z0-9]+$/'],
            'azure_region' => ['sometimes', 'nullable', 'string', 'max:40', 'regex:/^[a-z0-9]+$/'],
            'readspeaker_key' => ['sometimes', 'nullable', 'string', 'min:10', 'max:200', 'regex:/^[A-Za-z0-9_\-]+$/'],
            'lexicon' => ['sometimes', 'array'],
            'lexicon.*' => ['nullable', 'string', 'max:10000'],
        ]);
        /** @var User $actor */
        $actor = $request->user();
        array_key_exists('azure_key', $data) && $this->settings->put(AzureSpeech::SETTING_KEY, $data['azure_key'], $actor);
        array_key_exists('azure_region', $data) && $this->settings->put(AzureSpeech::SETTING_REGION, $data['azure_region'], $actor);
        array_key_exists('readspeaker_key', $data) && $this->settings->put(ReadSpeakerSpeech::SETTING_KEY, $data['readspeaker_key'], $actor);
        foreach ((array) ($data['lexicon'] ?? []) as $lang => $lines) {
            in_array($lang, Speech::LANGS, true) && $this->speech->saveLexicon($lang, (string) $lines, $actor);
        }

        return response()->json(['data' => $this->present(app(AzureSpeech::class), app(ReadSpeakerSpeech::class))]);
    }

    /** A short sample in one language. Only the fixed sample sentence is sent, nothing about any learner. */
    public function test(Request $request): JsonResponse
    {
        $lang = (string) $request->validate(['lang' => ['required', Rule::in(Speech::LANGS)]])['lang'];
        try {
            return response()->json(['data' => ['ok' => true, 'url' => $this->speech->test($lang), 'message' => null]]);
        } catch (SpeechFailed $e) {
            return response()->json(['data' => ['ok' => false, 'url' => null, 'message' => $e->getMessage()]]);
        }
    }

    /** Voices for everything already published (made in the background; clips already made are reused). */
    public function makeAll(): JsonResponse
    {
        Artisan::call('speech:make');

        return response()->json(['data' => ['message' => trim(Artisan::output())]], 202);
    }

    /** @return array<string, mixed> */
    private function present(AzureSpeech $azure, ReadSpeakerSpeech $readspeaker): array
    {
        $last4 = fn (string $k) => $k !== '' ? substr($k, -4) : null;

        return [
            'azure' => ['configured' => $azure->configured(), 'last4' => $last4($azure->key()), 'region' => $azure->region(), 'saved' => $this->settings->meta(AzureSpeech::SETTING_KEY)],
            'readspeaker' => ['configured' => $readspeaker->configured(), 'last4' => $last4($readspeaker->key()), 'saved' => $this->settings->meta(ReadSpeakerSpeech::SETTING_KEY)],
            'voices' => collect(Speech::LANGS)->mapWithKeys(fn (string $l) => [$l => [
                'provider' => $this->speech->voiceFor($l)[0], 'female' => $this->speech->voiceFor($l, 'female')[1], 'male' => $this->speech->voiceFor($l, 'male')[1],
                'ready' => $this->speech->configured($l),
                'lexicon' => collect($this->speech->lexicon($l))->map(fn ($as, $say) => "{$say} = {$as}")->implode("\n"),
            ]])->all(),
            'usage' => $this->speech->usageThisMonth(),
        ];
    }
}
