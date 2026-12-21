<?php

declare(strict_types=1);

namespace Tests\Feature\Programmes;

use App\Content\ContentWave;
use App\Models\Activity;
use App\Models\Programme;
use App\Programmes\GuideImporter;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Access\AccessTestCase;

/**
 * Pause a programme (Srini, 14 Dec 2026: "pause the other programmes so we only work on the ones Muzi sent"): hidden from
 * academies, sales and launch; nothing deleted; HQ resumes it any time.
 */
final class ProgrammeStatusTest extends AccessTestCase
{
    private string $admin;

    protected function setUp(): void
    {
        parent::setUp();
        app(GuideImporter::class)->import(publish: true);
        app(TenantContext::class)->clear();
        // 21 Dec 2026: an academy's catalogue lists programmes ready for learners (or held); here all are live.
        DB::table('programmes')->update(['pilot_live' => true]);
        Cache::forget('readiness:live-codes');
        [, $this->admin] = $this->person(null, 'super_admin');
    }

    public function test_a_paused_programme_leaves_the_academies_catalogue_and_launch_and_comes_back_on_resume(): void
    {
        [, $facilitator] = $this->fresh()->person($this->ubuntu, 'facilitator');
        $codes = fn () => array_column($this->fresh()->getJson($this->url('/programmes'), $this->bearer($facilitator))->assertOk()->json('data'), 'code');
        $this->assertContains('robotics', $codes());

        // Only a platform admin pauses.
        [, $sme] = $this->fresh()->person(null, 'sme_reviewer', ['email' => 'nomsa@muzhi.test']);
        $this->hq('PUT', '/programmes/robotics/status', ['status' => 'paused'], $sme)->assertForbidden();
        $this->hq('PUT', '/programmes/robotics/status', ['status' => 'paused', 'reason' => 'Not in the programmes Muzi sent'])->assertOk()->assertJsonPath('data.status', 'paused');
        $this->assertAudited('programmes.paused');

        $this->assertNotContains('robotics', $codes());
        $this->hq('GET', '/programmes/robotics')->assertOk()->assertJsonPath('data.programme.status', 'paused'); // HQ still sees it
        $this->hq('POST', '/programmes/robotics/launch')->assertUnprocessable();
        $this->hq('PUT', '/programmes/robotics/status', ['status' => 'gone'])->assertUnprocessable();

        $this->hq('PUT', '/programmes/robotics/status', ['status' => 'active'])->assertOk();
        $this->assertAudited('programmes.resumed');
        $this->assertContains('robotics', $codes());
    }

    public function test_deploy_does_not_load_content_for_a_paused_programme(): void
    {
        $this->hq('PUT', '/programmes/technical-support/status', ['status' => 'paused'])->assertOk();
        $loaded = app(ContentWave::class)->load();
        $this->assertArrayNotHasKey('technical-support', $loaded);
        $this->assertArrayHasKey('cellphone-repair', $loaded);
        // Loading it by name still works (HQ preparing it).
        app(ContentWave::class)->load('technical-support');
        $version = Programme::query()->where('code', 'technical-support')->firstOrFail()->published()->firstOrFail();
        $this->assertTrue(app(TenantContext::class)->runAs(null, fn () => Activity::query()->where('programme_version_id', $version->id)->exists(), platform: true));
    }

    /** @param array<string, mixed> $body */
    private function hq(string $method, string $path, array $body = [], ?string $token = null): TestResponse
    {
        return $this->fresh()->json($method, $this->url('/platform'.$path, self::HQ), $body, $this->bearer($token ?? $this->admin));
    }
}
