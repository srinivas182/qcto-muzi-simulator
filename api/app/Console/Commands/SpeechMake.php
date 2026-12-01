<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Jobs\MakeSpeech;
use App\Models\Activity;
use App\Tenancy\TenantContext;
use Illuminate\Console\Command;

/** Makes voices for content published before the voice keys were saved (Sprint W2.2). Safe to run again. */
final class SpeechMake extends Command
{
    protected $signature = 'speech:make {--now : Make them here instead of on the queue}';

    protected $description = 'Make the voice clips for every published simulator';

    public function handle(TenantContext $context): int
    {
        $ids = $context->runAs(null, fn () => Activity::query()->where('status', Activity::PUBLISHED)->where('kind', Activity::SCENARIO)->pluck('id')->all(), platform: true);
        foreach ($ids as $id) {
            $this->option('now') ? MakeSpeech::dispatchSync((string) $id) : MakeSpeech::dispatch((string) $id);
        }
        $this->info(count($ids).' simulators '.($this->option('now') ? 'voiced.' : 'queued for voices.'));

        return self::SUCCESS;
    }
}
