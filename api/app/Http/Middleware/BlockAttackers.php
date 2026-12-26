<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Security\Threats;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * SEC-4: refuses addresses the attack watch has blocked (for an hour, or a day for attack paths), and counts "not found"
 * answers so a scan gets blocked. Allowed addresses (SECURITY_ALLOW_IPS) are never blocked.
 */
final class BlockAttackers
{
    public function __construct(private readonly Threats $threats) {}

    public function handle(Request $request, Closure $next): Response
    {
        $ip = (string) $request->ip();
        if ($ip !== '' && self::safely(fn (): bool => Threats::isBlocked($ip))) {
            return response()->json(['message' => 'Too many suspicious requests came from your network. Try again later.'], 403)->header('Retry-After', '3600');
        }
        $response = $next($request);
        if ($ip !== '' && in_array($response->getStatusCode(), [404, 405], true)) {
            self::safely(function () use ($ip): bool {
                $this->threats->refused($ip);

                return true;
            });
        }

        return $response;
    }

    /** If the cache is down the platform keeps working (and /health reports it); the watch simply pauses. */
    private static function safely(callable $check): bool
    {
        try {
            return (bool) $check();
        } catch (\Throwable) {
            return false;
        }
    }
}
