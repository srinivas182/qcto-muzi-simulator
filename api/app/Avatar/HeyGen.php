<?php

declare(strict_types=1);

namespace App\Avatar;

use App\Jobs\WarmHeyGenCatalogue;
use App\Platform\PlatformSettings;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * HeyGen presenter videos (Sprint W4.1). Only the lesson's intro script is ever sent: no learner data. The key and
 * the presenter look ids are HQ settings (stored encrypted, write-only). Synthesia can slot in the same way.
 */
final class HeyGen
{
    /** P4: pages read for the quick first answer while the whole library loads in the background. */
    private const QUICK_PAGES = 6;

    /** P3: pages of public looks read for the picker (50 each): the whole library, cached for a day. */
    public const PUBLIC_PAGES = 120;

    public const SETTING_KEY = 'avatar.heygen_key';

    /** @var array<string, string> presenter => setting with its HeyGen avatar id and voice id ("avatar|voice") */
    public const PRESENTERS = ['thandi' => 'avatar.heygen_thandi', 'sipho' => 'avatar.heygen_sipho'];

    public function __construct(private readonly PlatformSettings $settings) {}

    public function key(): string
    {
        return (string) ($this->settings->get(self::SETTING_KEY) ?? config('services.heygen.key', ''));
    }

    public function configured(): bool
    {
        return $this->key() !== '';
    }

    /** @return array{0: string, 1: string} the HeyGen avatar id and voice id for a presenter */
    public function look(string $presenter): array
    {
        $v = (string) ($this->settings->get(self::PRESENTERS[$presenter] ?? self::PRESENTERS['thandi']) ?? '');
        [$avatar, $voice] = array_pad(explode('|', $v, 2), 2, '');
        if ($avatar === '' || $voice === '') {
            throw new RuntimeException("Set the {$presenter} presenter's avatar and voice ids in HQ Settings.");
        }

        return [$avatar, $voice];
    }

    /** Ask HeyGen to make a portrait video; returns its video id. */
    public function start(string $script, string $presenter): string
    {
        [$avatar, $voice] = $this->look($presenter);

        return $this->startLook($script, $avatar, $voice);
    }

    /** A6: which HeyGen engine to use: Avatar III is the cheapest; Avatar IV is more lifelike and costs more per minute. */
    public const SETTING_ENGINE = 'avatar.heygen_engine';

    public const ENGINES = ['avatar_iii', 'avatar_iv'];

    private const API = 'https://api.heygen.com/v3';

    /** Accent names for voice locales, so "South Africa" finds en-ZA voices. */
    private const REGIONS = ['ZA' => 'South Africa', 'US' => 'United States', 'GB' => 'United Kingdom', 'AU' => 'Australia', 'IN' => 'India', 'NG' => 'Nigeria',
        'KE' => 'Kenya', 'IE' => 'Ireland', 'CA' => 'Canada', 'NZ' => 'New Zealand', 'GH' => 'Ghana', 'ZW' => 'Zimbabwe'];

    public function engine(): string
    {
        $e = (string) ($this->settings->get(self::SETTING_ENGINE) ?? 'avatar_iii');

        return in_array($e, self::ENGINES, true) ? $e : 'avatar_iii';
    }

    /**
     * A4 and A6: start a video with a given look (stock presenter or an academy trainer's copy) through
     * HeyGen's v3 API; returns its video id. Uses HQ's engine where the look supports it, otherwise the look's own.
     */
    public function startLook(string $script, string $avatar, string $voice): string
    {
        $engine = $this->engineFor($avatar);
        $aspect = $this->aspectFor($avatar);
        $r = $this->http()->post(self::API.'/videos', [
            'type' => 'avatar', 'avatar_id' => $avatar, 'script' => $script, 'voice_id' => $voice, 'title' => 'Lesson intro',
            'resolution' => '720p', 'aspect_ratio' => $aspect, 'engine' => ['type' => $engine],
        ]);
        if ($r->status() === 400 && $engine !== 'avatar_iv' && str_contains(strtolower((string) $r->body()), 'engine')) {
            // The look doesn't support the cheaper engine: HeyGen refused before making anything, so ask once more.
            $r = $this->http()->post(self::API.'/videos', [
                'type' => 'avatar', 'avatar_id' => $avatar, 'script' => $script, 'voice_id' => $voice, 'title' => 'Lesson intro',
                'resolution' => '720p', 'aspect_ratio' => $aspect, 'engine' => ['type' => 'avatar_iv'],
            ]);
        }
        $id = (string) $r->json('data.video_id');
        if (! $r->successful() || $id === '') {
            throw new RuntimeException('HeyGen did not start the video: '.$this->error($r));
        }

        return $id;
    }

