<?php

declare(strict_types=1);

namespace Tests\Feature\Attendance;

use App\Notify\PushAddress;
use App\Notify\VapidKeys;
use Minishlink\WebPush\ContentEncoding;
use Minishlink\WebPush\Encryption;
use Minishlink\WebPush\VAPID;
use Tests\TestCase;

/** PUSH-1: the key pair, the encrypted payload and the allowed push services. */
final class WebPushTest extends TestCase
{
    public function test_a_new_key_pair_is_accepted_by_the_web_push_library_and_signs_a_vapid_header(): void
    {
        $keys = VapidKeys::make();
        $this->assertSame(87, strlen($keys['public'])); // 65 bytes, base64url
        $this->assertSame(43, strlen($keys['private'])); // 32 bytes
        $vapid = VAPID::validate(['subject' => 'mailto:support@mayuraconsultancy.com', 'publicKey' => $keys['public'], 'privateKey' => $keys['private']]);
        $headers = VAPID::getVapidHeaders('https://fcm.googleapis.com', $vapid['subject'], $vapid['publicKey'], $vapid['privateKey'], ContentEncoding::aes128gcm);
        $this->assertStringStartsWith('vapid t=', $headers['Authorization']);
        // The payload is encrypted for the browser's own keys (RFC 8291); nobody on the way can read it.
        $browser = VapidKeys::make();
        $out = Encryption::encrypt(Encryption::padPayload('{"title":"x"}', 3052, ContentEncoding::aes128gcm), $browser['public'], 'tBHItJI5svbpez7KI4CCXg', ContentEncoding::aes128gcm);
        $this->assertStringNotContainsString('title', $out['cipherText']);
    }

    public function test_only_the_browsers_own_push_services_are_allowed(): void
    {
        foreach (['https://fcm.googleapis.com/fcm/send/abc', 'https://updates.push.services.mozilla.com/wpush/v2/abc', 'https://web.push.apple.com/abc', 'https://wns2-par02p.notify.windows.com/w/?token=abc'] as $ok) {
            $this->assertTrue(PushAddress::allowed($ok), $ok);
        }
        foreach (['http://fcm.googleapis.com/x', 'https://fcm.googleapis.com:8443/x', 'https://evil.com/fcm.googleapis.com', 'https://fcm.googleapis.com.evil.com/x', 'https://notify.windows.com.evil.com/x', 'https://169.254.169.254/', 'https://user@fcm.googleapis.com/x'] as $bad) {
            $this->assertFalse(PushAddress::allowed($bad), $bad);
        }
    }
}
