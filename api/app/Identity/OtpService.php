<?php

declare(strict_types=1);

namespace App\Identity;

use App\Billing\UsageMeter;
use App\Identity\Messaging\CodeDelivery;
use App\Notifications\EmailCode;
use App\Platform\PlatformSettings;
use App\Tenancy\TenantContext;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;

/**
 * One-time codes sent by WhatsApp/SMS. Codes are stored hashed, expire after 10 minutes,
 * allow 5 attempts and at most 3 sends per 10 minutes per number. Scoped per tenant.
 */
final class OtpService
{
    /** OPS-1: HQ turned test codes off (Settings → Sign-in codes), whatever OTP_TEST_CODE says. */
    public const SETTING_OFF = 'identity.test_codes_off';

    public function __construct(
        private readonly CodeDelivery $delivery,
        private readonly TenantContext $context,
    ) {}

    /**
     * Test mode: the fixed code from OTP_TEST_CODE, when it is set and has the right number of digits.
     * Every code is then that number and none is sent; screens that ask for a code show it.
     */
    public static function testCode(): ?string
    {
        // OPS-1: HQ can turn test codes off from Settings (no server access needed) before real learners sign in.
        if (app(PlatformSettings::class)->get(self::SETTING_OFF) === '1') {
            return null;
        }
        $code = trim((string) config('identity.otp.test_code'));

        return preg_match('/^\d{'.(int) config('identity.otp.length').'}$/', $code) === 1 ? $code : null;
    }

    /** OB-1: the same one-time code, by email (test mode: the fixed code, nothing sent). Verify with verify($email, …). */
    public function sendEmail(string $email, string $purpose): string
    {
        $email = mb_strtolower(trim($email));

        return $this->send($email, $purpose, fn (string $code) => Notification::route('mail', $email)->notify(new EmailCode($code, (int) config('identity.otp.ttl_minutes'))));
    }

    /**
     * @param  (callable(string): mixed)|null  $deliver  how the code goes out (default: SMS or WhatsApp to $phone)
     * @return string channel used ("test" in test mode)
     */
    public function send(string $phone, string $purpose, ?callable $deliver = null): string
    {
        $key = $this->key($phone, $purpose);
        $limiterKey = 'otp-send:'.$key;
        $maxSends = (int) config('identity.otp.max_sends_per_window');

        if (RateLimiter::tooManyAttempts($limiterKey, $maxSends)) {
            throw new ThrottleRequestsException('Too many codes requested. Try again shortly.', null, [
                'Retry-After' => RateLimiter::availableIn($limiterKey),
            ]);
        }
        RateLimiter::hit($limiterKey, (int) config('identity.otp.send_window_minutes') * 60);

        $length = (int) config('identity.otp.length');
        $test = self::testCode();
        $code = $test ?? str_pad((string) random_int(0, (10 ** $length) - 1), $length, '0', STR_PAD_LEFT);

        Cache::put('otp:'.$key, ['hash' => hash('sha256', $code), 'attempts' => 0], now()->addMinutes((int) config('identity.otp.ttl_minutes')));
        if ($test !== null) {
            return 'test'; // nothing sent, nothing metered
        }

        if ($deliver !== null) {
            $deliver($code);

            return 'email';
        }
        $channel = $this->delivery->send($phone, $code);
        if (preg_match('/^(sign|interview|mentor):/', $purpose) === 1) {
            app(UsageMeter::class)->record($channel, 'code'); // U7-6: apply-to-exit codes are metered, never blocked
        }

        return $channel;
    }

    public function verify(string $phone, string $purpose, string $code): bool
    {
        $cacheKey = 'otp:'.$this->key($phone, $purpose);
        /** @var array{hash: string, attempts: int}|null $entry */
        $entry = Cache::get($cacheKey);

        if ($entry === null) {
            return false;
        }

        $entry['attempts']++;
        if ($entry['attempts'] > (int) config('identity.otp.max_attempts')) {
            Cache::forget($cacheKey);

            return false;
        }

        if (hash_equals($entry['hash'], hash('sha256', trim($code)))) {
            Cache::forget($cacheKey);

            return true;
        }

        Cache::put($cacheKey, $entry, now()->addMinutes((int) config('identity.otp.ttl_minutes')));

        return false;
    }

    private function key(string $phone, string $purpose): string
    {
        $scope = $this->context->tenantId() ?? 'platform';

        return hash('sha256', $scope.'|'.$purpose.'|'.$phone);
    }
}
