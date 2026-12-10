<?php

declare(strict_types=1);

namespace Tests\Feature\Studio;

use App\Jobs\BuildProgrammeItem;
use App\Models\Activity;
use App\Models\AssessmentTask;
use App\Models\Programme;
use App\Models\User;
use App\Programmes\GuideImporter;
use App\Programmes\ProgrammeBuild;
use App\Tenancy\TenantContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Access\AccessTestCase;

/** B1: import the curriculum, build every outcome's lesson, simulator and assessment, then review and publish them together. */
final class ProgrammeBuildTest extends AccessTestCase
{
    private string $admin;

    private User $adminUser;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.anthropic.key' => 'test-key', 'services.anthropic.model' => 'claude-test']);
        app(GuideImporter::class)->import(publish: true);
        app(TenantContext::class)->clear();
        [$this->adminUser, $this->admin] = $this->person(null, 'super_admin');
    }

    /** @param array<string, mixed> $body */
    private function hq(string $method, string $path, array $body = [], ?string $token = null): TestResponse
    {
        return $this->fresh()->json($method, $this->url('/platform'.$path, self::HQ), $body, $this->bearer($token ?? $this->admin));
    }

    /** @param array<string, mixed> ...$json */
    private function ai(array ...$json): void
    {
        $seq = Http::sequence();
        foreach ($json as $j) {
            $seq->push(['content' => [['type' => 'text', 'text' => json_encode($j)]]]);
        }
        Http::fake(['api.anthropic.com/*' => $seq]);
    }

    public function test_hq_imports_the_curriculum_and_publishes_it_as_the_next_version(): void
    {
        $structure = [
            'summary' => 'Systems support technicians keep servers and networks running.', 'purpose' => 'To support systems.',
            'qualifications' => [['kind' => 'occupational certificate', 'title' => 'Occupational Certificate: Systems Support', 'saqa_id' => '118699', 'nqf_level' => 5, 'credits' => 150]],
            'duty_areas' => [
                ['title' => 'Maintain servers', 'outcomes' => [['statement' => 'Replace a failed disk in a RAID array following change control', 'plain_words' => 'Swap a broken server disk safely']], 'evidence' => [['description' => 'Signed change record', 'type' => 'document']]],
                ['title' => 'Support networks', 'outcomes' => [['statement' => 'Trace and repair a faulty network cable', 'plain_words' => 'Find and fix a bad cable'], ['statement' => 'Label patch panels', 'plain_words' => '']], 'evidence' => []],
            ],
            'to_confirm' => ['Credits for the workplace module'],
        ];
        $this->ai($structure);
        $file = UploadedFile::fake()->createWithContent('systems-support-curriculum.txt', str_repeat('Knowledge module 1: servers and storage. Practical module: replace a failed disk. ', 10));
        $preview = $this->fresh()->post($this->url('/platform/programmes/systems-support/curriculum/read', self::HQ), ['file' => $file], $this->bearer($this->admin) + ['Accept' => 'application/json'])
            ->assertOk()->json('data');
        $this->assertCount(2, $preview['duty_areas']);
        $this->assertSame('118699', $preview['qualifications'][0]['saqa_id']);
        $this->assertSame('systems-support-curriculum.txt', $preview['file']);

        $v = $this->hq('POST', '/programmes/systems-support/curriculum', ['structure' => $preview, 'publish' => true])->assertCreated()->json('data');
        $this->assertSame('published', $v['status']);
        $p = Programme::query()->where('code', 'systems-support')->firstOrFail();
        $board = app(ProgrammeBuild::class)->board($p);
        $this->assertSame(['SS-1.1', 'SS-2.1', 'SS-2.2'], array_column($board['outcomes'], 'code'));
        $this->assertSame(['lesson' => 3, 'simulator' => 3, 'assessment' => 3], $board['missing']);

        // Someone without the right can't import.
        [, $designer] = $this->person(null, 'scenario_designer');
        $this->hq('POST', '/programmes/systems-support/curriculum', ['structure' => $preview], $designer)->assertForbidden();
    }

    public function test_one_click_queues_every_missing_item_and_each_item_is_drafted_for_review(): void
    {
        $p = Programme::query()->where('code', 'systems-support')->firstOrFail();
        $board = $this->hq('GET', '/programmes/systems-support/build')->assertOk()->json('data');
        $n = count($board['outcomes']);
        $this->assertGreaterThan(10, $n);

        Bus::fake();
        $state = $this->hq('POST', '/programmes/systems-support/build', ['kinds' => ['lesson', 'simulator', 'assessment']])->assertAccepted()->json('data');
        $this->assertSame($n * 3, $state['total']);
        $this->assertSame(['simulator', 'lesson', 'assessment'], array_column(array_slice($state['items'], 0, 3), 'kind')); // simulator first, so the lesson can link to it
        Bus::assertChained(array_fill(0, $n * 3, BuildProgrammeItem::class));
        $this->hq('POST', '/programmes/systems-support/build', ['kinds' => ['lesson']])->assertUnprocessable(); // one build at a time

        // Each item, as the queue runs it: an AI draft linked to its outcome, never marked as reviewed.
        $code = $board['outcomes'][0]['code'];
        $actor = $this->adminUser;
        $this->ai(
            ['title' => 'Swap a failed disk', 'summary' => 'Replace the failed RAID disk.', 'scene' => 'server-room', 'family' => 'Servers', 'difficulty' => 'medium', 'outcomes' => [],
                'job' => ['minutes' => 8, 'customer' => 'The RAID shows degraded.'],
                'steps' => [['id' => 'strap', 'type' => 'tap', 'target' => 'strap', 'prompt' => 'Strap on.', 'why' => 'Static.'], ['id' => 'pull', 'type' => 'tap', 'target' => 'disk-failed', 'prompt' => 'Pull the failed disk.', 'why' => 'It is the amber one.']]],
            ['blocks' => [['type' => 'avatar', 'script' => 'Hello, today we swap a disk.', 'presenter' => 'thandi'], ['type' => 'text', 'text' => 'A RAID keeps data safe when one disk fails.'],
                ['type' => 'check', 'question' => 'Which disk do you pull?', 'options' => ['The amber one', 'Any'], 'answer' => 0, 'explain' => 'The amber light marks the failed disk.']]],
            ['questions' => [['type' => 'single', 'prompt' => 'A RAID 5 shows degraded. What first?', 'options' => ['Check the change is approved', 'Pull any disk'], 'answer' => 0, 'explain' => 'Change control first.', 'outcome' => $code, 'marks' => 1]]],
        );
        $build = app(ProgrammeBuild::class);
        Cache::put(ProgrammeBuild::key($p->id), $state);
        foreach (['simulator', 'lesson', 'assessment'] as $k) {
            $build->make($p, $code, $k, $actor);
        }
        $row = collect($build->board($p)['outcomes'])->firstWhere('code', $code);
        foreach (['simulator', 'lesson', 'assessment'] as $k) {
            $this->assertNotNull($row[$k], $k);
            $this->assertTrue($row[$k]['ai'], "{$k} is marked as an AI draft");
            $this->assertFalse($row[$k]['reviewed'], "{$k} is never marked as reviewed by the build");
        }
        $this->assertSame(3, Cache::get(ProgrammeBuild::key($p->id))['done']);

        // Publish reviewed: nothing goes live until an expert has reviewed it.
        $res = $this->hq('POST', '/programmes/systems-support/build/publish')->assertOk()->json('data');
        $this->assertSame([], $res['published']);
        $this->assertGreaterThanOrEqual(3, $res['waiting']);
        $this->assertSame(0, Activity::query()->where('code', $row['lesson']['code'])->where('status', 'published')->count());
        $this->assertSame(0, AssessmentTask::query()->where('code', $row['assessment']['code'])->where('status', 'published')->count());
    }
}
