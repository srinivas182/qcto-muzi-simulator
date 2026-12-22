<?php

declare(strict_types=1);

namespace Tests\Feature\Sites;

use App\Models\BillingSetting;
use App\Programmes\GuideImporter;
use App\Sites\PlatformGuides;
use App\Tenancy\TenantContext;
use Tests\Feature\Access\AccessTestCase;

/** LP-1b: the platform website's tools: the site-visit self-check, "your own numbers" and the price calculator. */
final class PlatformToolsTest extends AccessTestCase
{
    private const SITE = 'http://simuwork.test';

    private function dump(string $name, string $html): void
    {
        if (is_string(getenv('WT_DUMP')) && getenv('WT_DUMP') !== '') {
            file_put_contents(getenv('WT_DUMP').'/'.$name.'.html', $html);
        }
    }

    public function test_lp1b_the_self_check_scores_the_answers_and_lists_what_to_fix_and_saves_nothing(): void
    {
        $home = (string) $this->fresh()->get(self::SITE.'/')->assertOk()->getContent();
        $this->assertStringContainsString('<form class="qz" method="get" action="/site-visit-check">', $home);
        $this->assertStringContainsString('<form class="nums" method="get" action="/your-numbers">', $home);
        $this->fresh()->get(self::SITE.'/site-visit-check')->assertOk()->assertSee('Are you ready for your next site visit?')->assertDontSee('id="result"', false);
        $answers = ['register' => 'yes', 'evidence' => 'no', 'logbooks' => 'yes', 'ids' => 'yes', 'eisa' => 'no', 'signoffs' => 'yes', 'contracts' => 'yes',
            'registrations' => 'yes', 'consent' => 'no', 'curriculum' => 'yes'];
        $r = $this->fresh()->get(self::SITE.'/site-visit-check?'.http_build_query($answers))->assertOk()
            ->assertSee('7<small>/10</small>', false)->assertSee('Close. A few gaps to close.')->assertSee('3 things to fix')
            ->assertSee('File evidence per learner and per module')->assertSee('Record consent at application')
            ->assertDontSee('Keep a register for every session');
        $this->assertStringContainsString('no-store', (string) $r->headers->get('Cache-Control')); // the answers are never cached
        $this->assertStringContainsString('value="no" checked', (string) $r->getContent()); // the answers stay on the form
        $this->dump('lp-check', (string) $r->getContent());
        // Nonsense is ignored, not an error.
        $this->fresh()->get(self::SITE.'/site-visit-check?register=maybe')->assertOk()->assertDontSee('id="result"', false);
    }

    public function test_lp1b_your_own_numbers_adds_up_what_the_visitor_types_and_claims_no_saving(): void
    {
        $r = $this->fresh()->get(self::SITE.'/your-numbers?learners=120&centres=3&hours=25')->assertOk()
            ->assertSee('1 150')->assertSee('hours a year on admin')->assertSee('28.8')->assertSee('9.6')
            ->assertSee('25 hours a week × 46 working weeks');
        $this->assertDoesNotMatchRegularExpression('/save[sd]? (you|up to)|\d+% (less|faster)/i', (string) $r->getContent());
        $this->dump('lp-numbers', (string) $r->getContent());
        $this->fresh()->get(self::SITE.'/your-numbers?learners=0&centres=3&hours=25')->assertOk()->assertDontSee('id="result"', false);
    }

