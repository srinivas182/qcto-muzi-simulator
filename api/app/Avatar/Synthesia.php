<?php

declare(strict_types=1);

namespace App\Avatar;

use App\Platform\PlatformSettings;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Synthesia presenter videos (Sprint A2), the second provider beside HeyGen. Only the lesson's intro script is sent:
 * no learner data. The key and each presenter's avatar are HQ settings (encrypted, write-only key).
 *
 * API: POST https://api.synthesia.io/v2/videos (header "Authorization: <key>"), then GET /v2/videos/{id} until
 * status "complete", when "download" holds a time-limited link to the MP4.
 */
final class Synthesia
{
    public const SETTING_KEY = 'avatar.synthesia_key';

    /** @var array<string, string> presenter => setting with its Synthesia avatar id and, optionally, background ("avatar|background") */
    public const PRESENTERS = ['thandi' => 'avatar.synthesia_thandi', 'sipho' => 'avatar.synthesia_sipho'];

    public function __construct(private readonly PlatformSettings $settings) {}

    public function key(): string
    {
        return (string) ($this->settings->get(self::SETTING_KEY) ?? config('services.synthesia.key', ''));
    }

    public function configured(): bool
    {
        return $this->key() !== '';
    }

    /** @return array{0: string, 1: string} the avatar id and background for a presenter */
    public function look(string $presenter): array
    {
        $v = (string) ($this->settings->get(self::PRESENTERS[$presenter] ?? self::PRESENTERS['thandi']) ?? '');
        [$avatar, $background] = array_pad(explode('|', $v, 2), 2, '');
        if ($avatar === '') {
            throw new RuntimeException("Set the {$presenter} presenter's Synthesia avatar id in HQ Settings.");
        }

        return [$avatar, $background !== '' ? $background : 'off_white'];
    }

    /** Ask Synthesia to make a portrait video; returns its video id. */
    public function start(string $script, string $presenter): string
    {
        [$avatar, $background] = $this->look($presenter);

        return $this->startLook($script, $avatar, $background);
    }

    /** A4: start a video with a given look (an academy's own trainer presenter), not one of the stock presenters. */
    public function startLook(string $script, string $avatar, string $background): string
    {
        $r = $this->http()->post('https://api.synthesia.io/v2/videos', [
            'title' => 'Lesson intro',
            'visibility' => 'private',
            'aspectRatio' => '9:16',
            'test' => false,
            'input' => [['scriptText' => $script, 'avatar' => $avatar, 'background' => $background]],
        ]);
        $id = (string) $r->json('id');
        if (! $r->successful() || $id === '') {
            throw new RuntimeException('Synthesia did not start the video: '.mb_substr((string) ($r->json('context') ?? $r->json('message') ?? $r->status()), 0, 200));
        }

        return $id;
    }

    /** @return array{status: string, url: string|null} status: pending · processing · completed · failed */
    public function status(string $videoId): array
    {
        $r = $this->http()->get("https://api.synthesia.io/v2/videos/{$videoId}");
        if ($r->status() === 404) {
            return ['status' => 'failed', 'url' => null]; // rejected videos are not returned
        }
        $s = (string) $r->json('status', 'in_progress');
        $url = $r->json('download');

        return [
            'status' => match (true) {
                $s === 'complete' && is_string($url) && $url !== '' => 'completed',
                in_array($s, ['rejected', 'failed', 'error'], true) => 'failed',
                default => 'processing', // in_progress also covers "rendered, awaiting moderation"
            },
            'url' => is_string($url) ? $url : null,
        ];
    }

    private function http(): PendingRequest
    {
        return Http::withHeaders(['Authorization' => $this->key(), 'Accept' => 'application/json'])->timeout(30);
    }
}
