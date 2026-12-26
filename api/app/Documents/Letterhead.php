<?php

declare(strict_types=1);

namespace App\Documents;

use App\Models\Centre;
use App\Models\Tenant;
use App\Security\SafeUrl;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * SF-3a: the academy's letterhead, set once and used by every letter, report and statement: logo, legal name,
 * registration, accreditation and SDP code, SETA line, address and contacts (a centre's own when the document is
 * for a centre), and the signatory with their signature image.
 *
 * Settings live in `tenants.settings.letterhead`; images are private files embedded as data URIs (documents never
 * load anything from the internet while rendering).
 */
final class Letterhead
{
    public const IMAGES = ['logo', 'signature'];

    private const MAX_BYTES = 1_048_576;

    /** @return array{signatory_name: string|null, signatory_title: string|null, seta: string|null, footer_note: string|null, logo: bool, signature: bool, acceptance_auto: bool} */
    public static function settings(Tenant $tenant): array
    {
        $s = self::raw($tenant);

        return [
            'signatory_name' => $s['signatory_name'] ?? null, 'signatory_title' => $s['signatory_title'] ?? null,
            'seta' => $s['seta'] ?? null, 'footer_note' => $s['footer_note'] ?? null,
            'logo' => isset($s['logo_path']), 'signature' => isset($s['signature_path']),
            'acceptance_auto' => ($s['acceptance_auto'] ?? true) !== false, // SF-3b: on unless switched off
        ];
    }

    /** @param array{signatory_name?: string|null, signatory_title?: string|null, seta?: string|null, footer_note?: string|null, acceptance_auto?: bool} $changes */
    public static function save(Tenant $tenant, array $changes): void
    {
        $s = self::raw($tenant);
        if (array_key_exists('acceptance_auto', $changes)) {
            $s['acceptance_auto'] = (bool) $changes['acceptance_auto'];
        }
        foreach (['signatory_name', 'signatory_title', 'seta', 'footer_note'] as $k) {
            if (array_key_exists($k, $changes)) {
                $v = is_string($changes[$k]) ? trim($changes[$k]) : null;
                $s[$k] = $v === '' ? null : $v;
            }
        }
        self::put($tenant, $s);
    }

    public static function upload(Tenant $tenant, string $which, UploadedFile $file): void
    {
        $mime = (string) $file->getMimeType();
        if (! in_array($mime, ['image/png', 'image/jpeg'], true) || $file->getSize() > self::MAX_BYTES || @getimagesize((string) $file->getRealPath()) === false) {
            throw ValidationException::withMessages(['file' => 'Use a PNG or JPG image of up to 1 MB.']);
        }
        $s = self::raw($tenant);
        if (isset($s["{$which}_path"])) {
            Storage::disk('local')->delete((string) $s["{$which}_path"]);
        }
        $s["{$which}_path"] = (string) $file->storeAs("letterhead/{$tenant->id}", $which.'-'.bin2hex(random_bytes(6)).($mime === 'image/png' ? '.png' : '.jpg'), 'local');
        self::put($tenant, $s);
    }

    /** @return array{bytes: string, mime: string}|null the uploaded logo or signature, for its preview on the page */
    public static function file(Tenant $tenant, string $which): ?array
    {
        $path = self::raw($tenant)["{$which}_path"] ?? null;
        if (! is_string($path) || ! Storage::disk('local')->exists($path)) {
            return null;
        }

        return ['bytes' => (string) Storage::disk('local')->get($path), 'mime' => str_ends_with($path, '.png') ? 'image/png' : 'image/jpeg'];
    }

    public static function remove(Tenant $tenant, string $which): void
    {
        $s = self::raw($tenant);
        if (isset($s["{$which}_path"])) {
            Storage::disk('local')->delete((string) $s["{$which}_path"]);
            unset($s["{$which}_path"]);
            self::put($tenant, $s);
        }
    }

    /**
     * Everything a document template needs.
     *
     * @return array{name: string, trading: string|null, registration: string|null, accreditation: string|null, sdp: string|null, vat: string|null, seta: string|null, address: string|null, phone: string|null, email: string|null, centre: array{name: string, address: string|null, phone: string|null, email: string|null}|null, logo: string|null, signatory: array{name: string|null, title: string|null, signature: string|null}, footer_note: string|null, colour: string}
     */
    public static function for(Tenant $tenant, ?Centre $centre = null): array
    {
        $s = self::raw($tenant);
        $legal = $tenant->legal_name !== null && trim($tenant->legal_name) !== '' ? $tenant->legal_name : $tenant->name;
        $address = collect(['line1', 'line2', 'city', 'province', 'postal_code'])->map(fn (string $k) => trim((string) ($tenant->address[$k] ?? '')))->filter()->implode(', ');

        return [
            'name' => $legal, 'trading' => $legal !== $tenant->name ? $tenant->name : null,
            'registration' => $tenant->registration_number, 'accreditation' => $tenant->accreditation_number, 'sdp' => $tenant->qcto_sdp_code,
            'vat' => $tenant->vat_number, 'seta' => $s['seta'] ?? null,
            'address' => $address !== '' ? $address : null, 'phone' => $tenant->contact_phone, 'email' => $tenant->contact_email,
            'centre' => $centre === null ? null : ['name' => $centre->name, 'address' => $centre->address, 'phone' => $centre->phone, 'email' => $centre->email],
            'logo' => self::image($s['logo_path'] ?? null) ?? self::brandingLogo($tenant),
            'signatory' => ['name' => $s['signatory_name'] ?? null, 'title' => $s['signatory_title'] ?? null, 'signature' => self::image($s['signature_path'] ?? null)],
            'footer_note' => $s['footer_note'] ?? null,
            'colour' => is_string($tenant->branding['primary'] ?? null) && preg_match('/^#[0-9a-fA-F]{6}$/', $tenant->branding['primary']) ? $tenant->branding['primary'] : '#1b1d29',
        ];
    }

    private static function image(mixed $path): ?string
    {
        if (! is_string($path) || ! Storage::disk('local')->exists($path)) {
            return null;
        }
        $bytes = (string) Storage::disk('local')->get($path);

        return 'data:'.(str_ends_with($path, '.png') ? 'image/png' : 'image/jpeg').';base64,'.base64_encode($bytes);
    }

    /** The branding logo (an https address), fetched once a day and kept as a data URI; null when unavailable. */
    private static function brandingLogo(Tenant $tenant): ?string
    {
        $url = $tenant->branding['logo_url'] ?? null;
        if (! is_string($url) || ! str_starts_with($url, 'https://')) {
            return null;
        }

        return Cache::remember('letterhead-logo:'.sha1($url), now()->addDay(), function () use ($url): ?string {
            try {
                $res = SafeUrl::get($url, 4); // SEC-7: never the server's own network
                if ($res === null) {
                    return null;
                }
                $type = strtolower((string) $res->header('Content-Type'));
                if (! $res->successful() || strlen($res->body()) > self::MAX_BYTES || ! preg_match('#^image/(png|jpeg)#', $type, $m)) {
                    return null;
                }

                return 'data:image/'.$m[1].';base64,'.base64_encode($res->body());
            } catch (\Throwable) {
                return null;
            }
        });
    }

    /** @return array<string, mixed> */
    private static function raw(Tenant $tenant): array
    {
        $s = $tenant->settings['letterhead'] ?? [];

        return is_array($s) ? $s : [];
    }

    /** @param array<string, mixed> $s */
    private static function put(Tenant $tenant, array $s): void
    {
        $tenant->settings = ['letterhead' => $s] + $tenant->settings;
        $tenant->save();
    }
}
