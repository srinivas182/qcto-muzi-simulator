<?php

declare(strict_types=1);

namespace App\Notify;

use App\Models\PushSubscription;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use Throwable;

/** PUSH-1: web push with VAPID (RFC 8292) and encrypted payloads (RFC 8291), via minishlink/web-push. */
final class WebPushSender implements PushSender
{
    private ?WebPush $push = null;

    public function configured(): bool
    {
        return config('push.vapid.public_key') !== '' && config('push.vapid.private_key') !== '';
    }

    /** @param  array<string, string>  $payload */
    public function send(PushSubscription $to, array $payload): string
    {
        if (! $this->configured() || ! PushAddress::allowed($to->endpoint)) {
            return 'failed';
        }
        try {
            $this->push ??= new WebPush(['VAPID' => [
                'subject' => config('push.vapid.subject'),
                'publicKey' => config('push.vapid.public_key'),
                'privateKey' => config('push.vapid.private_key'),
            ]], ['TTL' => 180, 'urgency' => 'high']);
            $report = $this->push->sendOneNotification(
                Subscription::create(['endpoint' => $to->endpoint, 'keys' => ['p256dh' => $to->p256dh, 'auth' => $to->auth]]),
                (string) json_encode($payload),
            );
        } catch (Throwable) {
            return 'failed';
        }

        return $report->isSuccess() ? 'sent' : ($report->isSubscriptionExpired() ? 'expired' : 'failed');
    }
}
