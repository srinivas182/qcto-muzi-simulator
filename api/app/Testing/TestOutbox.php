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

    /**
     * The plain-text email as a person reads it: no Markdown marks, each link once, without the mail header line.
     */
    public static function readable(string $text): string
    {
        $lines = preg_split('/\R/', $text) ?: [];
        if (isset($lines[0]) && preg_match('#^[^\s].*: https?://\S+$#', trim($lines[0])) === 1) {
            array_shift($lines); // the mail template's header: "App name: https://…"
        }
        $text = implode("\n", $lines);
        $text = (string) preg_replace_callback('#\[([^\]]+)\]\((https?://[^)\s]+)\)#', fn (array $m) => $m[1] === $m[2] ? $m[2] : $m[1].' '.$m[2], $text);
        $text = (string) preg_replace('/^#{1,6}\s*/m', '', $text);
        $text = (string) preg_replace('/\*\*(.+?)\*\*/', '$1', $text);

        return trim((string) preg_replace("/\n{3,}/", "\n\n", $text));
    }
}
