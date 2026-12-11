<?php

declare(strict_types=1);

namespace App\Avatar;

use App\Platform\PlatformSettings;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * HeyGen presenter videos (Sprint W4.1). Only the lesson's intro script is ever sent: no learner data. The key and
 * the presenter look ids are HQ settings (stored encrypted, write-only). Synthesia can slot in the same way.
 */
final class HeyGen
{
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

    /** A4: start a video with a given look (an academy's own trainer presenter), not one of the stock presenters. */
    public function startLook(string $script, string $avatar, string $voice): string
    {
        $r = $this->http()->post('https://api.heygen.com/v2/video/generate', [
            'video_inputs' => [['character' => ['type' => 'avatar', 'avatar_id' => $avatar, 'avatar_style' => 'normal'], 'voice' => ['type' => 'text', 'input_text' => $script, 'voice_id' => $voice]]],
            'dimension' => ['width' => 720, 'height' => 1280],
        ]);
        $id = (string) $r->json('data.video_id');
        if (! $r->successful() || $id === '') {
            throw new RuntimeException('HeyGen did not start the video: '.mb_substr((string) $r->json('error.message', $r->status()), 0, 200));
        }

        return $id;
    }

    /**
     * A5: the presenters and English voices this key can use, for HQ's picker (photos and voice samples). Cached for
     * six hours per key; only names, ids and preview links, nothing about learners.
     *
     * @return array{avatars: list<array{id: string, name: string, gender: string, image: string|null, video: string|null}>, voices: list<array{id: string, name: string, language: string, gender: string, sample: string|null}>}
     */
    public function catalogue(): array
    {
        $key = $this->key();
        if ($key === '') {
            throw new RuntimeException('Save your HeyGen key first.');
        }

        return Cache::remember('heygen-catalogue:'.substr(hash('sha256', $key), 0, 16), now()->addHours(6), function (): array {
            $a = $this->http()->get('https://api.heygen.com/v2/avatars');
            $v = $this->http()->get('https://api.heygen.com/v2/voices');
            if (! $a->successful() || ! $v->successful()) {
                throw new RuntimeException('HeyGen did not list its presenters: '.mb_substr((string) ($a->json('error.message') ?? $v->json('error.message') ?? $a->status()), 0, 200));
            }
            $avatars = collect((array) $a->json('data.avatars', []))->filter(fn ($x) => is_array($x) && ($x['avatar_id'] ?? '') !== '')
                ->map(fn ($x) => ['id' => (string) $x['avatar_id'], 'name' => (string) ($x['avatar_name'] ?? $x['avatar_id']), 'gender' => strtolower((string) ($x['gender'] ?? '')),
                    'image' => $x['preview_image_url'] ?? null, 'video' => $x['preview_video_url'] ?? null])
                ->unique('id')->take(600)->values()->all();
            // English and multilingual voices, plus voices with no language set (a trainer's own voice copy).
            $voices = collect((array) $v->json('data.voices', []))->filter(fn ($x) => is_array($x) && ($x['voice_id'] ?? '') !== ''
                && (($l = strtolower((string) ($x['language'] ?? ''))) === '' || str_contains($l, 'english') || str_contains($l, 'multilingual')))
                ->map(fn ($x) => ['id' => (string) $x['voice_id'], 'name' => (string) ($x['name'] ?? $x['voice_id']), 'language' => (string) ($x['language'] ?? 'English'),
                    'gender' => strtolower((string) ($x['gender'] ?? '')), 'sample' => $x['preview_audio'] ?? null])
                ->unique('id')->take(400)->values()->all();

            return ['avatars' => $avatars, 'voices' => $voices];
        });
    }

    /** @return array{status: string, url: string|null} status: pending · processing · completed · failed */
    public function status(string $videoId): array
    {
        $r = $this->http()->get('https://api.heygen.com/v1/video_status.get', ['video_id' => $videoId]);

        return ['status' => (string) $r->json('data.status', 'failed'), 'url' => $r->json('data.video_url')];
    }

    private function http(): PendingRequest
    {
        try {
            return Http::withHeaders(['X-Api-Key' => $this->key(), 'Accept' => 'application/json'])->timeout(30);
        } catch (ConnectionException $e) {
            throw new RuntimeException('Could not reach HeyGen.', 0, $e);
        }
    }
}
