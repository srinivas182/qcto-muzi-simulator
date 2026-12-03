<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Activity;
use App\Models\AssessmentTask;
use App\Speech\Speech;
use App\Speech\SpeechTexts;
use App\Tenancy\TenantContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Makes the voice clips for one published activity, or (W2.4) one published test. Clips already made are reused, so running it
 * again only makes what changed. Languages without a key are skipped: the app reads those with the device voice.
 */
final class MakeSpeech implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 2;

    public int $timeout = 600;

    public function __construct(public readonly string $activityId, public readonly string $model = 'activity') {}

    public function handle(Speech $speech, TenantContext $context): void
    {
        $context->runAs(null, function () use ($speech): void {
            $texts = $this->model === 'test'
                ? (($task = AssessmentTask::query()->find($this->activityId)) === null ? [] : SpeechTexts::forTest($task))
                : (($activity = Activity::query()->find($this->activityId)) === null ? [] : SpeechTexts::forActivity($activity));
            foreach ($texts as $t) {
                if ($speech->configured($t['lang'])) {
                    $speech->clip($t['text'], $t['lang'], $t['gender']);
                }
            }
        }, platform: true);
    }
}
