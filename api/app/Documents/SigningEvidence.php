<?php

declare(strict_types=1);

namespace App\Documents;

use App\Identity\PhoneNumber;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * 5c-S (Srini, 20 Dec 2026): the record kept for every electronic signature on the platform: the moment to the
 * second, the IP address and device, the phone's location when the signer shared it (or why not), how the signer
 * proved who they are, and which app they used. Printed under each signature on screen and in every PDF.
 *
 * Location is asked for at every signature but never required: GPS indoors can be unavailable, and a signature
 * must not fail because of it. The record then says so.
 *
 * @phpstan-type Evidence array{at: string, ip: string|null, device: string|null, lat: float|null, lng: float|null, accuracy_m: int|null, location: string, method: string, proof: string|null, app: string}
 */
final class SigningEvidence
{
    public const LOCATIONS = ['shared', 'denied', 'unavailable'];

    public const METHODS = ['phone_code' => 'one-time code to', 'email_code' => 'one-time code to', 'signed_in' => 'signed in as', 'link_code' => 'signing link and one-time code to'];

    /** @return array<string, list<mixed>> validation rules for the location a signing screen sends */
    public static function rules(): array
    {
        return [
            'latitude' => ['nullable', 'numeric', 'between:-90,90'], 'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'accuracy' => ['nullable', 'numeric', 'min:0', 'max:100000'], 'location' => ['nullable', 'in:shared,denied,unavailable'],
        ];
    }

    /**
     * @param  array<string, mixed>  $in  latitude, longitude, accuracy, location (from the signing screen)
     * @return Evidence
     */
    public static function capture(?Request $request, array $in, string $method, ?string $proof = null): array
    {
        $lat = isset($in['latitude']) && is_numeric($in['latitude']) ? round((float) $in['latitude'], 5) : null;
        $lng = isset($in['longitude']) && is_numeric($in['longitude']) ? round((float) $in['longitude'], 5) : null;
        $located = $lat !== null && $lng !== null;
        $status = $located ? 'shared' : (in_array($in['location'] ?? null, ['denied', 'unavailable'], true) ? (string) $in['location'] : 'unavailable');
        $agent = (string) ($request?->userAgent() ?? '');

        return [
            'at' => now()->utc()->format('Y-m-d\TH:i:s\Z'), 'ip' => $request?->ip(), 'device' => $agent !== '' ? self::device($agent) : null,
            'lat' => $lat, 'lng' => $lng, 'accuracy_m' => $located && isset($in['accuracy']) && is_numeric($in['accuracy']) ? (int) round((float) $in['accuracy']) : null,
            'location' => $status, 'method' => array_key_exists($method, self::METHODS) ? $method : 'signed_in', 'proof' => $proof,
            'app' => str_contains($agent, 'SimuWorkApp') || str_contains($agent, 'Expo') ? 'mobile app' : 'web',
        ];
    }

    /**
     * The printed line: "Signed electronically 20 Dec 2026, 17:39:52 SAST · IP 102.xx.xx.10 · Location -26.24000,
     * 27.91000 (±30 m) · Chrome on Android · one-time code to +27 •• ••• 4567".
     *
     * @param  array<string, mixed>|null  $e
     */
    public static function line(?array $e, string $verb = 'Signed', ?Carbon $fallbackAt = null, ?string $fallbackIp = null): string
    {
        $at = isset($e['at']) ? Carbon::parse((string) $e['at']) : $fallbackAt;
        $parts = [$verb.' electronically'.($at !== null ? ' '.$at->copy()->tz((string) config('app.display_timezone'))->format('j M Y, H:i:s').' SAST' : '')];
        $ip = $e['ip'] ?? $fallbackIp;
        if (is_string($ip) && $ip !== '') {
            $parts[] = 'IP '.self::maskIp($ip);
        }
        if ($e !== null && ($e['location'] ?? null) === 'none') {
            // An academy's signature applied when a document is issued: who issued it is the record, not a place.
            $parts[] = trim('issued by '.($e['proof'] ?? 'the academy'));
            if (! empty($e['device'])) {
                $parts[] = (string) $e['device'];
            }

            return implode(' · ', $parts);
        }
        if ($e !== null) {
            $parts[] = ($e['location'] ?? null) === 'shared' && isset($e['lat'], $e['lng'])
                ? sprintf('Location %.5f, %.5f', $e['lat'], $e['lng']).(isset($e['accuracy_m']) ? ' (±'.$e['accuracy_m'].' m)' : '')
                : (($e['location'] ?? null) === 'denied' ? 'Location not shared by the signer' : 'Location not available');
            if (! empty($e['device'])) {
                $parts[] = (string) $e['device'];
            }
            $how = self::METHODS[$e['method'] ?? 'signed_in'] ?? 'signed in as';
            $parts[] = trim($how.' '.($e['proof'] ?? ''));
        }

        return implode(' · ', array_filter($parts, fn ($p) => $p !== ''));
    }

