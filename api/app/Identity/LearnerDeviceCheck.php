<?php

declare(strict_types=1);

namespace App\Identity;

use App\Audit\AuditLogger;
use App\Models\Learner;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * SEC-1d, option A (approved by Srini, 25 Dec 2026): once two-step sign-in is required, a learner signing in on a new
 * phone also confirms their date of birth on file, or types a one-time code from their facilitator. A stolen or
 * swapped SIM alone is then not enough on a new phone. A known phone needs nothing more. 5 tries, then start again.
 */
final class LearnerDeviceCheck
{
    public const CODE_MINUTES = 30;

    public function __construct(private readonly AuditLogger $audit) {}

    /** @return array{device_check_required: true, challenge_token: string, has_birth_date: bool} */
    public function start(User $user, string $device, string $client, ?string $deviceId): array
    {
        $token = Str::random(48);
        Cache::put($this->key($token), ['user_id' => $user->id, 'device' => $device, 'client' => $client, 'device_id' => $deviceId], now()->addMinutes(10));

        return ['device_check_required' => true, 'challenge_token' => $token, 'has_birth_date' => $this->birthDate($user) !== null];
    }

    /**
     * Check the answer; returns the waiting sign-in (who, which device) when it is right.
     *
     * @return array{user: User, device: string, client: string, device_id: string|null}
     */
    public function finish(string $token, ?string $birthDate, ?string $classCode): array
    {
        $key = $this->key($token);
        /** @var array{user_id: string, device: string, client: string, device_id: string|null}|null $pending */
        $pending = Cache::get($key);
        if ($pending === null || RateLimiter::tooManyAttempts('devcheck:'.$key, 5)) {
            Cache::forget($key);
            throw ValidationException::withMessages(['challenge_token' => 'Sign-in expired. Please start again.']);
        }
        RateLimiter::hit('devcheck:'.$key, 600);
        $user = User::query()->find($pending['user_id']);
        if ($user === null) {
            throw ValidationException::withMessages(['challenge_token' => 'Sign-in expired. Please start again.']);
        }

        $ok = false;
        if ($birthDate !== null && $birthDate !== '') {
            $onFile = $this->birthDate($user);
            $ok = $onFile !== null && hash_equals($onFile, substr($birthDate, 0, 10));
        } elseif ($classCode !== null && $classCode !== '') {
            $stored = Cache::get($this->codeKey((string) $user->id));
            $ok = is_string($stored) && hash_equals($stored, hash('sha256', preg_replace('/\D/', '', $classCode) ?? ''));
            if ($ok) {
                Cache::forget($this->codeKey((string) $user->id));
            }
        }
        if (! $ok) {
            throw ValidationException::withMessages(['check' => 'That does not match. Check it and try again, or ask your facilitator for a code.']);
        }
        Cache::forget($key);
        $this->audit->record('auth.new_phone_confirmed', $user, null, ['by' => $birthDate !== null && $birthDate !== '' ? 'birth_date' : 'class_code'], $user);

        return ['user' => $user, 'device' => $pending['device'], 'client' => $pending['client'], 'device_id' => $pending['device_id'] ?? null];
    }

    /** A facilitator makes a one-time code for a learner standing in front of them (30 minutes, works once). */
    public function issueClassCode(User $learner, User $by): string
    {
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        Cache::put($this->codeKey((string) $learner->id), hash('sha256', $code), now()->addMinutes(self::CODE_MINUTES));
        $this->audit->record('auth.new_phone_code', $learner, null, [], $by);

        return $code;
    }

    private function birthDate(User $user): ?string
    {
        $date = Learner::query()->where('user_id', $user->id)->value('date_of_birth');

        return $date === null ? null : substr((string) $date, 0, 10);
    }

    private function key(string $token): string
    {
        return 'devcheck:'.hash('sha256', $token);
    }

    private function codeKey(string $userId): string
    {
        return 'devcode:'.$userId;
    }
}
