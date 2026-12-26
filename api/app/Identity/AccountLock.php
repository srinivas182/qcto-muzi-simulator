<?php

declare(strict_types=1);

namespace App\Identity;

use App\Audit\AuditLogger;
use App\Models\User;
use App\Notifications\SignInAttemptsLocked;
use App\Security\Threats;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * SEC-2 (Srini, 26 Dec 2026): a limit per account, whatever the IP address, so an attacker spreading guesses over
 * many addresses still gets only a few. After 10 wrong passwords in 15 minutes the account's password sign-in waits
 * 15 minutes and the owner gets one email. It counts for addresses with no account too, so the lock never tells an
 * attacker which emails exist. Other ways in (phone code, passkey) are not locked, so the owner is never shut out.
 */
final class AccountLock
{
    public const MAX = 10;

    public const SECONDS = 900;

    public function __construct(private readonly AuditLogger $audit) {}

    public static function key(?string $tenantId, string $email): string
    {
        return 'acct-lock:'.($tenantId ?? 'platform').':'.hash('sha256', Str::lower(trim($email)));
    }

    /** Seconds until password sign-in opens again, or 0. */
    public function waiting(?string $tenantId, string $email): int
    {
        $key = self::key($tenantId, $email);

        return RateLimiter::tooManyAttempts($key, self::MAX) ? RateLimiter::availableIn($key) : 0;
    }

    /** A wrong password: count it, and lock (with one email to the owner) when the limit is reached. */
    public function failed(?string $tenantId, string $email, ?User $user, ?string $ip): void
    {
        $key = self::key($tenantId, $email);
        RateLimiter::hit($key, self::SECONDS);
        if (RateLimiter::attempts($key) !== self::MAX) {
            return;
        }
        $this->audit->record('auth.account_locked', $user, null, ['minutes' => self::SECONDS / 60, 'ip' => $ip]);
        app(Threats::class)->record('account_locked', $ip, $user); // SEC-4
        if ($user !== null && $user->email !== null && Cache::add($key.':mailed', 1, self::SECONDS)) {
            $user->notify(new SignInAttemptsLocked(self::SECONDS / 60, $ip));
        }
    }

    public function succeeded(?string $tenantId, string $email): void
    {
        RateLimiter::clear(self::key($tenantId, $email));
    }
}
