<?php

declare(strict_types=1);

namespace Tests\Feature\Studio;

use App\Ai\AiUsage;
use App\Content\ContentWave;
use App\Programmes\GuideImporter;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Access\AccessTestCase;

/** U4-1: the readiness grid, the cost estimate and the monthly AI budget checked before "Generate missing". */
final class ReadinessTest extends AccessTestCase
{
    private string $admin;

    protected function setUp(): void
    {
        parent::setUp();
        app(GuideImporter::class)->import(publish: true);
        app(ContentWave::class)->load('technical-support');
        app(TenantContext::class)->clear();
        [, $this->admin] = $this->person(null, 'super_admin');
    }

    public function test_the_grid_the_estimate_and_the_budget_check(): void
    {
        $grid = collect($this->hq('GET', '/readiness')->assertOk()->json('data.programmes'))->keyBy('code');
        $ts = $grid['technical-support'];
        $this->assertNotEmpty($ts['topics']);
        $this->assertSame(count($ts['topics']), $ts['ready'] + $ts['partly'] + $ts['missing']);
        $this->assertContains($ts['topics'][0]['status'], ['ready', 'partly', 'missing']);
        $this->assertArrayHasKey('simulators', $ts['topics'][0]);

        // The AI's tokens this month, in rand (an estimate from the configured prices).
        config(['services.anthropic.price_in_usd_per_mtok' => 3.0, 'services.anthropic.price_out_usd_per_mtok' => 15.0, 'services.anthropic.usd_zar' => 20.0]);
        AiUsage::record('claude-test', 1_000_000, 100_000);
        AiUsage::record('claude-test', 1_000_000, 100_000);
        $this->assertEquals(['spent' => 180, 'budget' => null, 'left' => null, 'calls' => 2], $this->hq('GET', '/readiness')->json('data.month'));

        $estimate = $this->hq('GET', '/programmes/technical-support/build/estimate?kinds[]=lesson&kinds[]=simulator')->assertOk()->json('data');
        $this->assertSame(['lesson', 'simulator'], array_keys($estimate['counts']));
        $this->assertFalse($estimate['ai']);
        // No AI key: Generate missing says so first.
        $this->hq('POST', '/programmes/technical-support/build', ['kinds' => ['lesson']])->assertUnprocessable()->assertJsonPath('errors.build.0', 'Add the AI key in HQ → Integrations first.');

        // With a key and a budget too small, it stops before anything starts; with room, it starts.
        config(['services.anthropic.key' => 'test-key']);
        Http::fake();
        Bus::fake();
        $this->hq('PUT', '/readiness/budget', ['zar' => 181])->assertOk()->assertJsonPath('data.left', 1);
        $this->hq('POST', '/programmes/technical-support/build', ['kinds' => ['lesson', 'simulator', 'assessment']])->assertUnprocessable();
        Bus::assertNothingDispatched();
        $this->hq('PUT', '/readiness/budget', ['zar' => null])->assertOk()->assertJsonPath('data.budget', null);
        $this->hq('POST', '/programmes/technical-support/build', ['kinds' => ['lesson']])->assertAccepted();
        $this->assertAudited('platform.setting_saved');
    }

    /** @param array<string, mixed> $body */
    private function hq(string $method, string $path, array $body = []): TestResponse
    {
        return $this->fresh()->json($method, $this->url('/platform'.$path, self::HQ), $body, $this->bearer($this->admin));
    }
}
