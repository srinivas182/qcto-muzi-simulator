<?php

declare(strict_types=1);

namespace App\Testing;

use App\Identity\OtpService;
use App\Models\TestOutboxMessage;
use App\Tenancy\TenantContext;
use Throwable;

/**
 * Test outbox (Srini, 29 Dec 2026): on a test server, keep what would have been sent by SMS/WhatsApp/email so a
 * tester can open it (for example the mentor's link and code). On only when one-time codes are in test mode or
 * TEST_OUTBOX=true; never on a live server. Only inside an academy (tenant); kept 7 days.
 */
final class TestOutbox
{
    public static function enabled(): bool
    {
        return (bool) config('identity.test_outbox') || OtpService::testCode() !== null;
    }

    public static function record(string $channel, string $recipient, ?string $subject, string $body): void
    {
        if (! self::enabled() || app(TenantContext::class)->tenant() === null) {
            return;
        }
        try {
            TestOutboxMessage::query()->create(['channel' => $channel, 'recipient' => mb_substr($recipient, 0, 190),
                'subject' => $subject !== null ? mb_substr($subject, 0, 255) : null, 'body' => mb_substr($body, 0, 8000)]);
            TestOutboxMessage::query()->where('created_at', '<', now()->subDays(7))->delete();
        } catch (Throwable $e) {
            report($e); // a test aid must never break sending
        }
    }
}
