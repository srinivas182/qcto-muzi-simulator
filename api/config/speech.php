<?php

declare(strict_types=1);

/**
 * Voices (Sprint W2.2). Keys live in HQ → Settings → Voices (stored encrypted); these env values are only a
 * fallback for local development. Audio is made once per sentence and voice, stored, and reused.
 */
return [
    'azure' => [
        'key' => env('AZURE_SPEECH_KEY', ''),
        'region' => env('AZURE_SPEECH_REGION', 'southafricanorth'),
        'format' => 'audio-24khz-48kbitrate-mono-mp3',
    ],
    'readspeaker' => [
        'key' => env('READSPEAKER_KEY', ''),
        'url' => env('READSPEAKER_URL', 'https://tts.readspeaker.com/a/eg/v2.0'),
        'bitrate' => 48,
    ],

    // The voice for each language, a woman's and a man's: Azure's South African neural voices, and ReadSpeaker's
    // isiXhosa voices (Azure has none). [provider, voice name, provider's language code]
    'voices' => [
        'en' => ['female' => ['azure', 'en-ZA-LeahNeural', 'en-ZA'], 'male' => ['azure', 'en-ZA-LukeNeural', 'en-ZA']],
        'af' => ['female' => ['azure', 'af-ZA-AdriNeural', 'af-ZA'], 'male' => ['azure', 'af-ZA-WillemNeural', 'af-ZA']],
        'zu' => ['female' => ['azure', 'zu-ZA-ThandoNeural', 'zu-ZA'], 'male' => ['azure', 'zu-ZA-ThembaNeural', 'zu-ZA']],
        'xh' => ['female' => ['readspeaker', 'Zoleka', 'xh_za'], 'male' => ['readspeaker', 'Vuyo', 'xh_za']],
    ],

    // Where clips are stored (the content disk, served publicly like lesson images).
    'folder' => 'speech',
    // The longest single clip: a long lesson paragraph is split before it gets here.
    'max_chars' => 1500,
];
