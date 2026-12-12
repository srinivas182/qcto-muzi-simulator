<?php

declare(strict_types=1);

namespace App\Speech;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * J3a: speech to text for the Ask assistant, through Azure's fast transcription with the Speech key HQ already
 * saved for voices. Audio is sent once and never stored. Azure lists en-ZA, af-ZA and zu-ZA; there is no Xhosa.
 */
final class Transcriber
{
    public const LOCALES = ['en' => 'en-ZA', 'af' => 'af-ZA', 'zu' => 'zu-ZA'];

    public function __construct(private readonly AzureSpeech $azure) {}

    public function configured(): bool
    {
        return $this->azure->configured();
    }

    public static function supports(string $lang): bool
    {
        return isset(self::LOCALES[$lang]);
    }

    /** @throws SpeechFailed */
    public function text(string $audio, string $mime, string $lang): string
    {
        $locale = self::LOCALES[$lang] ?? 'en-ZA';
        $ext = str_contains($mime, 'mp4') || str_contains($mime, 'm4a') || str_contains($mime, 'aac') ? 'm4a' : (str_contains($mime, 'ogg') ? 'ogg' : (str_contains($mime, 'wav') ? 'wav' : 'webm'));
        try {
            $res = Http::withHeaders(['Ocp-Apim-Subscription-Key' => $this->azure->key()])->timeout(40)
                ->attach('audio', $audio, 'speech.'.$ext, ['Content-Type' => $mime])
                ->attach('definition', (string) json_encode(['locales' => [$locale], 'profanityFilterMode' => 'Masked']))
                ->post(sprintf('https://%s.api.cognitive.microsoft.com/speechtotext/transcriptions:transcribe?api-version=2024-11-15', $this->azure->region()));
        } catch (ConnectionException) {
            throw new SpeechFailed('The speech service could not be reached.');
        }
        if (! $res->successful()) {
            throw new SpeechFailed(match ($res->status()) {
                401, 403 => 'The speech service refused the key.',
                429 => 'The speech service is busy. Try again in a moment.',
                default => 'The speech service failed (HTTP '.$res->status().').',
            });
        }

        return trim((string) ($res->json('combinedPhrases.0.text') ?? ''));
    }
}