    /**
     * A5 and A6: the looks and English voices this key can use, for HQ's picker: HeyGen's own presenters and any
     * copies recorded in this account. Cached for a day per key; only names, ids and preview links.
     * `complete` is false while the whole library is still being read in the background (P4).
     *
     * @return array{avatars: list<array{id: string, name: string, gender: string, image: string|null, video: string|null, engines: list<string>, own: bool, group: string|null, tags: list<string>, voice: string|null}>, voices: list<array{id: string, name: string, language: string, gender: string, sample: string|null, own: bool}>, complete: bool}
     */
    public function catalogue(): array
    {
        $key = $this->key();
        if ($key === '') {
            throw new RuntimeException('Save your HeyGen key first.');
        }

        $full = Cache::get($this->cacheKey());
        if (is_array($full)) {
            return $full + ['complete' => true];
        }
        // P4: the whole library takes a minute or two to read. Without a queue worker (tests, local) read it now;
        // otherwise start the background read once and answer at once with the first pages, marked incomplete,
        // so the picker opens straight away and fills in when the full list is ready.
        if (config('queue.default') === 'sync') {
            @set_time_limit(300);

            return Cache::remember($this->cacheKey(), now()->addHours(24), fn (): array => $this->readLibrary()) + ['complete' => true];
        }
        if (Cache::add($this->cacheKey().':warming', true, now()->addMinutes(10))) {
            WarmHeyGenCatalogue::dispatch();
        }

        return Cache::remember($this->cacheKey().':quick', now()->addMinutes(10), fn (): array => $this->readLibrary(self::QUICK_PAGES)) + ['complete' => false];
    }

    /** @return array{avatars: list<array<string, mixed>>, voices: list<array<string, mixed>>} */
    private function readLibrary(int $publicPages = self::PUBLIC_PAGES): array
    {
        // P3: the whole public library (HeyGen has no name search, and pages of at most 50), with each look's
        // group (one person), tags and default voice, so HQ can find a presenter by name or tag.
        $avatars = collect($this->ownLooks())
            ->concat(collect($this->pages('/avatars/looks', ['ownership' => 'public', 'limit' => 50], $publicPages))->map(fn ($x) => $this->lookRow($x, false)))
            ->unique('id')->values()->all();
        $voices = collect($this->ownVoices())
            ->concat(collect($this->publicEnglishVoices())->map(fn ($x) => $this->voiceRow($x, false)))
            ->unique('id')->take(1000)->values()->all();

        return ['avatars' => $avatars, 'voices' => $voices];
    }

    /**
     * P6: read this account's own presenters and voices again now (a presenter just made in HeyGen) and put them at
     * the top of the cached list, without reading the whole public library again.
     *
     * @return array{avatars: list<array<string, mixed>>, voices: list<array<string, mixed>>, complete: bool}
     */
    public function refreshOwn(): array
    {
        $looks = $this->ownLooks();
        $voices = $this->ownVoices();
        foreach ([$this->cacheKey() => now()->addHours(24), $this->cacheKey().':quick' => now()->addMinutes(10)] as $key => $until) {
            $cached = Cache::get($key);
            if (! is_array($cached)) {
                continue;
            }
            $merge = fn (array $own, array $all) => collect($own)->concat(collect($all)->reject(fn ($x) => (bool) ($x['own'] ?? false)))->unique('id')->values()->all();
            Cache::put($key, ['avatars' => $merge($looks, (array) ($cached['avatars'] ?? [])), 'voices' => $merge($voices, (array) ($cached['voices'] ?? []))], $until);
        }

        return $this->catalogue();
    }

