<?php

declare(strict_types=1);

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Cache;

/** Sprint 7.3: proves the queue worker is running. The scheduler sends one every five minutes. */
final class QueueHeartbeat implements ShouldQueue
{
    use Dispatchable, Queueable;

    public const KEY = 'ops:queue-heartbeat';

    public function handle(): void
    {
        Cache::forever(self::KEY, now()->timestamp);
    }
}
