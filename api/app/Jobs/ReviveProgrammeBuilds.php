<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Programmes\ProgrammeBuild;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** U6-0 watchdog: restarts any programme build that lost its runner (a deploy restarted the worker). */
final class ReviveProgrammeBuilds implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public function handle(ProgrammeBuild $build): void
    {
        $build->revive();
    }
}
