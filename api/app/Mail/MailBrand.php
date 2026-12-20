<?php

declare(strict_types=1);

namespace App\Mail;

use App\Branding\BrandingService;
use App\Models\Tenant;
use App\Tenancy\DomainService;
use App\Tenancy\TenantContext;
use Throwable;

/**
 * OB-5 (Srini, 20 Dec 2026: "all emails from the platform must be 100% professional and personalised"): who an
 * email comes from, for the shared email layout. An academy's email carries its own name, logo and colour, its
 * contact details and website; HQ's carry Julo Code Simulators. The locked Mayura line is added by the layout.
 */
final class MailBrand
{
    /** @var array{name: string, logo: string|null, colour: string, accent: string, phone: string|null, email: string|null, url: string, initials: string, academy: bool}|null */
    private static ?array $override = null;

    /**
     * Send as this academy (for emails made outside its request, e.g. the scheduler).
     *
     * @template T
     *
     * @param  callable(): T  $send
     * @return T
     */
    public static function as(?Tenant $tenant, callable $send): mixed
    {
        $before = self::$override;
        self::$override = $tenant !== null ? self::forTenant($tenant) : self::platform();
        try {
            return $send();
        } finally {
            self::$override = $before;
        }
    }

    /** @return array{name: string, logo: string|null, colour: string, accent: string, phone: string|null, email: string|null, url: string, initials: string, academy: bool} */
    public static function current(): array
    {
        if (self::$override !== null) {
            return self::$override;
        }
        try {
            $tenant = app(TenantContext::class)->tenant();
        } catch (Throwable) {
            $tenant = null;
        }

        return $tenant instanceof Tenant ? self::forTenant($tenant) : self::platform();
    }

    /** @return array{name: string, logo: string|null, colour: string, accent: string, phone: string|null, email: string|null, url: string, initials: string, academy: bool} */
    public static function forTenant(Tenant $tenant): array
    {
        $b = app(BrandingService::class)->present($tenant);
        $name = (string) $b['display_name'];
        $logo = is_string($b['logo_url']) && str_starts_with($b['logo_url'], 'https://') ? $b['logo_url'] : null;
        try {
            $url = 'https://'.DomainService::primaryHost($tenant);
        } catch (Throwable) {
            $url = (string) config('app.url');
        }

        return ['name' => $name, 'logo' => $logo, 'colour' => self::hex($b['primary'], '#4B45D6'), 'accent' => self::hex($b['accent'], '#C9A24B'),
            'phone' => $tenant->contact_phone, 'email' => $tenant->contact_email, 'url' => $url, 'initials' => self::initials($name), 'academy' => true];
    }

    /** @return array{name: string, logo: string|null, colour: string, accent: string, phone: string|null, email: string|null, url: string, initials: string, academy: bool} */
    public static function platform(): array
    {
        $name = (string) config('app.name');

        return ['name' => $name, 'logo' => null, 'colour' => '#4B45D6', 'accent' => '#C9A24B', 'phone' => null, 'email' => null,
            'url' => (string) config('app.url'), 'initials' => self::initials($name), 'academy' => false];
    }

    private static function hex(mixed $v, string $fallback): string
    {
        return is_string($v) && preg_match('/^#[0-9a-fA-F]{6}$/', $v) === 1 ? $v : $fallback;
    }

    private static function initials(string $name): string
    {
        $words = preg_split('/\s+/', trim($name)) ?: [];

        return mb_strtoupper(implode('', array_map(fn (string $w) => mb_substr($w, 0, 1), array_slice($words, 0, 2)))) ?: 'JC';
    }
}
