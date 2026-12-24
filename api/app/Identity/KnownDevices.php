<?php

declare(strict_types=1);

namespace App\Identity;

use App\Audit\AuditLogger;
use App\Identity\Messaging\SmsChannel;
use App\Mail\MailBrand;
use App\Models\User;
use App\Models\UserDevice;
use App\Notifications\AccountSecured;
use App\Notifications\NewDeviceSignIn;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * SEC-1a (approved by Srini, 25 Dec 2026): remembers the devices each person signs in on, and on a device not seen in
 * the last 90 days sends one alert (email, or SMS when there is no email) with a "This wasn't me, secure my account"
 * link. Securing an account signs it out everywhere and blocks password sign-in until a new password is chosen; HQ
 * security is emailed. The first sign-in after an account is created sends no alert.
 */
final class KnownDevices
{
    public const FORGET_AFTER_DAYS = 90;

    public const LINK_HOURS = 24;

    public function __construct(private readonly AuditLogger $audit, private readonly SmsChannel $sms) {}

    /**
     * The device's key: from its own random id when the app sends one (stays the same across browser updates),
     * otherwise from its name with version numbers removed ("Chrome 131 on Android 14" = "Chrome on Android").
     */
    public static function key(?string $deviceId, string $name, string $client): string
    {
        if ($deviceId !== null && preg_match('/^[A-Za-z0-9-]{16,64}$/', $deviceId) === 1) {
            return hash('sha256', 'id:'.$deviceId);
        }
        $plain = trim((string) preg_replace('/\s+/', ' ', (string) preg_replace('/[\d._\/()]+/', ' ', Str::lower($name))));

        return hash('sha256', 'name:'.$client.':'.$plain);
    }

    /** Record a sign-in; alerts when the device is new for this person. */
    public function signedIn(User $user, string $name, string $client, ?string $deviceId, ?string $ip, string $baseUrl): void
    {
        $key = self::key($deviceId, $name, $client);
        $device = UserDevice::query()->where('user_id', $user->id)->where('device_key', $key)->first();
        $firstEver = $user->last_login_at === null && ! UserDevice::query()->where('user_id', $user->id)->exists();
        $isNew = $device === null || $device->last_seen_at->lt(now()->subDays(self::FORGET_AFTER_DAYS));

        $device ??= new UserDevice(['tenant_id' => $user->tenant_id, 'user_id' => $user->id, 'device_key' => $key, 'first_seen_at' => now()]);
        $device->fill(['name' => mb_substr($name, 0, 100), 'client' => $client, 'last_ip' => $ip, 'last_seen_at' => now()]);

        if (! $isNew || $firstEver) {
            $device->save();

            return;
        }

        $token = Str::random(48);
        $device->forceFill(['secure_token_hash' => hash('sha256', $token), 'secure_expires_at' => now()->addHours(self::LINK_HOURS)])->save();
        $url = rtrim($baseUrl, '/').'/secure-account?token='.$token;
        $when = now()->timezone('Africa/Johannesburg')->format('j M Y, H:i');
        $this->audit->record('auth.new_device', $user, null, ['device' => $device->name, 'client' => $client], $user);

        try {
            if ($user->email !== null) {
                $user->notify(new NewDeviceSignIn($device->name, $when, $ip, $url));
            } elseif ($user->phone !== null && $this->sms->isConfigured()) {
                $app = MailBrand::current()['name'];
                $this->sms->sendText($user->phone, "{$app}: new sign-in on {$device->name}, {$when}. Not you? Secure your account: {$url}");
            }
        } catch (Throwable $e) {
            // The sign-in itself must not fail because a message could not be sent.
            Log::warning('New-device alert not sent', ['user' => $user->id, 'error' => $e->getMessage()]);
        }
    }

    /**
     * "This wasn't me": signs the account out everywhere, blocks password sign-in until a new password is chosen and
     * tells HQ security. The link works once.
     */
    public function secure(string $token): User
    {
        $device = UserDevice::query()->where('secure_token_hash', hash('sha256', $token))->first();
        if ($device === null || $device->secure_expires_at === null || $device->secure_expires_at->isPast()) {
            throw ValidationException::withMessages(['token' => 'This link has expired or was already used. If you still think someone else is in your account, choose a new password with "Forgot password".']);
        }

        $user = User::query()->findOrFail($device->user_id);
        DB::transaction(function () use ($user, $device): void {
            $user->tokens()->delete();
            if ($user->password !== null) {
                $user->forceFill(['password_locked_at' => now()])->save();
            }
            // Every device must be trusted afresh; the unknown one is forgotten.
            $device->forceFill(['secure_token_hash' => null, 'secure_expires_at' => null])->save();
            $device->delete();
        });
        $this->audit->record('auth.account_secured', $user, null, ['device' => $device->name], $user);

        $to = (string) config('identity.security_alert_email', '');
        if ($to !== '') {
            try {
                Notification::route('mail', $to)->notify(new AccountSecured((string) $user->name, MailBrand::current()['name'], $device->name, $device->last_ip));
            } catch (Throwable $e) {
                Log::warning('Account-secured email to HQ not sent', ['user' => $user->id, 'error' => $e->getMessage()]);
            }
        }

        return $user;
    }
}
