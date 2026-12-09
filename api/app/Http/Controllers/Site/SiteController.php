<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Sites\Applications;
use App\Sites\PlatformLanding;
use App\Sites\ProviderSite;
use App\Sites\SitePages;
use App\Tenancy\DomainService;
use App\Tenancy\TenantContext;
use App\Tenancy\TenantResolver;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\RateLimiter;

/**
 * The provider's public website (Sprint 10): home, programme pages, the application form, sitemap and robots.
 * Without a published site (or on the HQ address) the root goes to sign-in, as before.
 */
final class SiteController extends Controller
{
    /** A human takes at least this long to fill in the form; bots are faster. */
    private const MIN_SECONDS = 4;

    public function __construct(
        private readonly TenantContext $context,
        private readonly ProviderSite $sites,
        private readonly SitePages $pages,
        private readonly Applications $applications,
        private readonly PlatformLanding $landing,
    ) {}

    public function home(Request $request): Response|RedirectResponse|JsonResponse
    {
        $tenant = $this->context->tenant();
        $site = $tenant === null ? null : $this->sites->live($tenant);
        if ($tenant === null || $site === null) {
            if ($request->expectsJson()) {
                return response()->json(['app' => config('app.name'), 'api' => url('/api/v1')]);
            }
            // W7: the bare platform domain (and www.) has the platform's own landing page; admin. and the rest sign in.
            $host = TenantResolver::normaliseHost($request->getHost());
            $platform = TenantResolver::platformDomain();
            if ($tenant === null && ($host === $platform || $host === 'www.'.$platform)) {
                return $this->html(view('platform.home', $this->landing->data())->render());
            }

            return redirect('/sign-in');
        }

        return $this->html($this->pages->render($tenant, $site, 'home', $this->locale($request, $site)));
    }

    public function programme(Request $request, string $slug): Response
    {
        [$tenant, $site] = $this->site();
        $p = self::bySlug($site, $slug);
        abort_if($p === null, 404);

        return $this->html($this->pages->render($tenant, $site, 'programme', $this->locale($request, $site), ['p' => $p]));
    }

    public function apply(Request $request, ?string $slug = null): Response
    {
        [$tenant, $site] = $this->site();
        $chosen = $slug === null ? (string) $request->query('programme', '') : (string) (self::bySlug($site, $slug)['code'] ?? '');

        return $this->html($this->pages->render($tenant, $site, 'apply', $this->locale($request, $site), ['old' => ['programme' => $chosen, 'heard_from' => $request->query('from') === 'try' ? 'taster' : ''], 'errors' => []]));
    }

    public function submit(Request $request): Response
    {
        [$tenant, $site] = $this->site();
        $locale = $this->locale($request, $site);
        $in = $request->only(['programme', 'first_names', 'surname', 'id_type', 'id_number', 'phone', 'email', 'centre_id', 'start', 'highest_grade', 'heard_from', 'consent']);
        if ($this->looksLikeABot($request)) {
            return $this->thanks($tenant, $site, $locale, (string) ($in['first_names'] ?? ''), ''); // say thanks, keep nothing
        }
        $key = 'apply:'.$tenant->id.':'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            return $this->html($this->pages->render($tenant, $site, 'apply', $locale, ['old' => $in, 'errors' => ['_' => 'busy']]), 429);
        }
        RateLimiter::hit($key, 600);
        [$clean, $errors] = $this->applications->check($in);
        if ($errors !== []) {
            unset($in['id_number']); // never echo an ID number back into the page
            $in['consent'] = filter_var($in['consent'] ?? false, FILTER_VALIDATE_BOOLEAN);

            return $this->html($this->pages->render($tenant, $site, 'apply', $locale, ['old' => $in, 'errors' => $errors]), 422);
        }
        $app = $this->applications->submit($tenant, $clean, $locale);

        return $this->thanks($tenant, $site, $locale, $app->first_names, $app->programme->title);
    }

    public function sitemap(): Response
    {
        [$tenant, $site] = $this->site();
        $base = 'https://'.DomainService::primaryHost($tenant);
        $urls = ['/', '/apply', ...array_map(fn ($p) => '/programmes/'.$p['slug'], $site['list'])];
        $xml = '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
        foreach ($urls as $u) {
            $xml .= '<url><loc>'.e($base.$u).'</loc></url>';
        }

        return response($xml.'</urlset>', 200, ['Content-Type' => 'application/xml', 'Cache-Control' => 'public, max-age=3600']);
    }

    public function robots(): Response
    {
        $tenant = $this->context->tenant();
        $published = $tenant !== null ? $this->sites->live($tenant) !== null
            : in_array(TenantResolver::normaliseHost(request()->getHost()), [TenantResolver::platformDomain(), 'www.'.TenantResolver::platformDomain()], true);
        $body = $published
            ? "User-agent: *\nAllow: /\nDisallow: /api/\nDisallow: /admin\nDisallow: /learn\nDisallow: /hq\n".($tenant !== null ? 'Sitemap: https://'.DomainService::primaryHost($tenant)."/sitemap.xml\n" : '')
            : "User-agent: *\nDisallow: /\n";

        return response($body, 200, ['Content-Type' => 'text/plain']);
    }

    /**
     * @param  array<string, mixed>  $site
     * @return array<string, mixed>|null
     */
    private static function bySlug(array $site, string $slug): ?array
    {
        foreach ((array) $site['list'] as $p) {
            if (is_array($p) && ($p['slug'] ?? null) === $slug) {
                return $p;
            }
        }

        return null;
    }

    /** @param array<string, mixed> $site */
    private function thanks(Tenant $tenant, array $site, string $locale, string $name, string $programme): Response
    {
        return $this->html($this->pages->render($tenant, $site, 'thanks', $locale, ['name' => $name, 'programme' => $programme]));
    }

    private function looksLikeABot(Request $request): bool
    {
        if (trim((string) $request->input('website', '')) !== '') {
            return true; // the hidden field people never see
        }
        try {
            $age = time() - (int) Crypt::decryptString((string) $request->input('t', ''));
        } catch (DecryptException) {
            return true;
        }

        return $age < self::MIN_SECONDS || $age > 6 * 3600;
    }

    /** @return array{0: Tenant, 1: array<string, mixed>} */
    private function site(): array
    {
        $tenant = $this->context->tenant();
        $site = $tenant === null ? null : $this->sites->live($tenant);
        abort_if($tenant === null || $site === null, 404);

        return [$tenant, $site];
    }

    /** @param array<string, mixed> $site */
    private function locale(Request $request, array $site): string
    {
        $asked = $request->query('lang');

        return SitePages::locale(is_string($asked) ? $asked : null, $request->header('Accept-Language'), (string) ($site['brand']['default_locale'] ?? 'en'));
    }

    private function html(string $html, int $status = 200): Response
    {
        return response($html, $status, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Cache-Control' => $status === 200 ? 'public, max-age=300' : 'no-store',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self' data: https:; style-src 'unsafe-inline'; form-action 'self'; base-uri 'none'; frame-ancestors 'self'",
            'Vary' => 'Accept-Language',
        ]);
    }
}
