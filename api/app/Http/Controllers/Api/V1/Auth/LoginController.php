<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Audit\AuditLogger;
use App\Http\Controllers\Controller;
use App\Identity\AccountLock;
use App\Identity\Authenticator;
use App\Identity\OtpService;
use App\Identity\PhoneNumber;
use App\Models\User;
use App\Security\Threats;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Sign-in: mobile number + one-time code (learners), email + password (staff),
 * and the two-factor challenge that follows when 2FA is on.
 */
final class LoginController extends Controller
{
    public function __construct(
        private readonly OtpService $otp,
        private readonly Authenticator $auth,
        private readonly TenantContext $context,
    ) {}

    /** Always answers the same way, so nobody can test which numbers have accounts. */
    public function requestCode(Request $request): JsonResponse
    {
        $phone = $this->phone($request);
        $channel = null;

        if ($this->users()->where('phone', $phone)->exists()) {
            $channel = $this->otp->send($phone, 'login');
        }

        return response()->json([
            'message' => 'If this number has an account, a code is on its way.',
            'sent_to' => PhoneNumber::mask($phone),
            'channel_hint' => $channel === 'sms' ? 'sms' : 'whatsapp',
        ], 202);
    }

    public function verifyCode(Request $request): JsonResponse
    {
        $phone = $this->phone($request);
        $data = $request->validate(['code' => ['required', 'string', 'max:10']]);

        $user = $this->users()->where('phone', $phone)->first();

        if ($user === null || ! $this->otp->verify($phone, 'login', $data['code'])) {
            app(Threats::class)->record('login_failed', $request->ip(), $user, ['step' => 'phone_code'], Threats::country($request)); // SEC-4
            // OB-11 (Varad #13): say what else can be wrong, without telling a stranger whether the number has an account.
            throw ValidationException::withMessages(['code' => 'That code is not valid or has expired. If this mobile number is not on your account yet, sign in with your email instead.']);
        }

        if ($user->phone_verified_at === null) {
            $user->forceFill(['phone_verified_at' => now()])->save();
        }

        return response()->json($this->auth->complete($user, ...$this->device($request)));
    }

    public function password(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:254'],
            'password' => ['required', 'string', 'max:200'],
        ]);

        $limiterKey = 'login:'.($this->context->tenantId() ?? 'platform').':'.Str::lower($data['email']).'|'.$request->ip();
        $lock = app(AccountLock::class);
        if (($wait = $lock->waiting($this->context->tenantId(), $data['email'])) > 0) { // SEC-2: per account, whatever the IP
            throw ValidationException::withMessages([
                'email' => 'Too many wrong passwords for this account. Try again in '.(int) ceil($wait / 60).' minutes, or sign in with a code to your phone.',
            ])->status(429);
        }
        if (RateLimiter::tooManyAttempts($limiterKey, 5)) {
            throw ValidationException::withMessages([
                'email' => 'Too many attempts. Try again in '.RateLimiter::availableIn($limiterKey).' seconds.',
            ])->status(429);
        }

        $user = $this->users()->whereRaw('lower(email) = ?', [Str::lower($data['email'])])->first();

        if ($user === null || $user->password === null || ! Hash::check($data['password'], $user->password)) {
            RateLimiter::hit($limiterKey, 60);
            $lock->failed($this->context->tenantId(), $data['email'], $user, $request->ip());
            app(Threats::class)->record('login_failed', $request->ip(), $user, ['step' => 'password'], Threats::country($request)); // SEC-4
            app(AuditLogger::class)->record('auth.login_failed', $user, null, ['email' => Str::lower($data['email'])]);
            throw ValidationException::withMessages(['email' => 'The email or password is incorrect.']);
        }

        // SEC-1a: after "This wasn't me", the password works again only once a new one is chosen.
        if ($user->password_locked_at !== null) {
            throw ValidationException::withMessages(['email' => 'For your safety, this password was locked after an unknown sign-in. Choose a new password with "Forgot password".']);
        }

        RateLimiter::clear($limiterKey);
        $lock->succeeded($this->context->tenantId(), $data['email']);

        return response()->json($this->auth->complete($user, ...$this->device($request)));
    }

    public function twoFactor(Request $request): JsonResponse
    {
        $data = $request->validate([
            'challenge_token' => ['required', 'string'],
            'code' => ['nullable', 'string', 'max:10'],
            'recovery_code' => ['nullable', 'string', 'max:20'],
            'remember' => ['nullable', 'boolean'], // SEC-1b: "Trust this device"
        ]);

        return response()->json($this->auth->completeChallenge($data['challenge_token'], $data['code'] ?? null, $data['recovery_code'] ?? null, (bool) ($data['remember'] ?? false)));
    }

    /** @return Builder<User> */
    private function users(): Builder
    {
        // In HQ (platform) context only HQ staff may sign in; in a tenant, the tenant scope applies.
        return User::query()->when($this->context->isPlatform(), fn (Builder $q) => $q->whereNull('tenant_id'));
    }

    private function phone(Request $request): string
    {
        $request->validate(['phone' => ['required', 'string', 'max:25']]);
        $phone = PhoneNumber::normalise((string) $request->input('phone'));

        if ($phone === null) {
            throw ValidationException::withMessages(['phone' => 'Enter a valid mobile number, e.g. 082 123 4567. For a number outside South Africa, start with its country code, e.g. +91 98765 43210.']);
        }

        return $phone;
    }

    /** SEC-1d option A: a learner on a new phone confirms their date of birth or a code from their facilitator. */
    public function deviceCheck(Request $request): JsonResponse
    {
        $data = $request->validate([
            'challenge_token' => ['required', 'string', 'max:100'],
            'date_of_birth' => ['nullable', 'date_format:Y-m-d'],
            'class_code' => ['nullable', 'string', 'max:12'],
        ]);

        return response()->json($this->auth->completeDeviceCheck($data['challenge_token'], $data['date_of_birth'] ?? null, $data['class_code'] ?? null));
    }

    /** @return array{0: string, 1: string, 2: string|null, 3: string|null} device name, client type, the device's own id (SEC-1a) and its trust value (SEC-1b) */
    private function device(Request $request): array
    {
        $client = $request->input('client') === 'mobile' ? 'mobile' : 'web';
        $device = (string) ($request->input('device_name') ?: Str::limit((string) $request->userAgent(), 90, '') ?: 'Unknown device');
        $id = $request->input('device_id');

        $trust = $request->input('trust_token');

        return [$device, $client, is_string($id) ? mb_substr($id, 0, 64) : null, is_string($trust) ? mb_substr($trust, 0, 100) : null];
    }
}