    /**
     * This account's finished presenters (trained copies, photo and prompt avatars), each with its avatar's name
     * (13 Dec 2026: a photo avatar "Thandi" showed under the name of its first look).
     *
     * @return list<array<string, mixed>>
     */
    private function ownLooks(): array
    {
        try {
            $groups = collect($this->pages('/avatars', ['ownership' => 'private', 'limit' => 50], 4))->pluck('name', 'id');
        } catch (Throwable) {
            $groups = collect(); // names are a nicety: the looks still list without them
        }

        return collect($this->pages('/avatars/looks', ['ownership' => 'private', 'limit' => 50], 8))
            ->filter(fn ($x) => in_array($x['status'] ?? 'completed', [null, 'completed'], true))
            ->map(fn ($x) => $this->lookRow($x, true) + ['group_name' => is_string($groups[$x['group_id'] ?? ''] ?? null) ? $groups[$x['group_id']] : null])->values()->all();
    }

    /** HeyGen writes gender several ways ("female", "Woman", "F"); the picker filters on female and male. */
    private static function gender(mixed $g): string
    {
        $g = strtolower(trim((string) $g));

        return match (true) {
            in_array($g, ['female', 'woman', 'women', 'f', 'girl', 'lady'], true) => 'female',
            in_array($g, ['male', 'man', 'men', 'm', 'boy', 'gentleman'], true) => 'male',
            default => '',
        };
    }

    /** @return list<array<string, mixed>> */
    private function ownVoices(): array
    {
        return collect($this->pages('/models/audio/voices', ['type' => 'private', 'limit' => 100], 2, 'voice_id'))
            ->filter(fn ($x) => strtoupper((string) ($x['status'] ?? 'ACTIVE')) === 'ACTIVE')->map(fn ($x) => $this->voiceRow($x, true))->values()->all();
    }

