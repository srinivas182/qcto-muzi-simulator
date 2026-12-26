<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Identity\ConfirmIdentity;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** SEC-3: "Confirm it's you" before a risky action. */
final class ConfirmIdentityController extends Controller
{
    public function __construct(private readonly ConfirmIdentity $confirm) {}

    public function sendCode(Request $request): JsonResponse
    {
        $this->confirm->sendCode($this->user($request));

        return response()->json(['data' => ['sent' => true]]);
    }

    public function confirm(Request $request): JsonResponse
    {
        $data = $request->validate(['method' => ['required', Rule::in(['password', 'authenticator', 'phone'])], 'secret' => ['required', 'string', 'max:200']]);
        $user = $this->user($request);
        $token = $user->currentAccessToken();
        $this->confirm->confirm($user, $token, $data['method'], $data['secret']);

        return response()->json(['data' => ['confirmed_until' => now()->addMinutes((int) config('identity.confirm_minutes'))->toIso8601String()]]);
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
