<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\PushSubscription;
use App\Notify\PushSender;

/** PUSH-1: records notifications instead of sending them. Endpoints listed in $expired answer "gone". */
final class FakePush implements PushSender
{
    /** @var list<array{endpoint: string, payload: array<string, string>}> */
    public array $sent = [];

    /** @param list<string> $expired */
    public function __construct(public array $expired = []) {}

    public function configured(): bool
    {
        return true;
    }

    public function send(PushSubscription $to, array $payload): string
    {
        if (in_array($to->endpoint, $this->expired, true)) {
            return 'expired';
        }
        $this->sent[] = ['endpoint' => $to->endpoint, 'payload' => $payload];

        return 'sent';
    }
}
