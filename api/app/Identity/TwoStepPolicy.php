<?php

declare(strict_types=1);

namespace App\Identity;

use App\Models\Passkey;
use App\Models\User;
use App\Platform\PlatformSettings;
use Illuminate\Support\Carbon;

/**
 * SEC-1d (Srini, 24-25 Dec 2026): two-step sign-in is required for everyone once HQ turns on "Require two-step
 * sign-in for everyone" at go-live; optional while testing.
 *
 * - Staff (HQ and every academy role except learners): a passkey, or an authenticator app. 7 days' grace from the
 *   day it is turned on, with a daily reminder; none for HQ staff and anyone with billing or stipend access.
 *   After the grace period every page except setting it up is closed to them.
 * - Learners (option A): the code to their phone, plus on a new phone their date of birth on file or a one-time code
 *   from their facilitator. Nothing to set up, so no grace period.
 */
final class TwoStepPolicy
{
    public const SETTING = 'identity.require_two_step'; // ISO time it was turned on; null = off

    public const GRACE_DAYS = 7;

    /** Permissions that mean money: no grace. */
    private const MONEY = ['billing.view', 'billing.manage', 'billing.settings', 'billing.tenant', 'stipends.manage'];

    public function __construct(private readonly PlatformSettings $settings) {}

    public function requiredSince(): ?Carbon
    {
        $at = $this->settings->get(self::SETTING);

        return $at === null || $at === '' ? null : Carbon::parse($at);
    }

    public function isRequired(): bool
    {
        return $this->requiredSince() !== null;
    }

    public function isLearnerOnly(User $user): bool
    {
        return ! $user->isPlatformStaff() && $user->permissions() !== [] && array_diff($user->permissions(), ['learning.use']) === [];
    }

    public function isSetUp(User $user): bool
    {
        return $user->hasTwoFactorEnabled() || Passkey::query()->where('user_id', $user->id)->exists();
    }

    public function hasNoGrace(User $user): bool
    {
        return $user->isPlatformStaff() || array_intersect($user->permissions(), self::MONEY) !== [];
    }

    /** When a staff member must have it set up; null when not required (or a learner). */
    public function deadline(User $user): ?Carbon
    {
        $since = $this->requiredSince();
        if ($since === null || $this->isLearnerOnly($user)) {
            return null;
        }

        return $this->hasNoGrace($user) ? $since : $since->copy()->addDays(self::GRACE_DAYS);
    }

    /** Whether this staff member is shut out until they set it up. */
    public function isBlocked(User $user): bool
    {
        $deadline = $this->deadline($user);

        return $deadline !== null && $deadline->isPast() && ! $this->isSetUp($user);
    }

    /** @return array{required: bool, set_up: bool, deadline: string|null, blocked: bool} for the web and the app */
    public function present(User $user): array
    {
        $deadline = $this->deadline($user);
        $setUp = $deadline === null ? true : $this->isSetUp($user);

        return ['required' => $deadline !== null, 'set_up' => $setUp, 'deadline' => $deadline?->toIso8601String(), 'blocked' => $deadline !== null && ! $setUp && $deadline->isPast()];
    }
}
