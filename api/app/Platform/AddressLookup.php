<?php

declare(strict_types=1);

namespace App\Platform;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Srini, 20 Dec 2026: South African address suggestions while typing (sign-up billing address and other forms).
 * Providers, tried in order: Geoapify and LocationIQ when HQ adds their (free-tier) keys, then Photon (OpenStreetMap
 * data, free, no key) unless HQ switches it off. Nothing found, or a provider down: the person types the address.
 * OpenStreetMap's own Nominatim service is not used: its policy does not allow search-as-you-type.
 */
final class AddressLookup
{
    public const SETTING_PHOTON = 'address.photon_off'; // "1" when HQ switches the free OpenStreetMap lookup off

    public const SETTING_GEOAPIFY = 'address.geoapify_key';

    public const SETTING_LOCATIONIQ = 'address.locationiq_key';

    public const PROVINCES = ['Eastern Cape', 'Free State', 'Gauteng', 'KwaZulu-Natal', 'Limpopo', 'Mpumalanga', 'North West', 'Northern Cape', 'Western Cape'];

    public function __construct(private readonly PlatformSettings $settings) {}

    /** @return list<string> the providers that will be asked, in order */
    public function providers(): array
    {
        return array_values(array_filter([
            filled($this->settings->get(self::SETTING_GEOAPIFY)) ? 'geoapify' : null,
            filled($this->settings->get(self::SETTING_LOCATIONIQ)) ? 'locationiq' : null,
            $this->settings->get(self::SETTING_PHOTON) === '1' ? null : 'photon',
        ]));
    }

    public function enabled(): bool
    {
        return $this->providers() !== [];
    }

    /**
     * @return list<array{label: string, line1: string, line2: string|null, city: string|null, province: string|null, postal_code: string|null, lat: float|null, lng: float|null}>
     */
    public function search(string $query): array
    {
        $q = trim(preg_replace('/\s+/', ' ', $query) ?? '');
        if (mb_strlen($q) < 3 || mb_strlen($q) > 120) {
            return [];
        }

        return Cache::remember('address:'.sha1(implode(',', $this->providers()).'|'.mb_strtolower($q)), 86400, function () use ($q): array {
            foreach ($this->providers() as $provider) {
                try {
                    $found = match ($provider) {
                        'geoapify' => $this->geoapify($q),
                        'locationiq' => $this->locationiq($q),
                        default => $this->photon($q),
                    };
                } catch (Throwable) {
                    $found = []; // a provider down never blocks the form
                }
                if ($found !== []) {
                    return $found;
                }
            }

            return [];
        });
    }

    /** @return list<array<string, string|float|null>> */
    private function photon(string $q): array
    {
        $r = Http::timeout(4)->withHeaders(['User-Agent' => (string) config('app.name').' address lookup'])
            ->get('https://photon.komoot.io/api/', ['q' => $q, 'limit' => 6, 'lang' => 'en', 'bbox' => '16.3,-35.0,33.0,-22.0']);
        $out = [];
        foreach ((array) $r->json('features', []) as $f) {
            $p = (array) ($f['properties'] ?? []);
            if (strtoupper((string) ($p['countrycode'] ?? '')) !== 'ZA') {
                continue;
            }
            $c = (array) ($f['geometry']['coordinates'] ?? []);
            $out[] = $this->row($p['housenumber'] ?? null, $p['street'] ?? ($p['name'] ?? null), $p['district'] ?? ($p['locality'] ?? null), $p['city'] ?? ($p['county'] ?? null), $p['state'] ?? null, $p['postcode'] ?? null, $c[1] ?? null, $c[0] ?? null);
        }

        return $this->clean($out);
    }

