<?php

declare(strict_types=1);

namespace App\Programmes;

use App\Ai\AiUsage;
use App\Ai\Claude;
use App\Avatar\AvatarVideos;
use App\Avatar\HeyGen;
use App\Models\Programme;
use Throwable;

/**
 * U6-4 (Srini, 18 Dec 2026: "if I pay xyz for AI, and ABC for videos when I select presenter video"): one plan after an
 * import. What the build will make for the programme (lessons, simulator jobs, questions, the mid and final) and what it
 * costs: the AI in rand against this month's budget, and, only when HQ ticks presenter videos, the video minutes and
 * their cost, separately, with the video account's balance. Estimates: the real prices are set in .env.
 */
final class ProgrammePlan
{
    /** Minutes of presenter video per lesson, roughly (the intro and the lesson's spoken parts). */
    public const VIDEO_MINUTES_PER_LESSON = 0.75;

    /** Bank questions each lesson adds (LessonStudio's question bank). */
    public const BANK_PER_LESSON = 10;

    public function __construct(
        private readonly ProgrammeBuild $build,
        private readonly AiUsage $usage,
        private readonly Claude $ai,
        private readonly AvatarVideos $avatar,
    ) {}

    /** @return array<string, mixed> */
    public function for(Programme $programme): array
    {
        $board = $this->build->board($programme);
        $missing = $board['missing'];
        $material = ClassTasks::hasMaterial($programme->id);
        $outcomes = count($board['outcomes']);
        $ai = AiUsage::estimate(['lesson' => $missing['lesson'], 'simulator' => $missing['simulator'], 'assessment' => $missing['assessment'], 'repair' => $missing['repair']]);
        $minutes = (int) ceil($missing['lesson'] * self::VIDEO_MINUTES_PER_LESSON);
        $perMinute = config('services.heygen.usd_per_minute');
        $videoZar = is_numeric($perMinute) && (float) $perMinute > 0 ? round($minutes * (float) $perMinute * (float) config('services.anthropic.usd_zar'), 2) : null;
        $balance = null;
        if ($minutes > 0 && $this->avatar->configured() && $this->avatar->provider() === 'heygen') {
            try {
                $balance = app(HeyGen::class)->balance();
            } catch (Throwable) {
                $balance = null; // the plan still shows; the balance is checked again before each video
            }
        }
        $month = $this->usage->month();

        return [
            'version' => $board['version'], 'outcomes' => $outcomes, 'material' => $material, 'live_as_made' => (bool) $programme->pilot_live,
            'make' => [
                'lessons' => $missing['lesson'],
                // A simulator item makes one job per class task (up to three) when the programme has its own material.
                'simulators' => $missing['simulator'], 'jobs' => $material ? $missing['simulator'] * 2 : $missing['simulator'],
                'questions' => $missing['assessment'] * ProgrammeBuild::QUESTIONS + $missing['lesson'] * self::BANK_PER_LESSON,
                'tests' => $missing['assessment'],
                'repairs' => $missing['repair'], // 19 Dec 2026: held tests topped up and put live
            ],
            'ai' => ['zar' => $ai['zar'], 'items' => $ai['items'], 'ready' => $this->ai->configured()],
            'videos' => ['minutes' => $minutes, 'zar' => $videoZar, 'ready' => $this->avatar->configured(), 'balance' => $balance],
            'month' => $month,
            'fits' => $month['left'] === null || $ai['zar'] <= $month['left'],
        ];
    }
}
