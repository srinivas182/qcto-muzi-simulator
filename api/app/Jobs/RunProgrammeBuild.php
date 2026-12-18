<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Programmes\ProgrammeBuild;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * U6-0: the build runner. Makes the next item of a programme build, then queues itself again while the build is
 * running. Pause, Stop and the monthly budget end the loop; Resume and the watchdog start it again.
 */
final class RunProgrammeBuild implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = ProgrammeBuild::ITEM_SECONDS;

    public function __construct(public readonly string $programmeId) {}

    public function handle(ProgrammeBuild $build): void
    {
        if ($build->step($this->programmeId)) {
            self::dispatch($this->programmeId);
        }
    }
}
