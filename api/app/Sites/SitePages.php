<?php

declare(strict_types=1);

namespace App\Sites;

use App\Models\Tenant;
use App\Tenancy\DomainService;
use Illuminate\Support\Facades\Crypt;

/**
 * Renders the public website's pages (Sprint 10) from a site array: the published one for visitors, or the draft
 * for the builder's live preview. Plain HTML and inline CSS, no JavaScript: fast on cheap phones and readable by
 * search engines. Every page carries the locked MCS footer.
 */
final class SitePages
{
    public const LOCALES = ['en', 'af', 'zu', 'xh'];

    /**
     * @param  array<string, mixed>  $site  from ProviderSite::live()
     * @param  array<string, mixed>  $extra
     */
    public function render(Tenant $tenant, array $site, string $page, string $locale, array $extra = [], bool $preview = false): string
    {
        $default = in_array($site['brand']['default_locale'] ?? 'en', self::LOCALES, true) ? $site['brand']['default_locale'] : 'en';
        $base = 'https://'.DomainService::primaryHost($tenant);
        $q = $locale === $default ? '' : "?lang={$locale}";

        // WT-1: a photo-led design has its own home page; its other pages share the standard ones in its styles.
        $layout = (string) ($site['layout'] ?? 'bold');
        $view = "site.{$page}";
        if (in_array($layout, ProviderSite::THEMES, true)) {
            // A design may have its own page; otherwise the designs share one (themes/<page>), else the standard page.
            $view = collect(["site.themes.{$layout}.{$page}", "site.themes.{$page}"])->first(fn (string $v) => view()->exists($v)) ?? $view;
        }

        return view($view, $extra + [
            'site' => $site,
            'b' => $site['brand'],
            'L' => $locale,
            'base' => $base,
            'preview' => $preview,
            'u' => fn (string $path): string => $path.($q === '' ? '' : (str_contains($path, '?') ? '&'.substr($q, 1) : $q)),
            't' => fn (string $key, array $r = []): mixed => __("site.{$key}", $r, $locale),
            'langs' => array_intersect_key((array) config('app.locales'), array_flip(self::LOCALES)),
            'default' => $default,
            'stamp' => Crypt::encryptString((string) time()),
        ])->render();
    }

    /** Pick the language: ?lang, then the browser's languages, then the provider's default. */
    public static function locale(?string $asked, ?string $accept, string $default): string
    {
        if ($asked !== null && in_array($asked, self::LOCALES, true)) {
            return $asked;
        }
        foreach (explode(',', (string) $accept) as $part) {
            $code = strtolower(substr(trim($part), 0, 2));
            if (in_array($code, self::LOCALES, true) && $code !== 'en') {
                return $code; // English browsers keep the provider's default, which is often English anyway
            }
        }

        return in_array($default, self::LOCALES, true) ? $default : 'en';
    }
}
