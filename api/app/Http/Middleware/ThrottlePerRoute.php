<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Illuminate\Routing\Middleware\ThrottleRequests;

/**
 * "throttle:N,M" per action, not per person (story run, 29 Dec 2026).
 *
 * Laravel counts every throttled request of a user in one shared counter, so a facilitator's register polling, photo
 * uploads and records used up the 20-a-minute limit of "add a practical task" and the class saw "Too Many Attempts."
 * Each route now has its own counter, which is what each limit was written to mean.
 */
final class ThrottlePerRoute extends ThrottleRequests
{
    protected function resolveRequestSignature($request)
    {
        $route = $request->route();
        $action = $route === null ? '' : $request->method().' '.($route->getName() ?? $route->uri());

        return sha1(parent::resolveRequestSignature($request).'|'.$action);
    }
}
