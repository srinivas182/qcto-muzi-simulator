<?php

declare(strict_types=1);

namespace App\Speech;

use App\Models\User;
use App\Platform\PlatformSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Voice clips (Sprint W2.2): a natural South African voice for a sentence, in English, Afrikaans, isiZulu or
 * isiXhosa. Each clip is made once (per text, voice and pronunciation list), stored on the content disk and
 * reused by every learner, so the cost does not grow with learners. Without a key, or if a service fails, there
 * is no clip and the app reads with the device's own voice instead.
 */
final class Speech
{
    public const LANGS = ['en', 'af', 'zu', 'xh'];

    public function __construct(
        private readonly AzureSpeech $azure,
        private readonly ReadSpeakerSpeech $readspeaker,
        private readonly PlatformSettings $settings,
    ) {}

    /** @return array{0: string, 1: string, 2: string} provider, voice, provider's language code */
    public function voiceFor(string $lang, string $gender = 'female'): array
    {
        /** @var array{0: string, 1: string, 2: string} $v */
        $v = config("speech.voices.{$lang}.{$gender}") ?? config("speech.voices.{$lang}.female") ?? config('speech.voices.en.female');

        return $v;
    }

    public function provider(string $name): SpeechProvider
    {
        return $name === 'readspeaker' ? $this->readspeaker : $this->azure;
    }

    public function configured(string $lang): bool
    {
        return in_array($lang, self::LANGS, true) && $this->provider($this->voiceFor($lang)[0])->configured();
    }

    /** The public URL of the clip for this text, making it if needed; null when there is no voice for it. */
    public function clip(string $text, string $lang, string $gender = 'female'): ?string
    {
        $path = $this->clipPath($text, $lang, $gender, make: true);

        return $path === null ? null : $this->url($path);
    }

    /** The URL of a clip that was already made, without making one (for serving content to learners). */
    public function existing(string $text, string $lang, string $gender = 'female'): ?string
    {
        $path = $this->clipPath($text, $lang, $gender, make: false);

        return $path === null ? null : $this->url($path);
    }

    /**
     * The clips already made for many sentences at once, in one query (for serving a whole simulator to a learner).
     *
     * @param  array<string, array{text: string, lang: string, gender: string}>  $wanted  any keys
     * @return array<string, string|null> the same keys, a URL or null
     */
    public function existingMany(array $wanted): array
    {
        $hashes = [];
        foreach ($wanted as $k => $w) {
            $text = trim(preg_replace('/\s+/u', ' ', $w['text']) ?? '');
            if ($text !== '' && in_array($w['lang'], self::LANGS, true)) {
                [$provider, $voice] = $this->voiceFor($w['lang'], $w['gender']);
                $hashes[$k] = hash('sha256', implode('|', [$provider, $voice, $this->pronounce($text, $w['lang'])]));
            }
        }
        $paths = $hashes === [] ? [] : DB::table('speech_clips')->whereIn('hash', array_values(array_unique($hashes)))->pluck('path', 'hash')->all();

        return array_map(fn ($k) => isset($hashes[$k], $paths[$hashes[$k]]) ? $this->url((string) $paths[$hashes[$k]]) : null, array_combine(array_keys($wanted), array_keys($wanted)));
    }

    /**
     * Makes the clip for HQ's "Test the voice" button, reporting why when it cannot.
     *
     * @throws SpeechFailed
     */
    public function test(string $lang): string
    {
        [$provider] = $this->voiceFor($lang);
        if (! $this->provider($provider)->configured()) {
            throw new SpeechFailed($provider === 'readspeaker' ? 'No ReadSpeaker key saved yet.' : 'No Azure Speech key saved yet.');
        }
        $sample = ['en' => 'Hello, welcome to the workshop.', 'af' => 'Hallo, welkom in die werkswinkel.', 'zu' => 'Sawubona, wamukelekile emsebenzini.', 'xh' => 'Molo, wamkelekile emsebenzini.'][$lang] ?? 'Hello.';
        $path = $this->clipPath($sample, $lang, 'female', make: true, throw: true);

        return $this->url((string) $path);
    }