    /** @return list<array<string, string|float|null>> */
    private function geoapify(string $q): array
    {
        $r = Http::timeout(4)->get('https://api.geoapify.com/v1/geocode/autocomplete', ['text' => $q, 'filter' => 'countrycode:za', 'format' => 'json', 'limit' => 6,
            'apiKey' => (string) $this->settings->get(self::SETTING_GEOAPIFY)]);

        return $this->clean(array_map(fn ($a) => $this->row($a['housenumber'] ?? null, $a['street'] ?? null, $a['suburb'] ?? ($a['district'] ?? null), $a['city'] ?? null, $a['state'] ?? null, $a['postcode'] ?? null, $a['lat'] ?? null, $a['lon'] ?? null),
            (array) $r->json('results', [])));
    }

    /** @return list<array<string, string|float|null>> */
    private function locationiq(string $q): array
    {
        $r = Http::timeout(4)->get('https://api.locationiq.com/v1/autocomplete', ['q' => $q, 'countrycodes' => 'za', 'limit' => 6, 'normalizecity' => 1, 'format' => 'json',
            'key' => (string) $this->settings->get(self::SETTING_LOCATIONIQ)]);
        $rows = $r->successful() && array_is_list((array) $r->json()) ? (array) $r->json() : [];

        return $this->clean(array_map(function ($x) {
            $a = (array) ($x['address'] ?? []);

            return $this->row($a['house_number'] ?? null, $a['road'] ?? ($a['name'] ?? null), $a['suburb'] ?? ($a['neighbourhood'] ?? null), $a['city'] ?? ($a['town'] ?? null), $a['state'] ?? null, $a['postcode'] ?? null, $x['lat'] ?? null, $x['lon'] ?? null);
        }, $rows));
    }

    /** @return array<string, string|float|null> */
    private function row(mixed $number, mixed $street, mixed $suburb, mixed $city, mixed $state, mixed $postcode, mixed $lat = null, mixed $lng = null): array
    {
        $line1 = trim(trim((string) $number).' '.trim((string) $street));
        $postal = preg_match('/^\d{4}$/', trim((string) $postcode)) === 1 ? trim((string) $postcode) : null;
        $province = $this->province((string) $state);
        $suburb = filled($suburb) && $suburb !== $city ? trim((string) $suburb) : null;
        $label = implode(', ', array_filter([$line1, $suburb, filled($city) ? trim((string) $city) : null, $province, $postal]));

        // The point on the map (centres use it for the attendance check-in radius).
        $lat = is_numeric($lat) && (float) $lat >= -35.5 && (float) $lat <= -21.5 ? round((float) $lat, 6) : null;
        $lng = is_numeric($lng) && (float) $lng >= 16 && (float) $lng <= 33.5 ? round((float) $lng, 6) : null;

        return ['label' => $label, 'line1' => $line1, 'line2' => $suburb, 'city' => filled($city) ? trim((string) $city) : null, 'province' => $province, 'postal_code' => $postal,
            'lat' => $lat !== null && $lng !== null ? $lat : null, 'lng' => $lat !== null && $lng !== null ? $lng : null];
    }

    private function province(string $state): ?string
    {
        $s = mb_strtolower(str_replace(['-', ' province'], [' ', ''], trim($state)));
        foreach (self::PROVINCES as $p) {
            if (mb_strtolower(str_replace('-', ' ', $p)) === $s) {
                return $p;
            }
        }

        return match ($s) {
            'kzn', 'natal' => 'KwaZulu-Natal', 'north west province', 'north-west' => 'North West', default => null,
        };
    }

    /**
     * @param  list<array<string, string|float|null>>  $rows
     * @return list<array{label: string, line1: string, line2: string|null, city: string|null, province: string|null, postal_code: string|null, lat: float|null, lng: float|null}>
     */
    private function clean(array $rows): array
    {
        $seen = [];
        $out = [];
        foreach ($rows as $r) {
            if (($r['line1'] ?? '') === '' || isset($seen[$r['label']])) {
                continue;
            }
            $seen[$r['label']] = true;
            /** @var array{label: string, line1: string, line2: string|null, city: string|null, province: string|null, postal_code: string|null, lat: float|null, lng: float|null} $r */
            $out[] = $r;
            if (count($out) === 5) {
                break;
            }
        }

        return $out;
    }
}