    /**
     * A map link for staff (never on the public check page).
     *
     * @param  array<string, mixed>|null  $e
     */
    public static function mapUrl(?array $e): ?string
    {
        return isset($e['lat'], $e['lng']) ? sprintf('https://www.openstreetmap.org/?mlat=%.5f&mlon=%.5f#map=17/%.5f/%.5f', $e['lat'], $e['lng'], $e['lat'], $e['lng']) : null;
    }

    /** 102.34.56.10 → 102.xx.xx.10; IPv6 keeps its first and last groups. */
    public static function maskIp(string $ip): string
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $p = explode('.', $ip);

            return $p[0].'.xx.xx.'.$p[3];
        }
        $g = explode(':', $ip);

        return $g[0].':…:'.end($g);
    }

    /** "Chrome on Android", "Safari on iPhone", "Edge on Windows". */
    public static function device(string $agent): string
    {
        $browser = match (true) {
            str_contains($agent, 'Edg/') => 'Edge', str_contains($agent, 'SamsungBrowser') => 'Samsung Internet', str_contains($agent, 'OPR/') => 'Opera',
            str_contains($agent, 'Firefox/') => 'Firefox', str_contains($agent, 'Chrome/') => 'Chrome', str_contains($agent, 'Safari/') => 'Safari',
            str_contains($agent, 'SimuWorkApp') || str_contains($agent, 'Expo') => 'the mobile app', default => 'a browser',
        };
        $os = match (true) {
            str_contains($agent, 'Android') => 'Android', str_contains($agent, 'iPhone') => 'iPhone', str_contains($agent, 'iPad') => 'iPad',
            str_contains($agent, 'Windows') => 'Windows', str_contains($agent, 'Mac OS') => 'Mac', str_contains($agent, 'Linux') => 'Linux', default => null,
        };

        return $os !== null ? "{$browser} on {$os}" : $browser;
    }

    /** How a signed-in person is named on the record: "Nomvula Dube (+27 •• ••• 4567)". */
    public static function who(User $u): string
    {
        $contact = $u->phone !== null ? PhoneNumber::mask($u->phone) : ($u->email !== null ? self::maskEmail($u->email) : null);

        return trim($u->name.($contact !== null ? " ({$contact})" : ''));
    }

    /** srini@rightally.io → s•••i@rightally.io */
    public static function maskEmail(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return (mb_strlen($local) <= 2 ? mb_substr($local, 0, 1).'•' : mb_substr($local, 0, 1).'•••'.mb_substr($local, -1)).'@'.$domain;
    }

    /**
     * The record for the academy's signature on a document issued now, by the person signed in (or the system).
     *
     * @return array<string, mixed>
     */
    public static function issued(?User $by): array
    {
        $req = app()->runningInConsole() ? null : request();

        return ['location' => 'none'] + self::capture($req, [], 'signed_in', $by !== null ? self::who($by) : 'the academy (automatic)');
    }
}
