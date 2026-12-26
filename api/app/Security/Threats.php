<?php

declare(strict_types=1);

namespace App\Security;

use App\Models\User;
use App\Notifications\SecurityAlert;
use App\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * SEC-4 (Srini, 26 Dec 2026): the attack watch. It records what looks like an attack, blocks an address for a while
 * when it crosses a line (many wrong sign-ins, scanning, attack paths), and emails the security address
 * (SECURITY_ALERT_EMAIL) once per kind and address an hour. Blocks expire by themselves; HQ can lift one early.
 * Counts and addresses only: no passwords, codes or learner data.
 */
final class Threats
{
    public function __construct(private readonly TenantContext $context) {}

    /** @param array<string, mixed> $detail */
    public function record(string $kind, ?string $ip, ?User $user = null, array $detail = [], ?string $country = null): void
    {
        $tenant = $this->context->tenantId() ?? $user?->tenant_id;
        $this->context->runAs(null, fn () => DB::table('security_events')->insert([
            'id' => (string) Str::uuid(), 'tenant_id' => $tenant, 'kind' => $kind, 'ip' => $ip, 'country' => $country,
            'user_id' => $user?->id, 'detail' => $detail === [] ? null : json_encode($detail), 'created_at' => now(),
        ]), platform: true);
        if ($ip === null || self::allowed($ip)) {
            return;
        }
        $rule = config("security.rules.{$kind}");
        if (is_array($rule) && isset($rule['max'])) {
            $key = "threat:{$kind}:{$ip}";
            Cache::add($key, 0, now()->addMinutes((int) $rule['minutes']));
            if (Cache::increment($key) === (int) $rule['max']) {
                $this->block($ip, $kind, (int) $rule['block_minutes']);
            }
        } elseif (is_array($rule) && isset($rule['block_minutes'])) {
            $this->block($ip, $kind, (int) $rule['block_minutes']);
        }
        if (in_array($kind, ['account_locked', 'impossible_travel', 'virus', 'scanner_down'], true)) {
            $this->alert($kind, $ip, $detail + ['user' => $user?->email]);
        }
    }

    /** A "not found" answer (404, 405): counted only (no database row), blocked when it looks like a scan. */
    public function refused(string $ip): void
    {
        $rule = (array) config('security.rules.refused');
        if (self::allowed($ip)) {
            return;
        }
        $key = 'threat:refused:'.$ip;
        Cache::add($key, 0, now()->addMinutes((int) $rule['minutes']));
        if (Cache::increment($key) === (int) $rule['max']) {
            $this->block($ip, 'scanning', (int) $rule['block_minutes']);
        }
    }

    public function block(string $ip, string $reason, int $minutes): void
    {
        if (self::allowed($ip)) {
            return;
        }
        $until = now()->addMinutes($minutes);
        Cache::put(self::blockKey($ip), $until->getTimestamp(), $until);
        DB::table('ip_blocks')->insert(['id' => (string) Str::uuid(), 'ip' => $ip, 'reason' => $reason, 'until' => $until, 'created_at' => now(), 'updated_at' => now()]);
        $this->context->runAs(null, fn () => DB::table('security_events')->insert([
            'id' => (string) Str::uuid(), 'tenant_id' => null, 'kind' => 'blocked', 'ip' => $ip, 'country' => null, 'user_id' => null,
            'detail' => json_encode(['reason' => $reason, 'minutes' => $minutes]), 'created_at' => now(),
        ]), platform: true);
        $this->alert('blocked', $ip, ['reason' => $reason, 'minutes' => $minutes]);
    }

    public function lift(string $ip, User $by): void
    {
        Cache::forget(self::blockKey($ip));
        DB::table('ip_blocks')->where('ip', $ip)->whereNull('lifted_at')->where('until', '>', now())->update(['lifted_at' => now(), 'lifted_by' => $by->id, 'updated_at' => now()]);
    }

    public static function isBlocked(string $ip): bool
    {
        return ! self::allowed($ip) && Cache::has(self::blockKey($ip));
    }

    public static function allowed(string $ip): bool
    {
        $list = (array) config('security.allow_ips');

        return $list !== [] && IpUtils::checkIp($ip, $list);
    }

    /** The visitor's country from Cloudflare, only when the request really came through Cloudflare. */
    public static function country(Request $request): ?string
    {
        $c = strtoupper((string) $request->header('CF-IPCountry'));

        return $request->isFromTrustedProxy() && preg_match('/^[A-Z]{2}$/', $c) === 1 && $c !== 'XX' ? $c : null;
    }

    /**
     * A sign-in from a country this person has not signed in from in 90 days is recorded; two countries within two
     * hours is "impossible travel" (alert to the security address).
     */
    public function signedIn(User $user, Request $request): void
    {
        $country = self::country($request);
        if ($country === null) {
            return;
        }
        $previous = $this->context->runAs(null, fn () => DB::table('security_events')->where('user_id', $user->id)->where('kind', 'sign_in')
            ->where('created_at', '>', now()->subDays(90))->orderByDesc('created_at')->get(['country', 'created_at']), platform: true);
        $this->record('sign_in', $request->ip(), $user, [], $country);
        $last = $previous->first();
        if ($last !== null && $last->country !== $country && now()->subMinutes((int) config('security.travel_minutes'))->lt($last->created_at)) {
            $this->record('impossible_travel', $request->ip(), $user, ['from' => $last->country, 'to' => $country], $country);
        } elseif ($previous->isNotEmpty() && ! $previous->contains('country', $country)) {
            $this->record('new_country', $request->ip(), $user, ['country' => $country], $country);
        }
    }

    /** @param array<string, mixed> $detail */
    private function alert(string $kind, ?string $ip, array $detail): void
    {
        $to = (string) config('identity.security_alert_email');
        if ($to === '' || ! Cache::add("threat-alert:{$kind}:{$ip}", 1, now()->addHour())) {
            return;
        }
        Notification::route('mail', $to)->notify(new SecurityAlert($kind, $ip, $detail));
    }

    private static function blockKey(string $ip): string
    {
        return 'ip-block:'.$ip;
    }
}