    /**
     * @param  array<string, mixed>  $x
     * @return array<string, mixed>
     */
    private function lookRow(array $x, bool $own): array
    {
        return [
            'id' => (string) $x['id'], 'name' => (string) ($x['name'] ?? $x['id']), 'gender' => self::gender($x['gender'] ?? null),
            'image' => $x['preview_image_url'] ?? null, 'video' => $x['preview_video_url'] ?? null,
            'engines' => array_values(array_filter((array) ($x['supported_api_engines'] ?? []), 'is_string')), 'own' => $own,
            'group' => is_string($x['group_id'] ?? null) ? $x['group_id'] : null,
            'tags' => array_values(array_filter((array) ($x['tags'] ?? []), 'is_string')),
            'voice' => is_string($x['default_voice_id'] ?? null) ? $x['default_voice_id'] : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $x
     * @return array<string, mixed>
     */
    private function voiceRow(array $x, bool $own): array
    {
        $language = (string) ($x['language'] ?? ($own ? '' : 'English'));
        // 13 Dec 2026: the accent too, so HQ can search "South Africa" (from HeyGen's accent or locale, e.g. en-ZA).
        $region = is_string($x['locale'] ?? null) && preg_match('/[-_]([A-Za-z]{2})$/', (string) $x['locale'], $m) === 1 ? (self::REGIONS[strtoupper($m[1])] ?? strtoupper($m[1])) : null;
        $accent = is_string($x['accent'] ?? null) && trim((string) $x['accent']) !== '' ? trim((string) $x['accent']) : $region;
        if ($accent !== null && ! str_contains(strtolower($language), strtolower($accent))) {
            $language = trim("{$language} ({$accent})");
        }

        return [
            'id' => (string) $x['voice_id'], 'name' => (string) ($x['name'] ?? $x['voice_id']), 'language' => $language,
            'gender' => self::gender($x['gender'] ?? null), 'sample' => $x['preview_audio_url'] ?? null, 'own' => $own,
        ];
    }

    /**
     * HeyGen's public English voices. The v3 list takes a language code ("en"), not a name; an older account may
     * not accept the filter at all, so then we list every public voice and keep the English ones ourselves.
     *
     * @return list<array<string, mixed>>
     */
    private function publicEnglishVoices(): array
    {
        try {
            return $this->pages('/models/audio/voices', ['type' => 'public', 'language' => 'en', 'limit' => 50], 20, 'voice_id');
        } catch (RuntimeException) {
            $all = $this->pages('/models/audio/voices', ['type' => 'public', 'limit' => 100], 30, 'voice_id');

            return array_values(array_filter($all, fn (array $x) => preg_match('/^(en\b|en-|english)/i', (string) ($x['language'] ?? $x['locale'] ?? '')) === 1));
        }
    }

    /** P3: read the library again now (the background job), replacing the cached copy. */
    public function refreshCatalogue(): void
    {
        if ($this->key() !== '') {
            @set_time_limit(300);
            Cache::put($this->cacheKey(), $this->readLibrary(), now()->addHours(24)); // the old list stays until the new one is ready
            Cache::forget($this->cacheKey().':warming');
        }
    }

    /**
     * V-1: what is left in the HeyGen API wallet (GET /v3/users/me → wallet). Null when HeyGen does not say.
     *
     * @return array{amount: float, currency: string}|null
     */
    public function balance(): ?array
    {
        $r = $this->http()->get(self::API.'/users/me');
        if (! $r->successful()) {
            throw new RuntimeException('Could not read the HeyGen balance: '.$this->error($r));
        }
        $amount = $r->json('data.wallet.remaining_balance');
        if (! is_numeric($amount)) {
            $credits = $r->json('data.remaining_credits') ?? $r->json('data.subscription.remaining_credits');

            return is_numeric($credits) ? ['amount' => (float) $credits, 'currency' => 'credits'] : null;
        }

        return ['amount' => (float) $amount, 'currency' => strtolower((string) ($r->json('data.wallet.currency') ?? 'usd'))];
    }

    /**
     * V-1d: a look's type (studio_avatar, digital_twin, photo_avatar) and the engines the API can use with it, read
     * from HeyGen (GET /v3/avatars/looks/{id}) and kept for a day. Prices depend on both.
     *
     * @return array{type: string, engines: list<string>}
     */
    public function lookInfo(string $avatar): array
    {
        return Cache::remember('heygen-look:'.substr(hash('sha256', $this->key()), 0, 12).':'.$avatar, now()->addDay(), function () use ($avatar): array {
            $r = $this->http()->get(self::API.'/avatars/looks/'.rawurlencode($avatar));
            if (! $r->successful()) {
                return ['type' => 'unknown', 'engines' => []];
            }
            $d = (array) ($r->json('data') ?? []);

            return ['type' => is_string($d['avatar_type'] ?? null) ? $d['avatar_type'] : 'unknown',
                'engines' => array_values(array_filter((array) ($d['supported_api_engines'] ?? []), 'is_string'))];
        });
    }

    /** V-1d: the engine a classroom video's presenter scenes use: HQ's choice when the look supports it (Avatar III is the cheapest). */
    public function classroomEngine(string $avatar): string
    {
        $engines = $this->lookInfo($avatar)['engines'];
        $want = $this->engine();
        if ($engines === [] || in_array($want, $engines, true)) {
            return $want;
        }
        foreach (['avatar_iii', 'avatar_iv', 'avatar_v'] as $e) {
            if (in_array($e, $engines, true)) {
                return $e;
            }
        }

        return 'avatar_iv';
    }

    /** V-1: uploads a slide (PNG) to HeyGen's assets; returns its asset id. */
    public function uploadImage(string $png, string $name): string
    {
        return $this->uploadAsset($png, $name, 'image/png');
    }

    /** V-3: uploads a file (a slide image, or a slide clip as MP4, up to 50 MB) to HeyGen's assets; returns its asset id. */
    public function uploadAsset(string $bytes, string $name, string $mime): string
    {
        $r = $this->http()->timeout(120)->attach('file', $bytes, $name, ['Content-Type' => $mime])->post(self::API.'/assets');
        $id = (string) $r->json('data.asset_id');
        if (! $r->successful() || $id === '') {
            throw new RuntimeException('HeyGen did not take the slide: '.$this->error($r));
        }

        return $id;
    }

    /**
     * V-1: one classroom video from scenes (HeyGen "studio" video): presenter scenes are the avatar on camera,
     * slide scenes are the slide with the presenter's voice. Returns the video id.
     *
     * @param  list<array<string, mixed>>  $scenes  HeyGen scene objects
     */
    public function startStudio(array $scenes, string $title): string
    {
        $r = $this->http()->timeout(60)->post(self::API.'/videos', [
            'type' => 'studio', 'title' => mb_substr($title, 0, 120), 'aspect_ratio' => '16:9', 'resolution' => '720p',
            'caption' => ['file_format' => 'srt'], 'scenes' => $scenes,
        ]);
        $id = (string) $r->json('data.video_id');
        if (! $r->successful() || $id === '') {
            $msg = $this->error($r);
            throw new RuntimeException(str_contains(strtolower($msg), 'balance') || str_contains(strtolower($msg), 'insufficient') || $r->status() === 402
                ? 'Your HeyGen balance is not sufficient for this video. Top up in HeyGen, then try again.'
                : 'HeyGen did not start the video: '.$msg);
        }

        return $id;
    }

    /** @return array{status: string, url: mixed, duration: mixed, subtitles: mixed, error: mixed} status: pending · processing · completed · failed */
    public function status(string $videoId): array
    {
        $r = $this->http()->get(self::API.'/videos/'.rawurlencode($videoId));
        if ($r->status() === 404) {
            return ['status' => 'failed', 'url' => null, 'duration' => null, 'subtitles' => null, 'error' => null];
        }

        return ['status' => (string) $r->json('data.status', 'processing'), 'url' => $r->json('data.video_url'), 'duration' => $r->json('data.duration'),
            'subtitles' => $r->json('data.subtitle_url') ?? $r->json('data.caption_url'),
            'error' => $r->json('data.failure_message') ?? $r->json('data.error.message')];
    }

    /**
     * Pages through one of HeyGen's v3 lists (cursor in next_token).
     *
     * @param  array<string, mixed>  $query
     * @return list<array<string, mixed>>
     */
    private function pages(string $path, array $query, int $max, string $idField = 'id'): array
    {
        $out = [];
        for ($page = 0; $page < $max; $page++) {
            $r = $this->http()->get(self::API.$path, $query);
            if (! $r->successful()) {
                throw new RuntimeException('HeyGen did not list its presenters: '.$this->error($r));
            }
            foreach ((array) $r->json('data', []) as $x) {
                if (is_array($x) && ($x[$idField] ?? '') !== '') {
                    $out[] = $x;
                }
            }
            $next = $r->json('next_token');
            if (! $r->json('has_more') || ! is_string($next) || $next === '') {
                break;
            }
            $query['token'] = $next;
        }

        return $out;
    }

    /**
     * 13 Dec 2026: the video takes the shape of the look's own picture. A landscape photo (Thandi in the computer lab)
     * in a portrait video came out small with white bands above and below. Portrait only for a portrait look (a
     * trainer filmed on a phone); landscape (16:9) otherwise, which fills the lesson's width on phones and laptops.
     */
    private function aspectFor(string $avatar): string
    {
        $cached = Cache::get($this->cacheKey());
        $look = is_array($cached) ? collect((array) ($cached['avatars'] ?? []))->firstWhere('id', $avatar) : null;
        $image = is_array($look) && is_string($look['image'] ?? null) ? (string) $look['image'] : null;
        if ($image === null || ! str_starts_with($image, 'https://')) {
            return '16:9';
        }

        return Cache::remember('heygen-aspect:'.hash('sha256', $image), now()->addDays(30), function () use ($image): string {
            try {
                $size = @getimagesizefromstring((string) Http::timeout(10)->get($image)->body());
            } catch (Throwable) {
                $size = false;
            }

            return is_array($size) && $size[1] > $size[0] ? '9:16' : '16:9';
        });
    }

    /** HQ's engine if this look supports it (as far as the cached list says), else the look's first supported one. */
    private function engineFor(string $avatar): string
    {
        $want = $this->engine();
        $cached = Cache::get($this->cacheKey());
        $look = is_array($cached) ? collect((array) ($cached['avatars'] ?? []))->firstWhere('id', $avatar) : null;
        $engines = is_array($look) ? (array) ($look['engines'] ?? []) : [];
        if ($engines === [] || in_array($want, $engines, true)) {
            return $want;
        }
        foreach (['avatar_iii', 'avatar_iv', 'avatar_v'] as $e) {
            if (in_array($e, $engines, true)) {
                return $e;
            }
        }

        return $want;
    }

    private function cacheKey(): string
    {
        return 'heygen-catalogue-v6:'.substr(hash('sha256', $this->key()), 0, 16);
    }

    private function error(Response $r): string
    {
        return mb_substr((string) ($r->json('error.message') ?? $r->json('message') ?? $r->json('error') ?? $r->status()), 0, 200);
    }

    private function http(): PendingRequest
    {
        try {
            return Http::withHeaders(['x-api-key' => $this->key(), 'Accept' => 'application/json'])->timeout(30);
        } catch (ConnectionException $e) {
            throw new RuntimeException('Could not reach HeyGen.', 0, $e);
        }
    }
}
