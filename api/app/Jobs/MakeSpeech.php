<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Activity;
use App\Speech\Speech;
use App\Speech\SpeechTexts;
use App\Tenancy\TenantContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Makes the voice clips for one published activity (Sprint W2.2). Clips already made are reused, so running it
 * again only makes what changed. Languages without a key are skipped: the app reads those with the device voice.
 */
final class MakeSpeech implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 2;

    public int $timeout = 600;

    public function __construct(public readonly string $activityId) {}

    public function handle(Speech $speech, TenantContext $context): void
    {
        $context->runAs(null, function () use ($speech): void {
            $activity = Activity::query()->find($this->activityId);
            if ($activity === null) {
                return;
            }
            foreach (SpeechTexts::forActivity($activity) as $t) {
                if ($speech->configured($t['lang'])) {
                    $speech->clip($t['text'], $t['lang'], $t['gender']);
                }
            }
        }, platform: true);
    }
}
