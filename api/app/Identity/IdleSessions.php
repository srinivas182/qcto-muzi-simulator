<?php

declare(strict_types=1);

namespace App\Identity;

use App\Models\User;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * SEC-3 (Srini, 26 Dec 2026): a sign-in left unused ends by itself, sooner for those who can do more damage. HQ staff
 * and academy managers: 2 hours; other staff: 12 hours; learners: 14 days. The token is deleted, so the device must
 * sign in again.
 */
final class IdleSessions
{
    public static function idleMinutes(User $user): int
    {
        if ($user->isPlatformStaff() || $user->hasPermission('academy.manage') || $user->hasPermission('staff.manage')) {
            return (int) config('identity.idle.privileged_minutes');
        }
        if ($user->hasPermission('learning.use') && ! $user->hasPermission('classes.view')) {
            return (int) config('identity.idle.learner_days') * 1440;
        }

        return (int) config('identity.idle.staff_minutes');
    }

    /** Sanctum's check, before it marks the token used: false (and the token is deleted) when left idle too long. */
    public static function check(PersonalAccessToken $token, bool $valid): bool
    {
        if (! $valid) {
            return false;
        }
        $user = $token->tokenable;
        if (! $user instanceof User) {
            return true;
        }
        /** @var Carbon $last */
        $last = $token->last_used_at ?? $token->created_at;
        if ($last->lt(now()->subMinutes(self::idleMinutes($user)))) {
            $token->delete();

            return false;
        }

        return true;
    }
}
