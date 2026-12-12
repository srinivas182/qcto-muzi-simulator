<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Avatar\HeyGen;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Throwable;

/**
 * P3: reads HeyGen's whole presenter library in the background (it takes a while: there is no name search), so HQ's
 * picker opens at once. Runs after the key is saved and twice a day.
 */
final class WarmHeyGenCatalogue implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 300;

    public function handle(HeyGen $heygen): void
    {
        if (! $heygen->configured()) {
            return;
        }
        try {
            $heygen->refreshCatalogue();
        } catch (Throwable $e) {
            report($e);
        }
    }
}
