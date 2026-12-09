<?php

declare(strict_types=1);

namespace App\Sites;

use App\Branding\BrandingService;
use App\Learning\SimulatorGallery;
use App\Models\Tenant;
use App\Tenancy\DomainService;
use App\Tenancy\TenantContext;

/**
 * W7: the platform's own landing page on the bare domain (and www.): what the platform does for training
 * providers, the live programme list, and a link to a showcase academy's simulator taster.
 */
final class PlatformLanding
{
    public function __construct(private readonly SimulatorGallery $gallery, private readonly ProviderSite $sites, private readonly TenantContext $context) {}

    /** @return array<string, mixed> */
    public function data(): array
    {
        $programmes = array_map(fn (array $p) => ['code' => $p['code'], 'title' => $p['title'], 'sims' => count($p['simulators']),
            'first' => $p['simulators'][0] ?? null], $this->gallery->index());
        // Three simulators from different programmes and kinds of work, for the hero's job cards.
        $stack = [];
        $kits = [];
        foreach ($this->gallery->index() as $p) {
            foreach ($p['simulators'] as $s) {
                if (count($stack) < 3 && ! in_array($s['kit'], $kits, true)) {
                    $stack[] = $s + ['prog' => $p['title']];
                    $kits[] = $s['kit'];
                    break;
                }
            }
        }

        return [
            'name' => (string) config('app.name'),
            'brand' => BrandingService::DEFAULTS,
            'programmes' => $programmes,
            'sims' => array_sum(array_column($programmes, 'sims')),
            'stack' => $stack,
            'try' => $this->showcase(),
            'email' => config('tenancy.contact_email') ?: null,
            'whatsapp' => preg_replace('/^0/', '27', preg_replace('/\D/', '', (string) config('tenancy.whatsapp')) ?? '') ?: null,
            'hq' => 'https://admin.'.config('tenancy.platform_domain').'/sign-in',
        ];
    }

    /** The showcase academy's "Try a simulator" address, when one has a published site with the taster on. */
    private function showcase(): ?string
    {
        $slug = config('tenancy.showcase');
        $candidates = Tenant::query()->whereNotNull('site')->when($slug, fn ($q) => $q->where('slug', $slug))->orderBy('created_at')->get();
        foreach ($candidates as $tenant) {
            if ($tenant->isReachable() && $this->context->runAs($tenant, fn () => $this->sites->taster($tenant)) !== null) {
                return 'https://'.DomainService::primaryHost($tenant).'/try';
            }
        }

        return null;
    }
}
