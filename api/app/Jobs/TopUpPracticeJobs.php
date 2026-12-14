<?php

declare(strict_types=1);

namespace App\Jobs;

use App\CodeRun\PracticeJobs;
use App\Models\Activity;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use RuntimeException;

/** P2d: adds one proven AI practice job to a source job's pool, so the next learner gets one at once. */
final class TopUpPracticeJobs implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 300;

    /** @param  list<string>  $targets */
    public function __construct(public readonly string $activityId, public readonly array $targets) {}

    public function handle(PracticeJobs $jobs): void
    {
        $a = Activity::query()->where('status', Activity::PUBLISHED)->find($this->activityId);
        if ($a === null || ! PracticeJobs::eligible($a) || ! $jobs->available()) {
            return;
        }
        try {
            $jobs->generate($a, $this->targets);
        } catch (RuntimeException) {
            // Nothing passed the proof this time; the next learner's request tries again.
        }
    }
}
