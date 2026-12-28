<?php

declare(strict_types=1);

namespace App\Notify;

use App\Models\PushSubscription;

/** PUSH-1: sends one web push notification. Tests swap in a fake. */
interface PushSender
{
    public function configured(): bool;

    /**
     * @param  array<string, string>  $payload
     * @return 'sent'|'expired'|'failed'
     */
    public function send(PushSubscription $to, array $payload): string;
}
