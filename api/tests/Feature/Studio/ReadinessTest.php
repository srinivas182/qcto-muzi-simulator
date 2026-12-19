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
        // U5-3 (preview H1): the programme's status, the totals for the table, and per topic the video, pools and reviews.
        $this->assertContains($ts['status'], ['live', 'building', 'in_review']);
        $this->assertSame(count($ts['topics']) * 30, $ts['totals']['bank_target']);
        $this->assertGreaterThan(0, $ts['totals']['simulators']);
        $this->assertSame(['videos', 'guided', 'practice', 'job', 'bank', 'validated', 'comments'], array_values(array_intersect(array_keys($ts['topics'][0]), ['videos', 'guided', 'practice', 'job', 'bank', 'validated', 'comments'])));
        // 19 Dec 2026: the Quiz column counts every check question, the lesson's question bank included (the topic quiz uses them all).
        foreach ($ts['topics'] as $topic) {
            $this->assertSame($topic['bank'], $topic['questions']);
            $this->assertSame($topic['bank'] >= 5, $topic['has']['quiz'] ?? $topic['bank'] >= 5);
        }

        // The AI's tokens this month, in rand (an estimate from the configured prices).
        config(['services.anthropic.price_in_usd_per_mtok' => 3.0, 'services.anthropic.price_out_usd_per_mtok' => 15.0, 'services.anthropic.usd_zar' => 20.0]);
        AiUsage::record('claude-test', 1_000_000, 100_000);
        AiUsage::record('claude-test', 1_000_000, 100_000);
        $this->assertEquals(['spent' => 180, 'budget' => null, 'left' => null, 'calls' => 2], $this->hq('GET', '/readiness')->json('data.month'));

        $estimate = $this->hq('GET', '/programmes/technical-support/build/estimate?kinds[]=lesson&kinds[]=simulator')->assertOk()->json('data');
        $this->assertSame(['lesson', 'simulator', 'pool', 'pool_jobs'], array_keys($estimate['counts']));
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

    public function test_u4_2_the_topic_editor_lists_each_topic_and_generates_for_one_topic_only(): void
    {
        $data = $this->hq('GET', '/programmes/technical-support/topics')->assertOk()->json('data');
        $this->assertNotNull($data['version']);
        $topic = collect($data['topics'])->first(fn (array $t) => $t['simulators'] !== []);
        $this->assertNotEmpty($topic['outcomes']);
        $this->assertArrayHasKey('video', $topic['lessons'][0] ?? ['video' => false]);
        $this->assertSame(['open' => 0, 'wrong' => 0], $topic['feedback']);
        $codes = array_column($topic['outcomes'], 'code');
        $one = $this->hq('GET', '/programmes/technical-support/build/estimate?kinds[]=assessment&'.implode('&', array_map(fn ($c) => 'outcomes[]='.urlencode($c), $codes)))->json('data.counts.assessment');
        $all = $this->hq('GET', '/programmes/technical-support/build/estimate?kinds[]=assessment')->json('data.counts.assessment');
        $this->assertLessThanOrEqual($all, $one);
        config(['services.anthropic.key' => 'test-key']);
        Bus::fake();
        if ($one > 0) {
            $state = $this->hq('POST', '/programmes/technical-support/build', ['kinds' => ['assessment'], 'outcomes' => $codes])->assertAccepted()->json('data');
            $this->assertSame($one, $state['total']);
            $this->assertSame([], array_values(array_diff(array_column($state['items'], 'outcome'), $codes)));
        }
    }

    public function test_u5_3_hq_adds_a_programme_by_name_and_short_code(): void
    {
        $r = $this->hq('POST', '/programmes', ['title' => 'Cyber Security Analyst', 'prefix' => 'CSA'])->assertCreated();
        $this->assertSame('cyber-security-analyst', $r->json('data.code'));
        $this->hq('POST', '/programmes', ['title' => 'Cyber Security Analyst', 'prefix' => 'CSA'])->assertUnprocessable()->assertJsonValidationErrors('prefix');
        $this->assertSame('cyber-security-analyst-2', $this->hq('POST', '/programmes', ['title' => 'Cyber Security Analyst', 'prefix' => 'CSA2'])->json('data.code'));
        $this->hq('POST', '/programmes', ['title' => 'X', 'prefix' => 'bad'])->assertUnprocessable();
        $row = collect($this->hq('GET', '/readiness')->json('data.programmes'))->firstWhere('code', 'cyber-security-analyst');
        $this->assertSame('needs_curriculum', $row['status']);
        $this->assertAudited('programme.created');
    }

    /** @param array<string, mixed> $body */
    private function hq(string $method, string $path, array $body = []): TestResponse
    {
        return $this->fresh()->json($method, $this->url('/platform'.$path, self::HQ), $body, $this->bearer($this->admin));
    }
}
