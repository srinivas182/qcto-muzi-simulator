<?php

declare(strict_types=1);

namespace App\Speech;

use App\Platform\PlatformSettings;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/** Azure AI Speech, neural voices, via its REST endpoint. Only content text is ever sent. */
final class AzureSpeech implements SpeechProvider
{
    public const SETTING_KEY = 'speech.azure_key';

    public const SETTING_REGION = 'speech.azure_region';

    public function __construct(private readonly PlatformSettings $settings) {}

    public function key(): string
    {
        return $this->settings->get(self::SETTING_KEY) ?? (string) config('speech.azure.key');
    }

    public function region(): string
    {
        return $this->settings->get(self::SETTING_REGION) ?? (string) config('speech.azure.region');
    }

    public function configured(): bool
    {
        return $this->key() !== '' && $this->region() !== '';
    }

    public function speak(string $text, string $voice, string $language): string
    {
        $ssml = sprintf(
            '<speak version="1.0" xmlns="http://www.w3.org/2001/10/synthesis" xml:lang="%s"><voice name="%s">%s</voice></speak>',
            $language, $voice, htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8'),
        );
        try {
            $response = Http::withHeaders([
                'Ocp-Apim-Subscription-Key' => $this->key(),
                'Content-Type' => 'application/ssml+xml',
                'X-Microsoft-OutputFormat' => (string) config('speech.azure.format'),
                'User-Agent' => 'SimuWork',
            ])->timeout(30)->withBody($ssml, 'application/ssml+xml')
                ->post(sprintf('https://%s.tts.speech.microsoft.com/cognitiveservices/v1', $this->region()));
        } catch (ConnectionException) {
            throw new SpeechFailed('Azure Speech could not be reached.');
        }
        if (! $response->successful() || $response->body() === '') {
            throw new SpeechFailed(match ($response->status()) {
                401, 403 => 'Azure Speech refused the key: check the key and its region.',
                429 => 'Azure Speech is busy or the monthly limit is reached. Try again later.',
                default => 'Azure Speech failed (HTTP '.$response->status().').',
            });
        }

        return $response->body();
    }
}
