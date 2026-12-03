<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Jobs\MakeSpeech;
use App\Models\Activity;
use App\Models\AssessmentTask;
use App\Tenancy\TenantContext;
use Illuminate\Console\Command;

/** Makes voices for content published before the voice keys were saved (Sprint W2.2). Safe to run again. */
final class SpeechMake extends Command
{
    protected $signature = 'speech:make {--now : Make them here instead of on the queue}';

    protected $description = 'Make the voice clips for every published simulator, lesson and test';

    public function handle(TenantContext $context): int
    {
        [$activities, $tests] = $context->runAs(null, fn () => [
            Activity::query()->where('status', Activity::PUBLISHED)->whereIn('kind', [Activity::SCENARIO, Activity::LESSON])->pluck('id')->all(),
            AssessmentTask::query()->where('status', 'published')->where('kind', 'test')->pluck('id')->all(),
        ], platform: true);
        $jobs = [...array_map(fn ($id) => [(string) $id, 'activity'], $activities), ...array_map(fn ($id) => [(string) $id, 'test'], $tests)];
        foreach ($jobs as [$id, $model]) {
            $this->option('now') ? MakeSpeech::dispatchSync($id, $model) : MakeSpeech::dispatch($id, $model);
        }
        $this->info(count($activities).' simulators and lessons, '.count($tests).' tests '.($this->option('now') ? 'voiced.' : 'queued for voices.'));

        return self::SUCCESS;
    }
}
