<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Notify\VapidKeys;
use Illuminate\Console\Command;

/**
 * PUSH-1: makes a VAPID key pair for web push. `./deploy.sh update` runs it once and writes the pair straight into
 * .env.production (never shown on screen); run by hand it prints the two lines to add.
 */
final class PushKeys extends Command
{
    protected $signature = 'push:keys {--plain : the public and private key on one line, for deploy.sh}';

    protected $description = 'Make a key pair for web push notifications';

    public function handle(): int
    {
        $k = VapidKeys::make();
        $this->option('plain') ? $this->line($k['public'].' '.$k['private']) : $this->line("VAPID_PUBLIC_KEY={$k['public']}\nVAPID_PRIVATE_KEY={$k['private']}");

        return self::SUCCESS;
    }
}