    public function test_lp1b_see_my_price_uses_hqs_price_list_and_only_shows_when_prices_are_published(): void
    {
        $this->fresh()->get(self::SITE.'/pricing')->assertOk()->assertDontSee('See My Price'); // no prices yet: no calculator
        app(GuideImporter::class)->import(publish: true);
        app(TenantContext::class)->clear();
        [, $super] = $this->person(null, 'super_admin', ['email' => 'srini@hq.test']);
        BillingSetting::current()->update(['vat_rate' => 15]);
        $this->fresh()->putJson($this->url('/platform/price-list', self::HQ), ['centre_year_cents' => 1200000], $this->bearer($super))->assertOk();
        $this->fresh()->putJson($this->url('/platform/price-list/programmes/technical-support', self::HQ), [
            'min_seats' => 10, 'prices' => [['from_seats' => 10, 'unit_price_cents' => 250000], ['from_seats' => 50, 'unit_price_cents' => 210000]],
        ], $this->bearer($super))->assertOk();

        $this->fresh()->get(self::SITE.'/pricing')->assertOk()->assertSee('See My Price')->assertSee('From R 2 100.00 a seat a year')->assertSee('at least 10 seats');
        // 2 centres × R12 000 + 30 seats × R2 500 = R99 000; VAT 15% = R14 850; total R113 850.
        $r = $this->fresh()->get(self::SITE.'/pricing?centres=2&seats[technical-support]=30')->assertOk()
            ->assertSee('R 12 000.00')->assertSee('R 75 000.00')->assertSee('R 99 000.00')->assertSee('R 14 850.00')->assertSee('R 113 850.00')->assertSee('Total for 12 months');
        $this->dump('lp-pricing-quote', (string) $r->getContent());
        // Below the programme's minimum: HQ's own message, no price.
        $this->fresh()->get(self::SITE.'/pricing?centres=1&seats[technical-support]=4')->assertOk()->assertSee('starts at 10 seats')->assertDontSee('Total for 12 months');
        // A made-up programme is not priced.
        $this->fresh()->get(self::SITE.'/pricing?centres=1&seats[nope]=4')->assertOk()->assertSee('not on sale')->assertDontSee('Total for 12 months');
    }

    public function test_lp1c_guides_and_the_quality_bodies_summary_with_its_pdf(): void
    {
        $this->fresh()->get(self::SITE.'/guides')->assertOk()->assertSee('Free guides for training providers.')
            ->assertSee('href="/guides/qcto-site-visit"', false)->assertSee('href="/guides/running-a-learnership"', false)->assertSee('href="/guides/popia-for-providers"', false);
        foreach (PlatformGuides::GUIDES as $slug => $g) {
            $html = (string) $this->fresh()->get(self::SITE.'/guides/'.$slug)->assertOk()->assertSee($g['title'], false)
                ->assertSee('Official sources')->assertSee('not legal advice')->assertSee('<form class="demo"', false)->getContent();
            $this->assertMatchesRegularExpression('#<a href="https://[^"]+" rel="noopener">#', $html);
            $this->assertStringNotContainsString('<script', $html);
            $this->dump('lp-guide-'.$slug, $html);
        }
        $this->fresh()->get(self::SITE.'/guides/nope')->assertNotFound();
        $this->fresh()->get('http://admin.simuwork.test/guides/qcto-site-visit')->assertNotFound();
        $this->fresh()->get(self::SITE.'/sitemap.xml')->assertSee('https://simuwork.test/guides/popia-for-providers');
        // The summary: online and as a PDF; the footer is locked on it too.
        $this->fresh()->get(self::SITE.'/quality-bodies')->assertSee('href="/quality-bodies/summary"', false);
        $this->fresh()->get(self::SITE.'/quality-bodies/summary')->assertOk()->assertSee('Traceable evidence for occupational programmes.')
            ->assertSee('href="/platform-files/quality-bodies-summary.pdf"', false)
            ->assertSee('<a href="https://www.mayuraconsultancy.com" rel="noopener">Developed and Maintained by Mayura Consultancy Services</a>', false);
        // The PDF is printed from this page with the live name (see docs/sprints/lp-1-platform-website.md).
        config(['app.name' => 'Julo Code Simulators']);
        $this->dump('lp-summary-live', (string) $this->fresh()->get(self::SITE.'/quality-bodies/summary')->getContent());
        $this->assertFileExists(public_path('platform-files/quality-bodies-summary.pdf'));
    }
}
