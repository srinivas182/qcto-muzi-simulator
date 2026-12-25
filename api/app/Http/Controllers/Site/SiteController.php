<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Apply\ApplyId;
use App\Branding\BrandingService;
use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Sites\Applications;
use App\Sites\CentrePages;
use App\Sites\LegalPages;
use App\Sites\Openings;
use App\Sites\PlatformGuides;
use App\Sites\PlatformLanding;
use App\Sites\PlatformTools;
use App\Sites\ProviderSite;
use App\Sites\SitePages;
use App\Sites\WebsiteAssistant;
use App\Tenancy\DomainService;
use App\Tenancy\TenantContext;
use App\Tenancy\TenantResolver;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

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
        private readonly BrandingService $branding,
        private readonly ApplyId $ids,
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

            // An academy whose website is off (or not set up): its own branded page with Sign in, never a bare redirect.
            if ($tenant !== null) {
                $brand = $this->branding->present($tenant);
                $locale = SitePages::locale(is_string($request->query('lang')) ? $request->query('lang') : null, $request->header('Accept-Language'), $brand['default_locale']);

                return $this->html(view('site.unpublished', ['brand' => $brand, 'locale' => $locale])->render())->header('Cache-Control', 'no-store, private');
            }

            return redirect('/sign-in');
        }

        return $this->html($this->pages->render($tenant, $site, 'home', $this->locale($request, $site), ['openings' => Openings::taking()]));
    }

    /** OB-7: the learnerships open now, each with its own page and apply link. */
    public function openings(Request $request): Response
    {
        [$tenant, $site] = $this->site();

        return $this->html($this->pages->render($tenant, $site, 'openings', $this->locale($request, $site), ['openings' => Openings::taking()]));
    }

    /** WT-3: the academy's page for employers (/employers) and its about page (/about). */
    public function page(Request $request): Response
    {
        [$tenant, $site] = $this->site();

        return $this->html($this->pages->render($tenant, $site, $request->routeIs('site.employers') ? 'employers' : 'about', $this->locale($request, $site)));
    }

    /** WT-4: a centre's own page: its story, hours and contacts, and the programmes it has seats for. */
    public function centre(Request $request, string $slug): Response
    {
        [$tenant, $site] = $this->site();
        $centre = CentrePages::bySlug($slug);
        abort_if($centre === null, 404);
        $codes = CentrePages::programmes($centre);
        $list = array_values(array_filter((array) $site['list'], fn ($p) => is_array($p) && in_array($p['code'] ?? '', $codes, true)));

        return $this->html($this->pages->render($tenant, $site, 'centre', $this->locale($request, $site), ['centre' => $centre, 'page' => CentrePages::page($centre), 'programmes' => $list]));
    }

    /** OB-7: one opening's page (a closed one still shows, and says it has closed). Drafts are not public. */
    public function opening(Request $request, string $slug): Response
    {
        [$tenant, $site] = $this->site();
        $op = Openings::bySlug($slug);
        abort_if($op === null || $op->status === 'draft', 404);

        return $this->html($this->pages->render($tenant, $site, 'opening', $this->locale($request, $site), ['op' => $op]));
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

        $passport = $request->query('passport') === '1';
        // OB-7: from a learnership opening's link: its programme, and the opening carried through both steps.
        $opening = is_string($request->query('opening')) ? Openings::bySlug((string) $request->query('opening')) : null;
        $opening = $opening !== null && $opening->taking() ? $opening : null;

        return $this->html($this->pages->render($tenant, $site, 'apply', $this->locale($request, $site), ['old' => ['programme' => $opening?->programme->code ?? $chosen, 'heard_from' => $request->query('from') === 'try' ? 'taster' : '',
            'id_type' => $passport ? 'passport' : 'sa_id', 'opening' => $opening->slug ?? '', 'centre_id' => is_string($request->query('centre')) && Str::isUuid($request->query('centre')) ? $request->query('centre') : ''], 'errors' => [], 'step' => $passport ? 'form' : 'id', 'opening' => $opening]));
    }

    /**
     * U7-3a: step 1 for an SA ID: the photo is read on our server. Unreadable: refused at once with tips to retake.
     * Readable: the form opens filled in, with the ID number sealed (it cannot be changed).
     */
    public function scan(Request $request, ApplyId $ids): Response
    {
        [$tenant, $site] = $this->site();
        $locale = $this->locale($request, $site);
        $old = ['programme' => (string) $request->input('programme', ''), 'heard_from' => (string) $request->input('heard_from', ''), 'id_type' => 'sa_id', 'opening' => (string) $request->input('opening', ''),
            'centre_id' => Str::isUuid((string) $request->input('centre_id', '')) ? (string) $request->input('centre_id') : '']; // WT-4: from a centre's page
        $opening = $old['opening'] !== '' ? Openings::bySlug($old['opening']) : null; // OB-7
        $key = 'apply-id:'.$tenant->id.':'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 10)) {
            return $this->html($this->pages->render($tenant, $site, 'apply', $locale, ['old' => $old, 'errors' => ['_' => 'busy'], 'step' => 'id', 'opening' => $opening]), 429);
        }
        RateLimiter::hit($key, 600);
        $photo = $request->file('id_photo');
        $result = $photo instanceof UploadedFile ? $ids->scan($photo) : 'id_type';
        if (is_string($result)) {
            return $this->html($this->pages->render($tenant, $site, 'apply', $locale, ['old' => $old, 'errors' => ['id_photo' => $result], 'step' => 'id', 'opening' => $opening]), 422);
        }
        $read = $result['read'];
        if ($read === null) { // 20 Dec 2026: not readable: carry on and type the ID number (the photo is kept)
            return $this->html($this->pages->render($tenant, $site, 'apply', $locale, ['old' => $old, 'errors' => [], 'step' => 'form', 'opening' => $opening,
                'scan' => ['token' => $result['token'], 'manual' => true, 'problem' => $result['problem']]]), 200, private: true);
        }
        $old += ['first_names' => $read['first_names'] !== null ? Str::title(Str::lower($read['first_names'])) : '', 'surname' => $read['surname'] !== null ? Str::title(Str::lower($read['surname'])) : ''];

        return $this->html($this->pages->render($tenant, $site, 'apply', $locale, ['old' => $old, 'errors' => [], 'step' => 'form', 'opening' => $opening,
            'scan' => ['token' => $result['token'], 'last4' => substr($read['id_number'], -4), 'date_of_birth' => $read['date_of_birth']]]), 200, private: true);
    }

    public function submit(Request $request): Response
    {
        [$tenant, $site] = $this->site();
        $locale = $this->locale($request, $site);
        $in = $request->only(['programme', 'first_names', 'surname', 'id_type', 'id_number', 'phone', 'email', 'centre_id', 'start', 'highest_grade', 'heard_from', 'consent', 'id_scan', 'certified_on', 'certified_same', 'opening', 'cv_share', 'phone_cc'])
            + ['id_photo' => $request->file('id_photo'), 'certified_copy' => $request->file('certified_copy'), 'cv' => $request->file('cv')]; // U7-3a; CV 20 Dec 2026
        if ($this->looksLikeABot($request)) {
            return $this->thanks($tenant, $site, $locale, (string) ($in['first_names'] ?? ''), ''); // say thanks, keep nothing
        }
        $key = 'apply:'.$tenant->id.':'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            return $this->html($this->pages->render($tenant, $site, 'apply', $locale, ['old' => $in, 'errors' => ['_' => 'busy'], 'opening' => is_string($in['opening'] ?? null) ? Openings::bySlug($in['opening']) : null]), 429);
        }
        RateLimiter::hit($key, 600);
        // OB-13 (Varad #1): files already uploaded on an earlier try of this form.
        $in['kept'] = array_filter(['cv' => ApplyId::fromKeptToken('cv', $request->input('kept_cv')), 'id_photo' => ApplyId::fromKeptToken('id_photo', $request->input('kept_id_photo')),
            'certified_copy' => ApplyId::fromKeptToken('certified_copy', $request->input('kept_certified_copy'))]);
        [$clean, $errors] = $this->applications->check($in);
        if ($errors !== []) {
            $kept = $this->keepFiles($in, $errors);
            unset($in['id_number'], $in['id_photo'], $in['certified_copy'], $in['cv']); // never echo an ID number back into the page
            $in['consent'] = filter_var($in['consent'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $scan = is_string($in['id_scan'] ?? null) ? ApplyId::fromToken((string) $in['id_scan']) : null;
            $step = ($in['id_type'] ?? 'sa_id') === 'passport' || $scan !== null ? 'form' : 'id';
            $errors = $step === 'id' ? ['id_photo' => 'id_scan'] : $errors; // an SA ID starts with its photo

            $in['cv_share'] = filter_var($in['cv_share'] ?? false, FILTER_VALIDATE_BOOLEAN);

            unset($in['kept']);

            return $this->html($this->pages->render($tenant, $site, 'apply', $locale, ['old' => $in, 'errors' => $errors, 'step' => $step, 'kept' => $kept, 'opening' => is_string($in['opening'] ?? null) && $in['opening'] !== '' ? Openings::bySlug($in['opening']) : null,
                'scan' => $scan === null ? null : ($scan['id_number'] === null ? ['token' => (string) $in['id_scan'], 'manual' => true, 'problem' => null]
                    : ['token' => (string) $in['id_scan'], 'last4' => substr($scan['id_number'], -4), 'date_of_birth' => null])]), 422, private: true);
        }
        $app = $this->applications->submit($tenant, $clean, $locale, $in, $request->ip());

        return $this->thanks($tenant, $site, $locale, $app->first_names, $app->opening_id !== null ? (string) $app->opening?->title : $app->programme->title, strtoupper(substr(str_replace('-', '', $app->id), -6)), $app->email !== null);
    }

    public function sitemap(): Response
    {
        if ($this->context->tenant() === null && in_array(TenantResolver::normaliseHost(request()->getHost()), [TenantResolver::platformDomain(), 'www.'.TenantResolver::platformDomain()], true)) {
            // LP-1a: the platform website's own pages.
            $base = 'https://'.TenantResolver::platformDomain();
            $xml = '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
            foreach (['/', ...array_keys(PlatformLanding::PAGES), ...array_map(fn (string $g) => '/guides/'.$g, array_keys(PlatformGuides::GUIDES)), '/privacy', '/terms'] as $u) {
                $xml .= '<url><loc>'.e($base.$u).'</loc></url>';
            }

            return response($xml.'</urlset>', 200, ['Content-Type' => 'application/xml', 'Cache-Control' => 'public, max-age=3600']);
        }
        [$tenant, $site] = $this->site();
        $base = 'https://'.DomainService::primaryHost($tenant);
        $urls = ['/', '/apply', '/employers', '/about', ...array_map(fn ($c) => '/centres/'.$c['slug'], (array) ($site['centre_pages'] ?? [])), ...array_map(fn ($p) => '/programmes/'.$p['slug'], $site['list']), ...Openings::taking()->map(fn ($o) => '/openings/'.$o->slug)->all()];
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
            ? "User-agent: *\nAllow: /\nDisallow: /api/\nDisallow: /admin\nDisallow: /learn\nDisallow: /hq\n".'Sitemap: https://'.($tenant !== null ? DomainService::primaryHost($tenant) : TenantResolver::platformDomain())."/sitemap.xml\n"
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

    /** LP-1a: the platform website's other pages (bare domain and www. only; an academy's own site has none of them). */
    public function platform(Request $request): Response
    {
        $host = TenantResolver::normaliseHost($request->getHost());
        $platform = TenantResolver::platformDomain();
        abort_unless($this->context->tenant() === null && ($host === $platform || $host === 'www.'.$platform), 404);
        $view = PlatformLanding::PAGES['/'.ltrim($request->path(), '/')] ?? null;
        abort_if($view === null, 404);
        $tools = app(PlatformTools::class);
        $query = $request->query();
        $extra = match ($view) {
            'platform.pricing' => ['priced' => $tools->priced(), 'published' => $tools->pricesPublished(), 'calc' => $tools->price($query)],
            'platform.check' => ['result' => $tools->check($query)],
            'platform.numbers' => ['result' => $tools->numbers($query)],
            default => [],
        };

        // LP-1b: a visitor's own answers and numbers are never cached or kept.
        return $this->html(view($view, $this->landing->data() + $extra)->render(), private: $query !== []);
    }

    /** LP-2: "Ask Julo": the question form, and (POST) the answer, from the website's own words only. */
    public function ask(Request $request, WebsiteAssistant $julo): Response
    {
        $host = TenantResolver::normaliseHost($request->getHost());
        $platform = TenantResolver::platformDomain();
        abort_unless($this->context->tenant() === null && ($host === $platform || $host === 'www.'.$platform), 404);
        $view = ['question' => '', 'result' => null, 'problem' => null, 'available' => $julo->available()];
        if ($request->isMethod('post')) {
            $q = trim((string) $request->input('question', ''));
            $view['question'] = mb_substr($q, 0, WebsiteAssistant::MAX_LENGTH);
            if (trim((string) $request->input('website', '')) !== '' || ! $this->freshToken($request)) {
                $view['problem'] = 'Please ask your question again.';
            } elseif (mb_strlen($q) < 3 || mb_strlen($q) > WebsiteAssistant::MAX_LENGTH) {
                $view['problem'] = 'Ask a question of up to '.WebsiteAssistant::MAX_LENGTH.' characters.';
            } elseif (WebsiteAssistant::personal($q)) {
                // POPIA: never sent to the AI and never kept.
                $view['problem'] = 'Please leave out personal details such as ID numbers, email addresses and phone numbers. To be contacted, use the demo form below.';
                $view['question'] = '';
            } elseif (! WebsiteAssistant::underCap()) {
                $view['problem'] = 'Julo has answered all the questions it can today. Use the demo form below and our team will reply.';
            } else {
                $view['result'] = $julo->answer($q);
                if ($view['result'] === null) {
                    $view['available'] = false;
                }
            }
        }

        return $this->html(view('platform.ask', $this->landing->data() + $view)->render(), private: $request->isMethod('post'));
    }

    /** LP-1c: one of the platform website's guides. */
    public function guide(Request $request, string $slug): Response
    {
        $host = TenantResolver::normaliseHost($request->getHost());
        $platform = TenantResolver::platformDomain();
        abort_unless($this->context->tenant() === null && ($host === $platform || $host === 'www.'.$platform), 404);
        $guide = PlatformGuides::GUIDES[$slug] ?? null;
        abort_if($guide === null, 404);

        return $this->html(view('platform.guide', $this->landing->data() + ['slug' => $slug, 'guide' => $guide])->render());
    }

    /** OB-5b: the academy's Terms of Use (/terms) or POPIA notice (/privacy), shown even before its website is published. */
    public function legal(Request $request, LegalPages $legal): Response
    {
        $doc = $request->routeIs('site.terms') ? 'terms' : 'privacy';
        $tenant = $this->context->tenant();
        $brand = $tenant !== null ? $this->branding->present($tenant) : ['display_name' => (string) config('app.name'), 'logo_url' => null, 'primary' => '#4B45D6'];
        $page = $legal->get($tenant, $doc);
        $updated = $page['updated_at'] !== null ? Carbon::parse($page['updated_at'])->format('j F Y') : '1 December 2026';

        return $this->html(view('site.legal', ['brand' => $brand, 'doc' => $doc, 'html' => $legal->html($tenant, $doc), 'updated' => $updated])->render());
    }

    /** @param array<string, mixed> $site */
    private function thanks(Tenant $tenant, array $site, string $locale, string $name, string $programme, string $ref = '', bool $email = false): Response
    {
        return $this->html($this->pages->render($tenant, $site, 'thanks', $locale, ['name' => $name, 'programme' => $programme, 'ref' => $ref, 'email' => $email]), 200, private: $ref !== '');
    }

    /** LP-2: the page's form token is ours and under six hours old (no minimum: a suggested question is one tap). */
    /**
     * OB-13 (Varad #1): when the form comes back with a mistake, a good file chosen this time (or kept from before) is
     * kept, encrypted, so the applicant does not choose it again. A file with its own mistake is not kept.
     *
     * @param  array<string, mixed>  $in
     * @param  array<string, string>  $errors
     * @return array<string, array{token: string, name: string}>
     */
    private function keepFiles(array $in, array $errors): array
    {
        $out = [];
        foreach (['cv' => fn (UploadedFile $f) => ApplyId::cvMime($f), 'id_photo' => fn (UploadedFile $f) => ApplyId::mime($f), 'certified_copy' => fn (UploadedFile $f) => ApplyId::mime($f)] as $kind => $mime) {
            $file = $in[$kind] ?? null;
            if ($file instanceof UploadedFile && $file->isValid() && ! isset($errors[$kind]) && ($type = $mime($file)) !== null && ! ($kind === 'certified_copy' && ($errors['certified_on'] ?? '') === 'certified_type')) {
                $name = Str::limit($file->getClientOriginalName(), 120, '');
                $out[$kind] = ['token' => ApplyId::keepToken($kind, $this->ids->store($file, 'kept', $type), $name), 'name' => $name];
            } elseif (! $file instanceof UploadedFile && isset($in['kept'][$kind])) {
                $k = $in['kept'][$kind];
                $out[$kind] = ['token' => ApplyId::keepToken($kind, $k['path'], $k['name']), 'name' => $k['name']];
            }
        }
        if (($in['id_type'] ?? 'sa_id') !== 'passport') {
            unset($out['id_photo']); // an SA ID photo is kept by its scan token
        }

        return $out;
    }

    private function freshToken(Request $request): bool
    {
        try {
            $age = time() - (int) Crypt::decryptString((string) $request->input('t', ''));
        } catch (DecryptException) {
            return false;
        }

        return $age >= 0 && $age <= 6 * 3600;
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
        abort_if($tenant === null, 404);
        if ($site === null) {
            // An academy that has not published its website yet: say so on its own branding (not a bare "not found").
            $request = request();
            $brand = $this->branding->present($tenant);
            $locale = SitePages::locale(is_string($request->query('lang')) ? $request->query('lang') : null, $request->header('Accept-Language'), $brand['default_locale']);
            throw new HttpResponseException($this->html(view('site.unpublished', ['brand' => $brand, 'locale' => $locale])->render(), 404));
        }

        return [$tenant, $site];
    }

    /** @param array<string, mixed> $site */
    private function locale(Request $request, array $site): string
    {
        $asked = $request->query('lang');

        return SitePages::locale(is_string($asked) ? $asked : null, $request->header('Accept-Language'), (string) ($site['brand']['default_locale'] ?? 'en'));
    }

    private function html(string $html, int $status = 200, bool $private = false): Response
    {
        return response($html, $status, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Cache-Control' => $status === 200 && ! $private ? 'public, max-age=300' : 'no-store',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self' data: https:; font-src 'self'; style-src 'unsafe-inline'; form-action 'self'; base-uri 'none'; frame-ancestors 'self'",
            'Vary' => 'Accept-Language',
        ]);
    }
}
