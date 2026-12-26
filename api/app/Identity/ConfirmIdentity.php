<?php

declare(strict_types=1);

namespace App\Identity;

use App\Audit\AuditLogger;
use App\Models\User;
use App\Security\Threats;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * SEC-3 (Srini, 26 Dec 2026): before a risky action (keys, bank details, roles, staff, two-step settings) the person
 * confirms it's them if they last did so more than 15 minutes ago, with their password, their authenticator code, or
 * a code to their phone. A stolen sign-in left open on a shared computer can then do little harm.
 */
final class ConfirmIdentity
{
    public const PURPOSE = 'confirm';

    public function __construct(private readonly AuditLogger $audit, private readonly OtpService $otp) {}

    public static function fresh(?PersonalAccessToken $token): bool
    {
        $at = $token?->getAttribute('confirmed_at');

        return $at !== null && now()->subMinutes((int) config('identity.confirm_minutes'))->lt($at);
    }

    /** @return list<string> how this person can confirm */
    public static function methods(User $user): array
    {
        return array_values(array_filter([
            $user->password !== null ? 'password' : null,
            $user->hasTwoFactorEnabled() ? 'authenticator' : null,
            $user->phone !== null ? 'phone' : null,
        ]));
    }

    public function sendCode(User $user): void
    {
        if ($user->phone === null) {
            throw ValidationException::withMessages(['method' => 'There is no phone number on your account.']);
        }
        $this->otp->send($user->phone, self::PURPOSE);
    }

    public function confirm(User $user, PersonalAccessToken $token, string $method, string $secret): void
    {
        $key = 'confirm:'.$user->id;
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['secret' => 'Too many tries. Wait '.(int) ceil(RateLimiter::availableIn($key) / 60).' minutes.'])->status(429);
        }
        $ok = match ($method) {
            'password' => $user->password !== null && Hash::check($secret, $user->password),
            'authenticator' => $user->hasTwoFactorEnabled() && Totp::verify((string) $user->two_factor_secret, $secret),
            'phone' => $user->phone !== null && $this->otp->verify($user->phone, self::PURPOSE, $secret),
            default => false,
        };
        if (! $ok) {
            RateLimiter::hit($key, 300);
            $this->audit->record('auth.confirm_failed', $user, null, ['method' => $method], $user);
            app(Threats::class)->record('login_failed', request()->ip(), $user, ['step' => 'confirm']); // SEC-4
            throw ValidationException::withMessages(['secret' => match ($method) {
                'password' => 'That password is not right.', default => 'That code is not right or has expired.',
            }]);
        }
        RateLimiter::clear($key);
        $token->forceFill(['confirmed_at' => now()])->save();
        $this->audit->record('auth.confirmed', $user, null, ['method' => $method], $user);
    }
}