    /**
     * A clip's URL. On our own server it is a path ("/storage/speech/…"), so it is same-site on every provider's
     * address: the browser can then route it through the phone-line filter. Elsewhere (cloud storage), as given.
     */
    private function url(string $path): string
    {
        $url = Storage::disk((string) config('content.disk'))->url($path);
        $own = rtrim((string) config('app.url'), '/');

        return $own !== '' && str_starts_with($url, $own.'/') ? substr($url, strlen($own)) : $url;
    }

    private function clipPath(string $text, string $lang, string $gender, bool $make, bool $throw = false): ?string
    {
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');
        if ($text === '' || ! in_array($lang, self::LANGS, true) || mb_strlen($text) > (int) config('speech.max_chars')) {
            return null;
        }
        [$provider, $voice, $code] = $this->voiceFor($lang, $gender);
        $spoken = $this->pronounce($text, $lang);
        $hash = hash('sha256', implode('|', [$provider, $voice, $spoken]));
        $path = config('speech.folder')."/{$lang}/".substr($hash, 0, 2)."/{$hash}.mp3";
        if (DB::table('speech_clips')->where('hash', $hash)->exists()) {
            return $path;
        }
        if (! $make || ! $this->provider($provider)->configured()) {
            return null;
        }
        try {
            $mp3 = $this->provider($provider)->speak($spoken, $voice, $code);
        } catch (SpeechFailed $e) {
            if ($throw) {
                throw $e;
            }
            Log::warning('speech.failed', ['provider' => $provider, 'lang' => $lang, 'reason' => $e->getMessage()]);

            return null;
        }
        Storage::disk((string) config('content.disk'))->put($path, $mp3, ['visibility' => 'public']);
        DB::table('speech_clips')->insertOrIgnore([
            'hash' => $hash, 'lang' => $lang, 'provider' => $provider, 'voice' => $voice,
            'chars' => mb_strlen($spoken), 'bytes' => strlen($mp3), 'path' => $path, 'created_at' => now(),
        ]);

        return $path;
    }

    /** The pronunciation list: "say this as that", whole words only, so "Nomsa" can be spelt the way it sounds. */
    public function pronounce(string $text, string $lang): string
    {
        foreach ($this->lexicon($lang) as $say => $as) {
            $text = (string) preg_replace('/(?<![\p{L}\p{N}])'.preg_quote($say, '/').'(?![\p{L}\p{N}])/u', $as, $text);
        }

        return $text;
    }

    /** @return array<string, string> */
    public function lexicon(string $lang): array
    {
        $raw = $this->settings->get("speech.lexicon.{$lang}");
        $list = is_string($raw) ? json_decode($raw, true) : null;

        return is_array($list) ? array_filter($list, fn ($v, $k) => is_string($k) && is_string($v), ARRAY_FILTER_USE_BOTH) : [];
    }

    /**
     * Saves a pronunciation list from lines like "IMEI = I M E I". Changing it makes new clips for the words in it.
     *
     * @return array<string, string>
     */
    public function saveLexicon(string $lang, string $lines, User $actor): array
    {
        $list = [];
        foreach (preg_split('/\R/u', $lines) ?: [] as $line) {
            [$say, $as] = array_map('trim', explode('=', $line, 2) + [1 => '']);
            if ($say !== '' && $as !== '' && mb_strlen($say) <= 60 && mb_strlen($as) <= 120) {
                $list[$say] = $as;
            }
        }
        $list = array_slice($list, 0, 200, true);
        $this->settings->put("speech.lexicon.{$lang}", $list === [] ? null : (string) json_encode($list, JSON_UNESCAPED_UNICODE), $actor);

        return $list;
    }

    /** @return array<string, array{chars: int, clips: int}> characters and clips made this month, per provider */
    public function usageThisMonth(): array
    {
        $out = ['azure' => ['chars' => 0, 'clips' => 0], 'readspeaker' => ['chars' => 0, 'clips' => 0]];
        foreach (DB::table('speech_clips')->where('created_at', '>=', now()->startOfMonth())->groupBy('provider')
            ->selectRaw('provider, sum(chars) as chars, count(*) as clips')->get() as $row) {
            $out[(string) $row->provider] = ['chars' => (int) $row->chars, 'clips' => (int) $row->clips];
        }

        return $out;
    }
}
