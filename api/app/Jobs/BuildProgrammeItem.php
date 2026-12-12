<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Programme;
use App\Models\User;
use App\Programmes\ProgrammeBuild;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** B1: one item of a programme build (an outcome's lesson, simulator or assessment). Failures are recorded, not retried. */
final class BuildProgrammeItem implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 600;

    public function __construct(public readonly string $programmeId, public readonly string $outcome, public readonly string $kind, public readonly string $actorId, public readonly bool $videos = true) {}

    public function handle(ProgrammeBuild $build): void
    {
        $programme = Programme::query()->find($this->programmeId);
        $actor = User::query()->find($this->actorId);
        if ($programme instanceof Programme && $actor instanceof User) {
            $build->make($programme, $this->outcome, $this->kind, $actor, $this->videos);
        }
    }
}
