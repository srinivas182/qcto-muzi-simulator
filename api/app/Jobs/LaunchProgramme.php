<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Programme;
use App\Models\User;
use App\Programmes\ProgrammeLaunch;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** One-click launch of a programme, in the background (ProgrammeLaunch). */
final class LaunchProgramme implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 900;

    public function __construct(public readonly string $programmeId, public readonly string $actorId, public readonly bool $videos = false) {}

    /** 13 Dec 2026: a crash shows on the Launch card instead of leaving it "running". */
    public function failed(?\Throwable $e): void
    {
        app(ProgrammeLaunch::class)->crashed($this->programmeId, 'The launch stopped unexpectedly. Press Run again; it only does what is still missing.');
    }

    public function handle(ProgrammeLaunch $launch): void
    {
        $programme = Programme::query()->find($this->programmeId);
        $actor = User::query()->find($this->actorId);
        if ($programme instanceof Programme && $actor instanceof User) {
            $launch->run($programme, $actor, $this->videos);
        }
    }
}
