<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Identity\TwoStepPolicy;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * SEC-1d: once two-step sign-in is required and the grace period is over, staff who have not set it up can only reach
 * their account pages (sign-in methods, passkeys, two-step set-up, sign out), which sit outside this middleware.
 */
final class EnsureTwoStepSetUp
{
    public function __construct(private readonly TwoStepPolicy $policy) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user instanceof User && ! $user->isSupportViewer() && $this->policy->isBlocked($user)) {
            return response()->json(['message' => 'Set up two-step sign-in to continue: add a passkey or an authenticator app on My account.', 'code' => 'two_step_required'], 403);
        }

        return $next($request);
    }
}
