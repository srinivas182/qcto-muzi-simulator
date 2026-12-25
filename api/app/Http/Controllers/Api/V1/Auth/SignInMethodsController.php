<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Audit\AuditLogger;
use App\Http\Controllers\Controller;
use App\Identity\KnownDevices;
use App\Identity\OtpService;
use App\Identity\PasswordRules;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * OB-5c (Srini, 20 Dec 2026): anyone signed in can set or change their password and add or change their email
 * (confirmed with a code sent to that email), so a learner who signs in with a phone code can also sign in with
 * email and password, and reset it by email.
 */
final class SignInMethodsController extends Controller
{
    public function __construct(private readonly OtpService $otp, private readonly AuditLogger $audit) {}

    public function show(Request $request): JsonResponse
    {
        $u = $this->user($request);

        return response()->json(['data' => ['email' => $u->email, 'phone' => $u->phone, 'has_password' => $u->password !== null]]);
    }

    public function password(Request $request): JsonResponse
    {
        $u = $this->user($request);
        $data = $request->validate(['current_password' => ['nullable', 'string', 'max:200'], 'password' => ['required', 'string', PasswordRules::rule()]]);
        if ($u->password !== null && ! Hash::check((string) ($data['current_password'] ?? ''), $u->password)) {
            throw ValidationException::withMessages(['current_password' => 'Your current password is not right.']);
        }
        $first = $u->password === null;
        $u->forceFill(['password' => $data['password'], 'password_locked_at' => null])->save();
        // Other devices are signed out when a password is changed; this one stays signed in.
        $current = $request->user()?->currentAccessToken();
        $u->tokens()->when($current instanceof PersonalAccessToken, fn ($q) => $q->whereKeyNot($current->getKey()))->delete();
        app(KnownDevices::class)->forgetTrust($u); // SEC-1b
        $this->audit->record($first ? 'auth.password_set' : 'auth.password_changed', $u, null, [], $u);

        return response()->json(['data' => ['has_password' => true]]);
    }

    public function emailCode(Request $request): JsonResponse
    {
        $u = $this->user($request);
        $email = $this->freeEmail($request, $u);
        $this->otp->sendEmail($email, 'email-change:'.$u->id);

        return response()->json(['data' => ['sent_to' => $email]], 202);
    }

    public function email(Request $request): JsonResponse
    {
        $u = $this->user($request);
        $email = $this->freeEmail($request, $u);
        $code = (string) $request->validate(['code' => ['required', 'string', 'max:10']])['code'];
        if (! $this->otp->verify($email, 'email-change:'.$u->id, $code)) {
            throw ValidationException::withMessages(['code' => 'That code is not right, or it has expired. Ask for a new one.']);
        }
        $u->forceFill(['email' => $email, 'email_verified_at' => now()])->save();
        $this->audit->record('auth.email_changed', $u, null, [], $u);

        return response()->json(['data' => ['email' => $email]]);
    }

    private function freeEmail(Request $request, User $u): string
    {
        $email = mb_strtolower(trim((string) $request->validate(['email' => ['required', 'email', 'max:254']])['email']));
        $taken = User::query()->whereRaw('lower(email) = ?', [$email])->whereKeyNot($u->id)
            ->where(fn ($q) => $u->tenant_id === null ? $q->whereNull('tenant_id') : $q->where('tenant_id', $u->tenant_id))->exists();
        if ($taken) {
            throw ValidationException::withMessages(['email' => 'This email is already used by another account here.']);
        }

        return $email;
    }

    private function user(Request $request): User
    {
        /** @var User $u */
        $u = $request->user();

        return $u;
    }
}
