<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Notifications\SecurityAlert;
use App\Security\Threats;
use App\Security\TrustedProxies;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Access\AccessTestCase;

/** SEC-4: attack paths, scans and guessing get an address blocked for a while; HQ sees it and can lift it. */
final class AttackWatchTest extends AccessTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['identity.security_alert_email' => 'security@mayuraconsultancy.test']);
    }

    private function events(string $kind): int
    {
        return app(TenantContext::class)->runAs(null, fn () => DB::table('security_events')->where('kind', $kind)->count(), platform: true);
    }

    public function test_an_attack_path_blocks_the_address_for_a_day_and_emails_the_security_address(): void
    {
        Notification::fake();
        $from = ['REMOTE_ADDR' => '198.51.100.7'];
        $this->withServerVariables($from)->getJson($this->url('/health'))->assertOk();
        $this->withServerVariables($from)->get($this->url('/trap'), ['X-Original-Path' => '/.env'])->assertNotFound();

        $this->withServerVariables($from)->getJson($this->url('/health'))->assertForbidden()->assertHeader('Retry-After');
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.8'])->getJson($this->url('/health'))->assertOk(); // others are not affected
        $this->assertSame(1, $this->events('trap'));
        Notification::assertSentOnDemand(SecurityAlert::class, fn (SecurityAlert $n) => $n->kind === 'blocked' && $n->ip === '198.51.100.7');

        $this->travel(25)->hours();
        $this->withServerVariables($from)->getJson($this->url('/health'))->assertOk(); // blocks end by themselves
    }

    public function test_an_allowed_address_is_never_blocked(): void
    {
        config(['security.allow_ips' => ['198.51.100.0/24']]);
        $from = ['REMOTE_ADDR' => '198.51.100.9'];
        $this->withServerVariables($from)->get($this->url('/trap'))->assertNotFound();
        $this->withServerVariables($from)->getJson($this->url('/health'))->assertOk();
    }

    public function test_many_wrong_sign_ins_and_scans_from_one_address_block_it(): void
    {
        config(['security.rules.login_failed.max' => 3, 'security.rules.refused.max' => 4]);
        $this->userIn($this->ubuntu, ['email' => 'nomsa@ubuntuskills.co.za']);
        $guesser = ['REMOTE_ADDR' => '203.0.113.20'];
        for ($i = 0; $i < 3; $i++) {
            $this->withServerVariables($guesser)->postJson($this->url('/auth/login'), ['email' => "user{$i}@ubuntuskills.co.za", 'password' => 'guess'])->assertStatus(422);
        }
        $this->withServerVariables($guesser)->postJson($this->url('/auth/login'), ['email' => 'nomsa@ubuntuskills.co.za', 'password' => 'correct-horse-battery'])->assertForbidden();
        $this->assertSame(3, $this->events('login_failed'));

        $scanner = ['REMOTE_ADDR' => '203.0.113.30'];
        for ($i = 0; $i < 4; $i++) {
            $this->withServerVariables($scanner)->getJson($this->url("/no-such-page-{$i}"))->assertNotFound();
        }
        $this->withServerVariables($scanner)->getJson($this->url('/health'))->assertForbidden();
        // Signed-out answers are not counted: a school's shared address with expired sign-ins is never blocked.
        $school = ['REMOTE_ADDR' => '203.0.113.40'];
        for ($i = 0; $i < 6; $i++) {
            $this->withServerVariables($school)->getJson($this->url('/auth/me'))->assertUnauthorized();
        }
        $this->withServerVariables($school)->getJson($this->url('/health'))->assertOk();
    }

    public function test_the_real_address_comes_from_cloudflare_only(): void
    {
        // Through Cloudflare: the visitor's address is used, not Cloudflare's.
        $this->withServerVariables(['REMOTE_ADDR' => '162.158.10.1'])->get($this->url('/trap'), ['X-Forwarded-For' => '41.13.200.5'])->assertNotFound();
        $this->assertTrue(Threats::isBlocked('41.13.200.5'));
        $this->assertFalse(Threats::isBlocked('162.158.10.1'));
        $this->withServerVariables(['REMOTE_ADDR' => '162.158.10.1'])->getJson($this->url('/health'), ['X-Forwarded-For' => '41.13.200.5'])->assertForbidden();
        $this->withServerVariables(['REMOTE_ADDR' => '162.158.10.1'])->getJson($this->url('/health'), ['X-Forwarded-For' => '41.13.200.6'])->assertOk();
        // From anyone else the header is ignored, so nobody can get someone else blocked or hide behind a fake address.
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.50'])->get($this->url('/trap'), ['X-Forwarded-For' => '41.13.200.99'])->assertNotFound();
        $this->assertTrue(Threats::isBlocked('192.0.2.50'));
        $this->assertFalse(Threats::isBlocked('41.13.200.99'));
    }

    public function test_two_countries_within_two_hours_raise_an_alert(): void
    {
        Notification::fake();
        $this->userIn($this->ubuntu, ['email' => 'nomsa@ubuntuskills.co.za']);
        $login = fn (string $ip, string $country) => $this->withServerVariables(['REMOTE_ADDR' => '172.64.1.1'])
            ->postJson($this->url('/auth/login'), ['email' => 'nomsa@ubuntuskills.co.za', 'password' => 'correct-horse-battery'], ['X-Forwarded-For' => $ip, 'CF-IPCountry' => $country])->assertOk();
        $login('41.13.1.1', 'ZA');
        $this->travel(30)->minutes();
        $login('102.89.1.1', 'NG');
        $this->assertSame(1, $this->events('impossible_travel'));
        Notification::assertSentOnDemand(SecurityAlert::class, fn (SecurityAlert $n) => $n->kind === 'impossible_travel');

        // A country header from outside Cloudflare means nothing.
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.60'])->postJson($this->url('/auth/login'), ['email' => 'nomsa@ubuntuskills.co.za', 'password' => 'correct-horse-battery'], ['CF-IPCountry' => 'RU'])->assertOk();
        $this->assertSame(0, app(TenantContext::class)->runAs(null, fn () => DB::table('security_events')->where('country', 'RU')->count(), platform: true));
    }

    public function test_hq_sees_the_events_and_lifts_a_block_but_others_cannot(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.70'])->get($this->url('/trap'))->assertNotFound();
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1']); // HQ works from elsewhere
        [, $admin] = $this->person(null, 'super_admin', ['email' => 'srini@mayuraconsultancy.com']);
        $page = $this->url('/platform/security', self::HQ);

        $data = $this->fresh()->getJson($page, $this->bearer($admin))->assertOk()->json('data');
        $this->assertSame('198.51.100.70', $data['blocks'][0]['ip']);
        $this->assertSame('trap', $data['blocks'][0]['reason']);
        $this->assertSame(1, collect($data['counts'])->firstWhere('kind', 'trap')['day']);
        $this->assertTrue($data['alert_email']);

        $after = $this->fresh()->postJson($this->url('/platform/security/blocks/198.51.100.70/lift', self::HQ), [], $this->bearer($admin))->assertOk()->json('data');
        $this->assertSame([], $after['blocks']);
        $this->assertFalse(Threats::isBlocked('198.51.100.70'));
        $this->assertAudited('security.block_lifted');

        [, $designer] = $this->fresh()->person(null, 'scenario_designer', ['email' => 'lwazi@mayuraconsultancy.com']);
        $this->fresh()->getJson($page, $this->bearer($designer))->assertForbidden();
    }

    public function test_the_edge_server_trusts_the_same_cloudflare_ranges(): void
    {
        $caddy = (string) file_get_contents(base_path('../deploy/Caddyfile'));
        preg_match('/trusted_proxies static private_ranges ([^\n]+)/', $caddy, $m);
        $edge = explode(' ', trim($m[1] ?? ''));
        $ours = array_values(array_filter(TrustedProxies::RANGES, fn (string $r) => ! in_array($r, ['127.0.0.1', '10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16', '::1', 'fc00::/7'], true)));
        $this->assertSame($ours, $edge);
        $this->assertStringContainsString('client_ip_headers CF-Connecting-IP X-Forwarded-For', $caddy);
        $this->assertStringContainsString('rewrite * /api/v1/trap', $caddy);
    }
}
