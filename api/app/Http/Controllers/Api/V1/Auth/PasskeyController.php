<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Audit\AuditLogger;
use App\Http\Controllers\Controller;
use App\Identity\Authenticator;
use App\Identity\Passkeys;
use App\Models\Passkey;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** SEC-1c: add, list and remove passkeys (signed in), and sign in with one (public). */
final class PasskeyController extends Controller
{
    public function __construct(private readonly Passkeys $passkeys, private readonly Authenticator $auth, private readonly TenantContext $context) {}

    public function index(Request $request): JsonResponse
    {
        $list = Passkey::query()->where('user_id', $this->user($request)->id)->where('rp_id', $request->getHost())->latest()->get()
            ->map(fn (Passkey $p) => ['id' => $p->id, 'name' => $p->name, 'created_at' => $p->created_at?->toIso8601String(), 'last_used_at' => $p->last_used_at?->toIso8601String()]);

        return response()->json(['data' => $list]);
    }

    public function options(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->passkeys->registerOptions($this->user($request), $request->getHost())]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'client_data_json' => ['required', 'string', 'max:4000'],
            'attestation_object' => ['required', 'string', 'max:20000'],
            'name' => ['nullable', 'string', 'max:100'],
        ]);
        $p = $this->passkeys->register($this->user($request), $request->getHost(), $data['client_data_json'], $data['attestation_object'], (string) ($data['name'] ?? ''));

        return response()->json(['data' => ['id' => $p->id, 'name' => $p->name]], 201);
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $user = $this->user($request);
        $deleted = Passkey::query()->where('user_id', $user->id)->whereKey($id)->delete();
        abort_if($deleted === 0, 404);
        app(AuditLogger::class)->record('auth.passkey_removed', $user, null, ['passkey' => $id]);

        return response()->json(['message' => 'Passkey removed.']);
    }

    public function signInOptions(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->passkeys->signInOptions($request->getHost())]);
    }

    public function signIn(Request $request): JsonResponse
    {
        $data = $request->validate([
            'challenge_id' => ['required', 'string', 'max:64'],
            'id' => ['required', 'string', 'max:512'],
            'client_data_json' => ['required', 'string', 'max:4000'],
            'authenticator_data' => ['required', 'string', 'max:4000'],
            'signature' => ['required', 'string', 'max:2000'],
            'device_name' => ['nullable', 'string', 'max:100'],
            'device_id' => ['nullable', 'string', 'max:64'],
        ]);
        $user = $this->passkeys->signIn($request->getHost(), $data['challenge_id'], $data['id'], $data['client_data_json'], $data['authenticator_data'], $data['signature']);
        // HQ signs in HQ staff only; an academy signs in its own people only (the tenant scope already applies).
        if ($this->context->isPlatform() && $user->tenant_id !== null) {
            throw ValidationException::withMessages(['passkey' => 'This passkey did not work here. Sign in another way, then add a passkey for this address.']);
        }
        if (! $user->isActive()) {
            throw ValidationException::withMessages(['account' => 'This account is disabled. Contact your training provider.']);
        }
        $device = (string) ($data['device_name'] ?? Str::limit((string) $request->userAgent(), 90, '') ?: 'Unknown device');

        // A passkey is both steps: no password and no code.
        return response()->json($this->auth->issueToken($user, $device, 'web', $data['device_id'] ?? null));
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
