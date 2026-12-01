<?php

declare(strict_types=1);

namespace App\Speech;

use App\Platform\PlatformSettings;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/** ReadSpeaker speechCloud API, for isiXhosa. Only content text is ever sent. */
final class ReadSpeakerSpeech implements SpeechProvider
{
    public const SETTING_KEY = 'speech.readspeaker_key';

    public function __construct(private readonly PlatformSettings $settings) {}

    public function key(): string
    {
        return $this->settings->get(self::SETTING_KEY) ?? (string) config('speech.readspeaker.key');
    }

    public function configured(): bool
    {
        return $this->key() !== '';
    }

    public function speak(string $text, string $voice, string $language): string
    {
        try {
            $response = Http::asForm()->timeout(30)->post((string) config('speech.readspeaker.url'), [
                'key' => $this->key(), 'voice' => $voice, 'lang' => $language,
                'audioformat' => 'mp3', 'audiobitrate' => (int) config('speech.readspeaker.bitrate'), 'text' => $text,
            ]);
        } catch (ConnectionException) {
            throw new SpeechFailed('ReadSpeaker could not be reached.');
        }
        // A refused request comes back as text, not audio.
        if (! $response->successful() || ! str_contains((string) $response->header('Content-Type'), 'audio')) {
            throw new SpeechFailed(match ($response->status()) {
                401, 403 => 'ReadSpeaker refused the key.',
                default => 'ReadSpeaker failed (HTTP '.$response->status().').',
            });
        }

        return $response->body();
    }
}
