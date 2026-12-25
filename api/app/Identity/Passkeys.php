<?php

declare(strict_types=1);

namespace App\Identity;

use App\Audit\AuditLogger;
use App\Models\Passkey;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use lbuchs\WebAuthn\Binary\ByteBuffer;
use lbuchs\WebAuthn\WebAuthn;
use lbuchs\WebAuthn\WebAuthnException;

/**
 * SEC-1c (approved by Srini, 25 Dec 2026): passkeys on the web, with the WebAuthn standard. A passkey counts as both
 * sign-in steps (something you have, unlocked by your face, fingerprint or screen lock), so no password or code is
 * needed. Passkeys are made for one address (the academy's subdomain, its own domain, or HQ) and only work there.
 * Challenges live 5 minutes and are used once.
 */
final class Passkeys
{
    private const CHALLENGE_MINUTES = 5;

    public function __construct(private readonly AuditLogger $audit) {}

    /** The options for navigator.credentials.create(), for a signed-in person adding a passkey. */
    public function registerOptions(User $user, string $host): object
    {
        $wa = $this->webAuthn($host);
        $exclude = Passkey::query()->where('user_id', $user->id)->pluck('credential_id')
            ->map(fn (string $id) => ByteBuffer::fromBase64Url($id)->getBinaryString())->all();
        $label = (string) ($user->email ?? $user->phone ?? $user->name);
        $args = $wa->getCreateArgs((string) $user->id, $label, (string) $user->name, 60, true, true, null, $exclude);
        Cache::put($this->key('reg', (string) $user->id), $wa->getChallenge()->getBinaryString(), now()->addMinutes(self::CHALLENGE_MINUTES));

        return $args;
    }

    /** Save a new passkey from the browser's answer. */
    public function register(User $user, string $host, string $clientDataJSON, string $attestationObject, string $name): Passkey
    {
        $challenge = Cache::pull($this->key('reg', (string) $user->id));
        if (! is_string($challenge)) {
            throw ValidationException::withMessages(['passkey' => 'That took too long. Try adding the passkey again.']);
        }
        try {
            $data = $this->webAuthn($host)->processCreate(self::bin($clientDataJSON), self::bin($attestationObject), $challenge, true, true, false);
        } catch (WebAuthnException $e) {
            throw ValidationException::withMessages(['passkey' => 'This device could not make a passkey. Try again, or use your authenticator app.']);
        }

        $passkey = Passkey::query()->create([
            'tenant_id' => $user->tenant_id,
            'user_id' => $user->id,
            'credential_id' => self::b64url((string) $data->credentialId),
            'public_key' => (string) $data->credentialPublicKey,
            'sign_count' => (int) ($data->signatureCounter ?? 0),
            'rp_id' => $host,
            'name' => mb_substr(trim($name) !== '' ? trim($name) : 'Passkey', 0, 100),
        ]);
        $this->audit->record('auth.passkey_added', $user, null, ['name' => $passkey->name], $user);

        return $passkey;
    }

    /**
     * The options for navigator.credentials.get() at sign-in. No account is named (the passkey picks the person), so
     * nobody can find out whether an email or number has an account here.
     *
     * @return array{challenge_id: string, options: object}
     */
    public function signInOptions(string $host): array
    {
        $wa = $this->webAuthn($host);
        $args = $wa->getGetArgs([], 60, true, true, true, true, true, true);
        $id = Str::random(40);
        Cache::put($this->key('get', $id), $wa->getChallenge()->getBinaryString(), now()->addMinutes(self::CHALLENGE_MINUTES));

        return ['challenge_id' => $id, 'options' => $args];
    }

    /** Check the browser's answer and return the person it belongs to. */
    public function signIn(string $host, string $challengeId, string $credentialId, string $clientDataJSON, string $authenticatorData, string $signature): User
    {
        $challenge = Cache::pull($this->key('get', $challengeId));
        $fail = fn () => ValidationException::withMessages(['passkey' => 'This passkey did not work here. Sign in another way, then add a passkey for this address.']);
        if (! is_string($challenge)) {
            throw $fail();
        }
        $passkey = Passkey::query()->where('credential_id', $credentialId)->where('rp_id', $host)->first();
        if ($passkey === null) {
            throw $fail();
        }
        $wa = $this->webAuthn($host);
        try {
            $wa->processGet(self::bin($clientDataJSON), self::bin($authenticatorData), self::bin($signature), $passkey->public_key, $challenge, $passkey->sign_count, true, true);
        } catch (WebAuthnException) {
            throw $fail();
        }

        $user = User::query()->find($passkey->user_id);
        if ($user === null) {
            throw $fail();
        }
        $passkey->forceFill(['sign_count' => (int) ($wa->getSignatureCounter() ?? $passkey->sign_count), 'last_used_at' => now()])->save();
        $this->audit->record('auth.passkey_used', $user, null, ['name' => $passkey->name], $user);

        return $user;
    }

    private function webAuthn(string $host): WebAuthn
    {
        return new WebAuthn((string) config('app.name', 'SimuWork'), $host, null, true);
    }

    private function key(string $kind, string $id): string
    {
        return 'passkey:'.$kind.':'.hash('sha256', $id);
    }

    /** base64url text from the browser to bytes. */
    private static function bin(string $b64url): string
    {
        return ByteBuffer::fromBase64Url($b64url)->getBinaryString();
    }

    public static function b64url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
