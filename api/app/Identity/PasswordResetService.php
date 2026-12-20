<?php

declare(strict_types=1);

namespace App\Identity;

use App\Audit\AuditLogger;
use App\Models\PasswordReset;
use App\Models\User;
use App\Notifications\HqWelcome;
use App\Notifications\PlatformMessage;
use App\Notifications\ResetPasswordLink;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Email password reset for staff. Never reveals whether an address has an account.
 * A successful reset signs the person out everywhere.
 */
final class PasswordResetService
{
    public function request(string $email, string $baseUrl): void
    {
        $user = User::query()
            ->whereRaw('lower(email) = ?', [Str::lower(trim($email))])
            ->orderByRaw('password is null') // someone with a password first
            ->first();

        if ($user === null || ! $user->isActive()) {
            return;
        }
        if ($user->password === null) {
            // OB-5b (Srini: "forgot password, no email"): a learner who signs in with a phone code has no password to
            // reset. Tell them how they sign in instead of sending nothing. The reply is the same either way (no leak).
            $phone = is_string($user->phone ?? null) && $user->phone !== '' ? '••• '.substr((string) $user->phone, -3) : null;
            $user->notify(new PlatformMessage('How you sign in', 'Hi '.(preg_split('/\s+/', trim((string) $user->name))[0] ?? '').',',
                ['Someone asked to reset the password for this email address. Your account does not use a password: you sign in with your **mobile number** and a one-time code sent to your phone'.($phone !== null ? " ({$phone})" : '').'.',
                    'On the sign-in page, choose **Mobile number**, type your number and tap **Send code**.'],
                'Go to sign in', rtrim($baseUrl, '/').'/sign-in', ['If you did not ask for this, you can ignore this email.']));

            return;
        }

        $token = Str::random(48);
        $reset = new PasswordReset([
            'user_id' => $user->id,
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addMinutes((int) config('identity.password_reset.ttl_minutes')),
        ]);
        $reset->tenant_id = $user->tenant_id;
        $reset->save();

        $user->notify(new ResetPasswordLink(rtrim($baseUrl, '/').'/reset-password?token='.$token));
    }

    /**
     * V1b: a new HQ team member's first link: the same one-time reset, valid for days rather than minutes, so the
     * invitation can wait in their inbox. Choosing the password signs them in for the first time.
     */
    public function welcome(User $user, string $baseUrl, string $role, string $inviter, int $days = 7): void
    {
        $token = Str::random(48);
        $reset = new PasswordReset(['user_id' => $user->id, 'token_hash' => hash('sha256', $token), 'expires_at' => now()->addDays($days)]);
        $reset->tenant_id = $user->tenant_id;
        $reset->save();
        $user->notify(new HqWelcome($role, $inviter, rtrim($baseUrl, '/').'/reset-password?token='.$token, $days));
    }

    public function reset(string $token, string $password): void
    {
        $reset = PasswordReset::query()->where('token_hash', hash('sha256', $token))->first();

        if ($reset === null || $reset->used_at !== null || $reset->expires_at->isPast()) {
            throw ValidationException::withMessages(['token' => 'This reset link has expired. Request a new one.']);
        }

        if (strlen($password) < 10) {
            throw ValidationException::withMessages(['password' => 'Choose a password of at least 10 characters.']);
        }

        $user = User::query()->findOrFail($reset->user_id);
        $user->forceFill(['password' => $password])->save();
        $user->tokens()->delete();
        $reset->forceFill(['used_at' => now()])->save();
        app(AuditLogger::class)->record('auth.password_reset', $user, null, [], $user);
    }

    /**
     * OB-5c: staff send a learner a link to choose a password (for a learner who signs in with a phone code and
     * wants a password, or who is stuck). Valid for 3 days; uses the learner's email on the account or learner record.
     */
    public function setupLink(User $user, string $email, string $baseUrl, string $academy): void
    {
        $token = Str::random(48);
        $reset = new PasswordReset(['user_id' => $user->id, 'token_hash' => hash('sha256', $token), 'expires_at' => now()->addDays(3)]);
        $reset->tenant_id = $user->tenant_id;
        $reset->save();
        $first = trim((string) (preg_split('/\s+/', trim((string) $user->name))[0] ?? ''));
        Notification::route('mail', $email)->notify(new PlatformMessage("Choose a password for {$academy}", $first !== '' ? "Hi {$first}," : 'Hello,',
            ["**{$academy}** sent you a link to choose a password. With a password you can sign in with your email, without waiting for a code on your phone.", 'Your phone code keeps working too.'],
            'Choose my password', rtrim($baseUrl, '/').'/reset-password?token='.$token, ['The link works for 3 days. If you did not expect it, you can ignore this email.']));
    }
}
