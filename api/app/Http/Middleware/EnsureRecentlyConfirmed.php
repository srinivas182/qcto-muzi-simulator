<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Identity\ConfirmIdentity;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/** SEC-3: a risky action answers 428 "confirm it's you" unless this sign-in confirmed within the last 15 minutes. */
final class EnsureRecentlyConfirmed
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $token = $user instanceof User ? $user->currentAccessToken() : null;
        if ($user instanceof User && $token instanceof PersonalAccessToken && ! ConfirmIdentity::fresh($token)) {
            return response()->json([
                'message' => "Confirm it's you to continue.", 'code' => 'confirm_needed', 'methods' => ConfirmIdentity::methods($user),
            ], 428);
        }

        return $next($request);
    }
}
