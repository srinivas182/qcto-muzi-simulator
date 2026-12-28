<?php

declare(strict_types=1);

namespace App\Notify;

/** PUSH-1: a push address must be https on one of the browsers' own push services (config push.hosts). */
final class PushAddress
{
    public static function allowed(string $endpoint): bool
    {
        $p = parse_url($endpoint);
        if (! is_array($p) || ($p['scheme'] ?? '') !== 'https' || isset($p['port']) || isset($p['user']) || ! isset($p['host'])) {
            return false;
        }
        $host = strtolower($p['host']);
        foreach ((array) config('push.hosts') as $allowed) {
            $allowed = (string) $allowed;
            if ($host === $allowed || (str_starts_with($allowed, '*.') && str_ends_with($host, substr($allowed, 1)))) {
                return true;
            }
        }

        return false;
    }
}
