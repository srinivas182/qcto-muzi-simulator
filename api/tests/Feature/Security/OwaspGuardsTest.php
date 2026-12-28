<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Security\SafeUrl;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;
use Tests\Feature\Access\AccessTestCase;

/**
 * SEC-7: standing guards from the OWASP Top 10 (2025) and API Security Top 10 (2023) review
 * (docs/security/owasp-review.md). Each test fails when new code reopens a class of hole.
 */
final class OwaspGuardsTest extends AccessTestCase
{
    /** Every API route that works without signing in. Each is a sign-in step, a link with its own secret token, or public on purpose. */
    private const PUBLIC = ['attend.act', 'attend.challenge', 'attend.help', 'attend.push', 'auth.device-check', 'auth.login', 'auth.otp.request', 'auth.otp.verify', 'auth.passkey', 'auth.passkey.options', 'auth.password.forgot', 'auth.password.reset', 'auth.secure', 'auth.two-factor.challenge', 'badges.check', 'checklists.show', 'documents.check', 'documents.check.file', 'health', 'internal.domain-allowed', 'interview.book', 'interview.code', 'interview.open', 'interview.verify', 'interview.view', 'invitations.accept', 'invitations.code', 'invitations.show', 'learn.documents.file', 'mentor.code', 'mentor.days', 'mentor.decide', 'mentor.open', 'mentor.statement', 'mentor.verify', 'payments.notify', 'platform.auth.device-check', 'platform.auth.login', 'platform.auth.passkey', 'platform.auth.passkey.options', 'platform.auth.password.forgot', 'platform.auth.password.reset', 'platform.auth.secure', 'platform.auth.two-factor.challenge', 'presenter-trial.choose', 'presenter-trial.show', 'push.key', 'sign.code', 'sign.document', 'sign.open', 'sign.sign', 'sign.verify', 'sign.view', 'signup.address', 'signup.codes', 'signup.link', 'signup.link.store', 'signup.offer', 'signup.quote', 'signup.store', 'signup.website-preview', 'site.preview.confirm', 'site.preview.run', 'site.preview.signup', 'site.taster', 'tenant.current', 'trap'];

    /** @return list<Route> */
    private function apiRoutes(): array
    {
        return array_values(array_filter(Router::getRoutes()->getRoutes(), fn (Route $r) => str_starts_with($r->uri(), 'api/')));
    }

    /** @return list<string> */
    private function middleware(Route $r): array
    {
        return array_values(array_filter($r->gatherMiddleware(), 'is_string'));
    }

    /** A01 Broken access control, API2/API5: a new route is signed-in unless someone adds it here on purpose. */
    public function test_every_api_route_needs_a_sign_in_except_the_reviewed_public_ones(): void
    {
        $public = [];
        foreach ($this->apiRoutes() as $r) {
            if (! collect($this->middleware($r))->contains(fn (string $m) => str_starts_with($m, 'auth'))) {
                $public[] = substr((string) $r->getName(), strlen('api.v1.'));
            }
        }
        sort($public);
        $this->assertSame(self::PUBLIC, $public, 'A route without auth:sanctum: add a sign-in, or review it and add it to PUBLIC');
    }

    /** API4 Unrestricted resource consumption, A07: every public route that does something is rate-limited. */
    public function test_every_public_route_is_rate_limited(): void
    {
        foreach ($this->apiRoutes() as $r) {
            $mw = collect($this->middleware($r));
            if ($mw->contains(fn (string $m) => str_starts_with($m, 'auth')) || in_array($r->getName(), ['api.v1.health', 'api.v1.trap', 'api.v1.tenant.current'], true)) {
                continue;
            }
            $this->assertTrue($mw->contains(fn (string $m) => str_starts_with($m, 'throttle')), "Public route {$r->getName()} has no rate limit");
        }
    }

    /** A05 Injection: no SQL is built by pasting values into strings (bindings or quoting only). */
    public function test_no_raw_sql_is_built_by_pasting_values(): void
    {
        $found = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path())) as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php' || str_ends_with($file->getPathname(), 'Tenancy/Rls.php')) {
                continue; // Rls.php puts table names from code (never input) into policy statements
            }
            $code = (string) file_get_contents($file->getPathname());
            if (preg_match_all('/(whereRaw|selectRaw|orderByRaw|havingRaw|groupByRaw|DB::raw|DB::select|DB::statement|DB::unprepared)\(\s*("[^"]*\$|\'[^\']*\'\s*\.\s*\$)/', $code, $m) > 0) {
                $found[] = $file->getFilename();
            }
        }
        $this->assertSame([], $found);
    }

    /** API3 / A08 Mass assignment: models list what may be filled; only the audit log (written by code alone) is open. */
    public function test_models_never_accept_any_field_from_a_request(): void
    {
        $open = [];
        foreach (glob(app_path('Models/*.php')) ?: [] as $file) {
            if (str_contains((string) file_get_contents($file), 'protected $guarded = [];')) {
                $open[] = basename($file);
            }
        }
        $this->assertSame(['AuditLog.php'], $open);
    }

    /** API7 Server-side request forgery: an address someone typed in never reaches the server's own network. */
    public function test_fetching_a_typed_in_address_never_reaches_the_servers_own_network(): void
    {
        foreach (['https://127.0.0.1/logo.png', 'https://169.254.169.254/latest/meta-data/', 'https://10.0.0.5/x.png', 'https://[::1]/x.png',
            'https://192.168.1.1/x.png', 'http://8.8.8.8/x.png', 'https://8.8.8.8:8443/x.png', 'https://user:pw@8.8.8.8/x.png', 'file:///etc/passwd', 'gopher://8.8.8.8/'] as $url) {
            $this->assertSame([], SafeUrl::publicAddresses($url), $url);
            $this->assertNull(SafeUrl::get($url), $url);
        }
        $this->assertSame(['8.8.8.8'], SafeUrl::publicAddresses('https://8.8.8.8/logo.png'));
    }

    /** A01 / POPIA: exports of many people's details ask "Confirm it's you" when the last confirmation is old. */
    public function test_bulk_exports_of_peoples_details_need_a_recent_confirmation(): void
    {
        config(['identity.confirm_minutes' => 15]);
        [, $token] = $this->person($this->ubuntu, 'tp_admin', ['email' => 'nomsa@ubuntuskills.co.za']);
        $this->travel(20)->minutes();
        $this->fresh()->getJson($this->url('/applications.csv'), $this->bearer($token))->assertStatus(428)->assertJsonPath('code', 'confirm_needed');
    }

    /** A02 Misconfiguration / A10 Exceptions: a crash on the live site shows a plain message, never code or settings. */
    public function test_a_crash_shows_no_internal_details_on_the_live_site(): void
    {
        config(['app.debug' => false]);
        Router::middleware('api')->get('api/v1/_crash-test', fn () => throw new \RuntimeException('secret detail DB_PASSWORD=x'));
        $res = $this->getJson($this->url('/_crash-test'))->assertStatus(500);
        $this->assertStringNotContainsString('secret detail', (string) $res->getContent());
        $this->assertStringNotContainsString('.php', (string) $res->getContent());
    }
}
