<?php

declare(strict_types=1);

namespace App\Video;

use App\Avatar\HeyGen;
use App\Models\User;
use App\Platform\PlatformSettings;
use Throwable;

/**
 * V-1: classroom videos made by HeyGen. Before HQ confirms, the estimate shows how long the video will be (presenter
 * minutes and narrated-slide minutes), what it will cost, and HeyGen's live balance; a video is not started when the
 * balance is not enough. HeyGen also refuses a video it cannot pay for before it starts, and refunds a video that
 * fails, so a video is never half-made and charged.
 *
 * V-1d (Srini, 15 Dec 2026: "show the correct value, one or two dollars difference is fine"): the price follows
 * HeyGen's published per-second API rates for the presenter's own look (its type, read live from HeyGen, and the
 * engine used), plus HeyGen's speech rate for the slides. After each video the real cost (the change in the balance)
 * is compared with the estimate, and later estimates are corrected by the average of those comparisons.
 */
final class ClassroomVideos
{
    /** HeyGen's published pay-as-you-go API rates, US dollars per second of video (developers.heygen.com/docs/pricing). */
    public const AVATAR_RATES = [
        'avatar_iii' => ['digital_twin' => 0.0167, 'studio_avatar' => 0.0167, 'photo_avatar' => 0.0433],
        'avatar_iv' => ['digital_twin' => 0.0667, 'studio_avatar' => 0.0667, 'photo_avatar' => 0.05],
        'avatar_v' => ['digital_twin' => 0.0667, 'studio_avatar' => 0.0667, 'photo_avatar' => 0.0667],
    ];

    /** When HeyGen does not say the look's type: the dearest rate of that engine, so the estimate is never short. */
    public const UNKNOWN_RATE = 0.0667;

    /** HeyGen speech (Starfish) for the presenter's voice over a slide. */
    public const SPEECH_RATE = 0.000333;

    /** The correction learned from real videos (real cost ÷ estimate), averaged; 1.0 until the first video. */
    public const SETTING_CALIBRATION = 'classroom.calibration';

    /** Plain, unhurried teaching voice: about 2.3 words a second (138 a minute). */
    public const WORDS_PER_SECOND = 2.3;

    /** A small margin before a video starts, as the spoken length can run a little long. */
    public const MARGIN = 1.05;

    public function __construct(private readonly HeyGen $heygen, private readonly PlatformSettings $settings, private readonly SlidePictures $pictures) {}

    /**
     * @param  list<array{kind: string, say: string}>  $scenes
     * @return array{seconds: int, presenter_seconds: int, slide_seconds: int, cost: float, rates: array{presenter: float, slide: float}, engine: string, look: string, calibrated: int}
     */
    public function estimate(array $scenes, string $presenter = 'thandi'): array
    {
        $presenterSec = 0.0;
        $slideSec = 0.0;
        foreach ($scenes as $s) {
            $sec = str_word_count($s['say']) / self::WORDS_PER_SECOND + 1.0; // a breath between scenes
            $s['kind'] === 'presenter' ? $presenterSec += $sec : $slideSec += $sec;
        }
        [$engine, $type] = $this->look($presenter);
        $rate = self::AVATAR_RATES[$engine][$type] ?? self::UNKNOWN_RATE;
        [$factor, $videos] = $this->calibration();
        // V-3: pictures drawn by AI cost a little each; stock photos are free (AI only when HQ has no stock key).
        $slides = count(array_filter($scenes, fn ($s) => $s['kind'] === 'slide'));
        $aiPictures = $this->pictures->pexelsKey() === '' && $this->pictures->openAiKey() !== '' ? $slides * SlidePictures::AI_PICTURE_COST : 0.0;
        $cost = ($presenterSec * $rate + $slideSec * self::SPEECH_RATE) * $factor + $aiPictures;

        return ['seconds' => (int) round($presenterSec + $slideSec), 'presenter_seconds' => (int) round($presenterSec), 'slide_seconds' => (int) round($slideSec),
            'cost' => round($cost, 2), 'rates' => ['presenter' => $rate, 'slide' => self::SPEECH_RATE], 'engine' => $engine, 'look' => $type, 'calibrated' => $videos];
    }

    /**
     * The estimate plus HeyGen's live balance, and whether the video can start.
     *
     * @param  list<array{kind: string, say: string}>  $scenes
     * @return array<string, mixed>
     */
    public function check(array $scenes, string $presenter = 'thandi'): array
    {
        if (! $this->heygen->configured()) {
            return $this->estimate($scenes, $presenter) + ['configured' => false, 'balance' => null, 'enough' => false, 'message' => 'Add the HeyGen key in HQ Settings first.'];
        }
        $e = $this->estimate($scenes, $presenter);

        return $e + $this->balanceFor($e['cost']);
    }

    /**
     * V-2: HeyGen's live balance against a cost (one video, or all a programme still needs), and whether it is enough.
     *
     * @return array{configured: bool, balance: array{amount: float, currency: string}|null, enough: bool, message: string|null}
     */
    public function balanceFor(float $cost): array
    {
        if (! $this->heygen->configured()) {
            return ['configured' => false, 'balance' => null, 'enough' => false, 'message' => 'Add the HeyGen key in HQ Settings first.'];
        }
        try {
            $balance = $this->heygen->balance();
        } catch (Throwable $x) {
            return ['configured' => true, 'balance' => null, 'enough' => false, 'message' => $x->getMessage()];
        }
        if ($balance === null || $balance['currency'] !== 'usd') {
            // Not a dollar wallet: we cannot compare, so HeyGen decides when a video starts (it refuses before starting).
            return ['configured' => true, 'balance' => $balance, 'enough' => true, 'message' => null];
        }
        $need = round($cost * self::MARGIN, 2);
        $enough = $balance['amount'] >= $need;

        return ['configured' => true, 'balance' => $balance, 'enough' => $enough, 'message' => $enough ? null
            : sprintf('Your HeyGen balance is not sufficient: $%.2f available, about $%.2f needed. Top up in HeyGen, then try again.', $balance['amount'], $need)];
    }

    /** After a video: learn from its real cost, so the next estimates are closer. */
    public function learn(float $estimate, float $real, User $actor): void
    {
        if ($estimate <= 0.0 || $real <= 0.0) {
            return;
        }
        [$factor, $videos] = $this->calibration();
        $ratio = max(0.25, min(4.0, $real / ($estimate / $factor)));
        $n = min($videos, 9) + 1; // a running average over the last ten or so
        $this->settings->put(self::SETTING_CALIBRATION, json_encode(['factor' => round(($factor * ($n - 1) + $ratio) / $n, 4), 'videos' => $videos + 1]) ?: null, $actor);
    }

    /** @return array{0: float, 1: int} */
    private function calibration(): array
    {
        $v = json_decode((string) ($this->settings->get(self::SETTING_CALIBRATION) ?? ''), true);

        return is_array($v) && is_numeric($v['factor'] ?? null) ? [max(0.25, min(4.0, (float) $v['factor'])), (int) ($v['videos'] ?? 0)] : [1.0, 0];
    }

    /** @return array{0: string, 1: string} engine and look type for the presenter, or Avatar IV and unknown when HeyGen can't say */
    private function look(string $presenter): array
    {
        if (! $this->heygen->configured()) {
            return ['avatar_iv', 'unknown'];
        }
        try {
            [$avatar] = $this->heygen->look($presenter);

            return [$this->heygen->classroomEngine($avatar), $this->heygen->lookInfo($avatar)['type']];
        } catch (Throwable) {
            return ['avatar_iv', 'unknown'];
        }
    }
}
