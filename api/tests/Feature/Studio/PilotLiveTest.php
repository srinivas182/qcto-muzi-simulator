<?php

declare(strict_types=1);

namespace Tests\Feature\Studio;

use App\Content\ContentWave;
use App\Models\Activity;
use App\Models\AssessmentTask;
use App\Models\Programme;
use App\Models\User;
use App\Programmes\GuideImporter;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Access\AccessTestCase;

/**
 * Pilot go-live (Srini, 13 Dec 2026): HQ puts a programme's lessons, simulators and knowledge tests live before the
 * experts' review. Nothing is marked as reviewed: tests stay in the review queue and simulators await validation.
 */
final class PilotLiveTest extends AccessTestCase
{
    private User $adminUser;

    private string $admin;

    protected function setUp(): void
    {
        parent::setUp();
        app(GuideImporter::class)->import(publish: true);
        app(ContentWave::class)->load('technical-support');
        app(TenantContext::class)->clear();
        [$this->adminUser, $this->admin] = $this->person(null, 'super_admin');
    }

    public function test_a_platform_admin_puts_everything_live_before_review_without_marking_anything_reviewed(): void
    {
        $version = Programme::query()->where('code', 'technical-support')->firstOrFail()->published()->firstOrFail();
        $tests = fn () => AssessmentTask::query()->where('programme_version_id', $version->id)->where('kind', 'test');
        $this->assertSame(0, $tests()->where('status', 'published')->count()); // question banks wait for an expert
        $one = $tests()->firstOrFail();
        $this->hq('POST', "/assessment-tasks/{$one->id}/publish")->assertUnprocessable(); // still the rule without the pilot

        // Only a platform admin turns the pilot on.
        [, $sme] = $this->fresh()->person(null, 'sme_reviewer', ['email' => 'nomsa@muzhi.test']);
        $this->hq('PUT', '/programmes/technical-support/pilot', ['on' => true], $sme)->assertForbidden();
        $done = $this->hq('PUT', '/programmes/technical-support/pilot', ['on' => true])->assertOk()->json('published');
        $this->assertSame([6, []], [$done['tests'], $done['held']]);
        $this->hq('GET', '/programmes/technical-support')->assertJsonPath('data.programme.pilot_live', true);
        $this->assertAudited('programmes.pilot_live');

        // Everything is live, and still waits for the experts: no review on record, the tests stay in their queue.
        $this->assertSame(0, Activity::query()->where('programme_version_id', $version->id)->where('status', '<>', Activity::PUBLISHED)->count());
        $this->assertSame(6, $tests()->where('status', 'published')->count());
        $live = $tests()->firstOrFail();
        $this->assertArrayNotHasKey('by', (array) ($live->content['review']['en'] ?? []));
        $queue = collect($this->hq('GET', '/review-queue', [], $sme)->assertOk()->json('data'))->pluck('code');
        $this->assertTrue($queue->contains($live->code));
        $this->assertFalse((bool) DB::table('simulator_reviews')->where('status', 'validated')->exists());

        // A simulator may be offered on the websites before validation while the pilot is on.
        $sim = Activity::query()->where('programme_version_id', $version->id)->where('kind', Activity::SCENARIO)->firstOrFail();
        [, $manager] = $this->fresh()->person(null, 'content_manager', ['email' => 'content@mayuraconsultancy.com']);
        $this->hq('PUT', "/simulators/{$sim->id}/preview", ['level' => 'open'], $manager)->assertOk();

        // Content loaded later goes live in the same way.
        app(TenantContext::class)->runAs(null, function () use ($live): void {
            $new = $live->replicate();
            $new->forceFill(['code' => 'TS-K99', 'status' => 'draft', 'content' => [], 'published_at' => null])->save();
            DB::table('assessment_task_outcomes')->insert(array_map(fn ($c) => ['assessment_task_id' => $new->id, 'outcome_code' => $c], $live->outcomeCodes()));
        }, platform: true);
        app(TenantContext::class)->clear();
        app(ContentWave::class)->load('technical-support');
        $this->assertSame('published', $tests()->where('code', 'TS-K99')->value('status'));

        // Off: nothing new goes live unreviewed; what is live stays live.
        $this->hq('PUT', '/programmes/technical-support/pilot', ['on' => false])->assertOk()->assertJsonPath('data.pilot_live', false);
        $this->assertSame(7, $tests()->where('status', 'published')->count());
    }

    public function test_a_test_carried_onto_a_curriculum_goes_live_with_its_questions_on_the_earlier_outcomes(): void
    {
        // As in production on 13 Dec: the tests came across to the curriculum version unlinked, their questions still
        // tagged with the earlier workplace outcomes (kept as source outcomes until the crosswalk is confirmed).
        $version = Programme::query()->where('code', 'technical-support')->firstOrFail()->published()->firstOrFail();
        app(TenantContext::class)->runAs(null, function () use ($version): void {
            foreach (AssessmentTask::query()->where('programme_version_id', $version->id)->where('kind', 'test')->get() as $t) {
                $t->forceFill(['source_outcomes' => $t->outcomeCodes()])->save();
                DB::table('assessment_task_outcomes')->where('assessment_task_id', $t->id)->delete();
            }
        }, platform: true);
        app(TenantContext::class)->clear();

        $done = $this->hq('PUT', '/programmes/technical-support/pilot', ['on' => true])->assertOk()->json('published');
        $this->assertSame([6, []], [$done['tests'], $done['held']]);
    }

    /** @param array<string, mixed> $body */
    private function hq(string $method, string $path, array $body = [], ?string $token = null): TestResponse
    {
        return $this->fresh()->json($method, $this->url('/platform'.$path, self::HQ), $body, $this->bearer($token ?? $this->admin));
    }
}
