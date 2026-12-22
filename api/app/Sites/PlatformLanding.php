<?php

declare(strict_types=1);

namespace App\Sites;

use App\Branding\BrandingService;
use App\Learning\SimulatorGallery;
use App\Models\BillingSetting;
use App\Models\Programme;
use App\Models\Tenant;
use App\Programmes\WebsitePreview;
use App\Tenancy\DomainService;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

/**
 * W7: the platform's own landing page on the bare domain (and www.): what the platform does for training
 * providers, the live programme list, and a link to a showcase academy's simulator taster.
 * LP-1a: the platform website's pages (home, For Training Providers, For Quality Bodies, For Learners, Pricing).
 */
final class PlatformLanding
{
    /** LP-1a: the platform website's pages, by path, and the view each one renders. */
    public const PAGES = ['/training-providers' => 'platform.providers', '/quality-bodies' => 'platform.quality', '/learners' => 'platform.learners', '/pricing' => 'platform.pricing',
        // LP-1b: the visitor's tools.
        '/site-visit-check' => 'platform.check', '/your-numbers' => 'platform.numbers',
        // LP-1c: guides and the summary for quality bodies.
        '/guides' => 'platform.guides', '/quality-bodies/summary' => 'platform.summary'];

    public function __construct(private readonly SimulatorGallery $gallery, private readonly ProviderSite $sites, private readonly TenantContext $context, private readonly WebsitePreview $preview) {}

    /** @return array<string, mixed> */
    public function data(): array
    {
        $programmes = array_map(fn (array $p) => ['code' => $p['code'], 'title' => $p['title'], 'sims' => count($p['simulators']),
            'first' => $p['simulators'][0] ?? null], $this->gallery->index());
        $show = $this->showcase();
        $open = $this->preview->openCounts();
        foreach ($programmes as $i => $p) {
            $programmes[$i]['try'] = $show['per'][$p['code']] ?? null;
            // C6a: more jobs a visitor can play on that page without signing up (HQ's validated open previews).
            $programmes[$i]['open'] = $programmes[$i]['try'] !== null ? ($open[$p['code']] ?? 0) : 0;
        }
        // The hero carousel (W7): one job card for each programme with simulators; W8: each links to its guided taster.
        $stack = [];
        foreach ($this->gallery->index() as $p) {
            if (isset($p['simulators'][0]) && count($stack) < 13) {
                $try = $show['per'][$p['code']] ?? null;
                $stack[] = ['s' => $p['simulators'][0], 'prog' => $p['title'], 'href' => $try, 'cta' => $try ? 'Try this job, guided' : null];
            }
        }

        $name = (string) config('app.name');
        $trialDays = BillingSetting::current()->trial_days;
        $words = preg_split('/\s+/', trim($name)) ?: [];

        return [
            'name' => $name,
            'domain' => (string) config('tenancy.platform_domain'),
            // LP-1a: the logo mark: the first letters of the first two words ("Julo Code Simulators" → "JC").
            'initials' => mb_strtoupper(implode('', array_map(fn (string $w) => mb_substr($w, 0, 1), array_slice(array_values(array_filter($words)), 0, 2)))) ?: 'S',
            'trial_cta' => $trialDays > 0 ? "Start a Free {$trialDays}-Day Trial" : 'Set Up Your Academy',
            'brand' => BrandingService::DEFAULTS,
            'programmes' => $programmes,
            'sims' => array_sum(array_column($programmes, 'sims')),
            'stack' => $stack,
            'try' => $show['url'],
            'email' => config('tenancy.contact_email') ?: null,
            'whatsapp' => preg_replace('/^0/', '27', preg_replace('/\D/', '', (string) config('tenancy.whatsapp')) ?? '') ?: null,
            'hq' => 'https://admin.'.config('tenancy.platform_domain').'/sign-in',
            // CP-5: "Start free trial" / "Get started" when HQ allows academies to sign up themselves.
            'start' => BillingSetting::current()->public_signup ? 'https://admin.'.config('tenancy.platform_domain').'/start' : null,
            'trial_days' => $trialDays,
            // OB-1: the demo form's timing token (a form sent in under 3 seconds is a bot)
            'form_t' => Crypt::encryptString((string) time()),
        ];
    }

    /**
     * The showcase academy's "Try a simulator" address, and (W8) its guided taster for each programme it offers,
     * when one has a published site with the taster on.
     *
     * @return array{url: string|null, per: array<string, string>}
     */
    private function showcase(): array
    {
        $slug = config('tenancy.showcase');
        $candidates = Tenant::query()->whereNotNull('site')->when($slug, fn ($q) => $q->where('slug', $slug))->orderBy('created_at')->get();
        foreach ($candidates as $tenant) {
            $found = $this->context->runAs($tenant, function () use ($tenant): ?array {
                if (! $tenant->isReachable() || $this->sites->taster($tenant) === null) {
                    return null;
                }
                $base = 'https://'.DomainService::primaryHost($tenant).'/try';
                $per = [];
                foreach (Programme::query()->whereIn('code', $this->sites->offered())->get(['code', 'title']) as $p) {
                    if ($this->sites->tasterCode($tenant->site, $p->code) !== null) {
                        $per[$p->code] = $base.'/'.Str::slug($p->title);
                    }
                }

                return ['url' => $base, 'per' => $per];
            });
            if ($found !== null) {
                return $found;
            }
        }

        return ['url' => null, 'per' => []];
    }
}
