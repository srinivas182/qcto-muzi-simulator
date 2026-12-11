<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Avatar\TrainerPresenters;
use Illuminate\Console\Command;

/** Withdraws trainer presenters whose signed consent has reached its end date (Sprint A4; POPIA). Runs daily. */
final class PresentersExpire extends Command
{
    protected $signature = 'presenters:expire';

    protected $description = 'Withdraw trainer presenters whose consent has expired, and delete their lesson videos';

    public function handle(TrainerPresenters $presenters): int
    {
        $n = $presenters->expireDue();
        $this->info("{$n} trainer presenters expired.");

        return self::SUCCESS;
    }
}
