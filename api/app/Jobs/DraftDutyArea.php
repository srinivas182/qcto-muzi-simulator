<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Programme;
use App\Models\User;
use App\Programmes\BatchDrafting;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Sprint 6.4: batch AI drafting for one duty area, in the background (it makes several AI calls). */
final class DraftDutyArea implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** Several AI calls of up to two minutes each. */
    public int $timeout = 900;

    public int $tries = 1;

    public function __construct(public readonly Programme $programme, public readonly string $dutyAreaId, public readonly ?string $scene, public readonly User $actor) {}

    public function handle(BatchDrafting $drafting): void
    {
        $drafting->run($this->programme, $this->dutyAreaId, $this->scene, $this->actor);
    }
}
