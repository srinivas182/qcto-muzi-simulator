<?php

declare(strict_types=1);

namespace App\Video;

use App\Avatar\HeyGen;
use App\Platform\PlatformSettings;
use Throwable;

/**
 * V-1: classroom videos made by HeyGen. Before HQ confirms, the estimate shows how long the video will be (presenter
 * minutes and narrated-slide minutes), what it should cost at HeyGen's rates, and HeyGen's live balance; a video is
 * not started when the balance is not enough. After a video is made, its real cost (the change in the balance) is
 * kept with the lesson, so HQ can compare.
 *
 * Rates (US dollars per second) are HQ settings with HeyGen's published API prices as the defaults: the presenter
 * on camera at Avatar IV ($0.10/s) and the presenter's voice over a slide at the narrated-scene rate ($0.0333/s,
 * charged like a prompt video, which is the higher of HeyGen's narration prices, so the estimate is on the safe side).
 */
final class ClassroomVideos
{
    public const SETTING_PRESENTER_RATE = 'classroom.rate_presenter';

    public const SETTING_SLIDE_RATE = 'classroom.rate_slide';

    public const PRESENTER_RATE = 0.10;

    public const SLIDE_RATE = 0.0333;

    /** Plain, unhurried teaching voice: about 2.3 words a second (138 a minute). */
    public const WORDS_PER_SECOND = 2.3;

    /** A margin on top of the estimate before a video is started, so a long read does not run the wallet dry. */
    public const MARGIN = 1.1;

    public function __construct(private readonly HeyGen $heygen, private readonly PlatformSettings $settings) {}

    /**
     * @param  list<array{kind: string, say: string}>  $scenes
     * @return array{seconds: int, presenter_seconds: int, slide_seconds: int, cost: float, rates: array{presenter: float, slide: float}}
     */
    public function estimate(array $scenes): array
    {
        $presenter = 0.0;
        $slide = 0.0;
        foreach ($scenes as $s) {
            $sec = str_word_count($s['say']) / self::WORDS_PER_SECOND + 1.0; // a breath between scenes
            $s['kind'] === 'presenter' ? $presenter += $sec : $slide += $sec;
        }
        $rates = ['presenter' => $this->rate(self::SETTING_PRESENTER_RATE, self::PRESENTER_RATE), 'slide' => $this->rate(self::SETTING_SLIDE_RATE, self::SLIDE_RATE)];

        return ['seconds' => (int) round($presenter + $slide), 'presenter_seconds' => (int) round($presenter), 'slide_seconds' => (int) round($slide),
            'cost' => round($presenter * $rates['presenter'] + $slide * $rates['slide'], 2), 'rates' => $rates];
    }

    /**
     * The estimate plus HeyGen's live balance, and whether the video can start.
     *
     * @param  list<array{kind: string, say: string}>  $scenes
     * @return array<string, mixed>
     */
    public function check(array $scenes): array
    {
        $e = $this->estimate($scenes);
        if (! $this->heygen->configured()) {
            return $e + ['configured' => false, 'balance' => null, 'enough' => false, 'message' => 'Add the HeyGen key in HQ Settings first.'];
        }
        try {
            $balance = $this->heygen->balance();
        } catch (Throwable $x) {
            return $e + ['configured' => true, 'balance' => null, 'enough' => false, 'message' => $x->getMessage()];
        }
        if ($balance === null || $balance['currency'] !== 'usd') {
            // Not a dollar wallet (a web plan's credits): we cannot compare, so HeyGen decides when the video starts.
            return $e + ['configured' => true, 'balance' => $balance, 'enough' => true, 'message' => null];
        }
        $enough = $balance['amount'] >= $e['cost'] * self::MARGIN;

        return $e + ['configured' => true, 'balance' => $balance, 'enough' => $enough, 'message' => $enough ? null
            : sprintf('Your HeyGen balance is not sufficient: $%.2f available, about $%.2f needed. Top up in HeyGen, then try again.', $balance['amount'], $e['cost'] * self::MARGIN)];
    }

    private function rate(string $key, float $default): float
    {
        $v = $this->settings->get($key);

        return is_numeric($v) && (float) $v >= 0 ? (float) $v : $default;
    }
}
