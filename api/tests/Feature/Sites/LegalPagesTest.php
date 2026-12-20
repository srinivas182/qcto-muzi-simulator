<?php

declare(strict_types=1);

namespace Tests\Feature\Sites;

use App\Identity\ConsentService;
use App\Models\User;
use App\Tenancy\TenantContext;
use Tests\Feature\Access\AccessTestCase;

/**
 * OB-5b (Srini, 20 Dec 2026): every academy has a Terms of Use page and a POPIA notice, filled with its own details,
 * shown even before its website is published, linked from the join page; the academy may edit them, and people are
 * asked to agree again after a change.
 */
final class LegalPagesTest extends AccessTestCase
{
    private function page(string $path, string $host = 'ubuntu.simuwork.test'): string
    {
        return 'http://'.$host.$path;
    }

    public function test_default_pages_carry_the_academy_details_and_the_locked_footer(): void
    {
        $this->ubuntu->forceFill(['contact_email' => 'info@ubuntu.test', 'contact_phone' => '0115550100', 'address' => ['line1' => '12 Main Rd', 'city' => 'Soweto', 'province' => 'Gauteng', 'postal_code' => '1804']])->save();

        $privacy = $this->get($this->page('/privacy'))->assertOk()->assertHeader('Content-Type', 'text/html; charset=UTF-8')->getContent();
        $this->assertStringContainsString('POPIA notice', (string) $privacy);
        $this->assertStringContainsString($this->ubuntu->name, (string) $privacy);
        $this->assertStringContainsString('12 Main Rd, Soweto, Gauteng, 1804', (string) $privacy);
        $this->assertStringContainsString('info@ubuntu.test', (string) $privacy);
        $this->assertStringContainsString('inforegulator.org.za', (string) $privacy);
        $this->assertStringContainsString('Developed and Maintained by Mayura Consultancy Services', (string) $privacy);
        $this->assertStringContainsString('https://www.mayuraconsultancy.com', (string) $privacy);
        $this->get($this->page('/terms'))->assertOk()->assertSee('Terms of Use')->assertSee('href="/privacy"', false)->assertSee('Developed and Maintained by Mayura Consultancy Services');
    }

    public function test_the_academy_edits_its_notice_people_agree_again_and_it_can_go_back_to_the_default(): void
    {
        [$admin, $token] = $this->person($this->ubuntu, 'tp_admin');
        [$learnerUser, $learner] = $this->person($this->ubuntu, 'learner');
        $h = $this->bearer($token) + ['Accept' => 'application/json'];

        $this->fresh()->getJson('http://ubuntu.simuwork.test/api/v1/academy/legal', $h)->assertOk()->assertJsonPath('data.privacy.custom', false)->assertJsonPath('data.terms.url', fn ($u) => str_ends_with((string) $u, '/terms'));
        $this->fresh()->putJson('http://ubuntu.simuwork.test/api/v1/academy/legal/privacy', ['body' => 'x'], $this->bearer($learner) + ['Accept' => 'application/json'])->assertForbidden();

        $this->fresh()->putJson('http://ubuntu.simuwork.test/api/v1/academy/legal/privacy', ['body' => "## Our promise\n\nWe keep it safe.<script>alert(1)</script>", 'officer' => 'Nomvula Dube, privacy@ubuntu.test'], $h)
            ->assertOk()->assertJsonPath('data.privacy.custom', true)->assertJsonPath('data.privacy.version', 1)->assertJsonPath('data.officer', 'Nomvula Dube, privacy@ubuntu.test');
        $this->assertAudited('legal.updated');
        $html = (string) $this->fresh()->get($this->page('/privacy'))->assertOk()->getContent();
        $this->assertStringContainsString('<h2>Our promise</h2>', $html);
        $this->assertStringNotContainsString('<script>', $html); // typed HTML is stripped

        // Everyone agreed to version "2026-11" before; the academy's edit asks them again (the admin who published it agreed).
        $outstanding = fn (User $u) => app(TenantContext::class)->runAs($this->ubuntu, fn () => app(ConsentService::class)->outstanding(User::query()->findOrFail($u->id)));
        $this->assertSame(['popia_processing'], $outstanding($learnerUser));
        $this->assertSame([], $outstanding($admin));

        $this->fresh()->putJson('http://ubuntu.simuwork.test/api/v1/academy/legal/privacy', ['reset' => true], $h)->assertOk()->assertJsonPath('data.privacy.custom', false)->assertJsonPath('data.privacy.version', 2);
        $this->assertAudited('legal.reset');
        $this->fresh()->get($this->page('/privacy'))->assertOk()->assertSee('Who we are')->assertSee('Nomvula Dube');

        // Another academy's notice is untouched.
        app(TenantContext::class)->clear();
        $this->get($this->page('/privacy', 'lebone.simuwork.test'))->assertOk()->assertDontSee('Nomvula Dube');
    }
}
