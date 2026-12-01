<?php

declare(strict_types=1);

namespace App\Speech;

/** A text-to-speech service: Azure for English, Afrikaans and isiZulu; ReadSpeaker for isiXhosa (W2.2). */
interface SpeechProvider
{
    public function configured(): bool;

    /**
     * MP3 bytes for the text in that voice.
     *
     * @throws SpeechFailed
     */
    public function speak(string $text, string $voice, string $language): string;
}
