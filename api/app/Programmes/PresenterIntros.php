<?php

declare(strict_types=1);

namespace App\Programmes;

use App\Jobs\AddPresenterIntro;
use App\Models\Activity;
use App\Models\Programme;
use App\Models\User;

/**
 * Presenter videos for a whole programme at once (Srini, 13 Dec 2026: "all videos in the course go at one time").
 * Every live lesson of the published version that has no presenter video yet gets one, in the background, one job per
 * lesson (AddPresenterIntro): an intro written by the AI from the lesson, put at the top, then the video.
 * Lessons whose video is already made or being made are left alone, so running it again only fills what is missing.
 */
final class PresenterIntros
{
    /** @return int how many lessons were queued */
    public function forProgramme(Programme $programme, User $actor): int
    {
        $version = $programme->published()->first();
        if ($version === null) {
            return 0;
        }
        $n = 0;
        Activity::query()->where('programme_version_id', $version->id)->where('kind', Activity::LESSON)->where('status', Activity::PUBLISHED)
            ->orderBy('position')->get()
            ->each(function (Activity $a) use ($actor, &$n): void {
                if (AddPresenterIntro::needsVideo($a)) {
                    AddPresenterIntro::dispatch($a->id, $actor->id);
                    $n++;
                }
            });

        return $n;
    }
}
