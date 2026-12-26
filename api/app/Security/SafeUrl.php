<?php

declare(strict_types=1);

namespace App\Security;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * SEC-7 (OWASP API7, server-side request forgery): fetching an address someone typed in (an academy's logo URL) must
 * never reach the server's own network: localhost, private ranges, cloud metadata (169.254.169.254) or the internal
 * containers. Only https, only public addresses, no redirects, and the connection is pinned to the address that was
 * checked, so a name that changes its answer between the check and the fetch (DNS rebinding) cannot slip through.
 */
final class SafeUrl
{
    /**
     * The public addresses an https URL points to, or [] when it is not safe to fetch.
     *
     * @return list<string>
     */
    public static function publicAddresses(string $url): array
    {
        $parts = parse_url($url);
        if (! is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || ! isset($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            return [];
        }
        if (isset($parts['port']) && $parts['port'] !== 443) {
            return [];
        }
        $host = trim($parts['host'], '[]');
        $ips = filter_var($host, FILTER_VALIDATE_IP) !== false ? [$host] : self::resolve($host);
        if ($ips === []) {
            return [];
        }
        foreach ($ips as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                return [];
            }
        }

        return $ips;
    }

    /** GET an https URL safely; null when it is not safe or does not answer. */
    public static function get(string $url, int $timeout = 5): ?Response
    {
        $ips = self::publicAddresses($url);
        if ($ips === []) {
            return null;
        }
        $host = trim((string) parse_url($url, PHP_URL_HOST), '[]');
        try {
            return Http::timeout($timeout)->withOptions([
                'allow_redirects' => false,
                'curl' => [CURLOPT_RESOLVE => [$host.':443:'.(str_contains($ips[0], ':') ? '['.$ips[0].']' : $ips[0])]],
            ])->get($url);
        } catch (Throwable) {
            return null;
        }
    }

    /** @return list<string> */
    private static function resolve(string $host): array
    {
        $records = @dns_get_record($host, DNS_A | DNS_AAAA);
        if (! is_array($records)) {
            return [];
        }
        $ips = [];
        foreach ($records as $r) {
            $ip = $r['ip'] ?? $r['ipv6'] ?? null;
            if (is_string($ip)) {
                $ips[] = $ip;
            }
        }

        return $ips;
    }
}
