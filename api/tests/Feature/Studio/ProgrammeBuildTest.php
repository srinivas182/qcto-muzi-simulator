<?php

declare(strict_types=1);

namespace Tests\Feature\Studio;

use App\Jobs\LaunchProgramme;
use App\Jobs\RunProgrammeBuild;
use App\Learning\ActivityCatalogue;
use App\Learning\ScenarioStudio;
use App\Models\Activity;
use App\Models\AssessmentTask;
use App\Models\ClassTask;
use App\Models\Programme;
use App\Models\ProgrammeSource;
use App\Models\User;
use App\Programmes\ClassTasks;
use App\Programmes\GuideImporter;
use App\Programmes\ProgrammeBuild;
use App\Programmes\ProgrammeLaunch;
use App\Tenancy\TenantContext;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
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
        $this->assertSame(['SS-M1.1', 'SS-M2.1', 'SS-M2.2'], array_column($board['outcomes'], 'code')); // C6c: numbered by module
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
        Bus::assertDispatchedTimes(RunProgrammeBuild::class, 1); // U6-0: one runner works through the list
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

    public function test_b2_c6c_a_unit_standard_curriculum_import_numbers_by_module_brings_the_content_across_and_videos_wait_until_asked(): void
    {
        $p = Programme::query()->where('code', 'technical-support')->firstOrFail();
        $old = $p->published()->firstOrFail();
        $code = (string) DB::table('outcomes')->where('programme_version_id', $old->id)->value('code');
        app(TenantContext::class)->runAs(null, fn () => app(ActivityCatalogue::class)->create($old, ['kind' => Activity::LESSON, 'code' => 'TS-L99', 'title' => 'Old lesson', 'summary' => 'From the old curriculum', 'weight' => 1], [$code], $this->adminUser), platform: true);
        $before = Activity::query()->where('programme_version_id', $old->id)->count();
        $this->assertGreaterThan(0, $before);

        // A unit-standard qualification: one module per unit standard, more than the old limit of 12.
        $units = array_map(fn ($n) => ['title' => "US 149{$n}: Unit {$n}", 'credits' => $n === 10 ? 5 : null, 'outcomes' => [['statement' => "Specific outcome of unit {$n}", 'plain_words' => "Do unit {$n}"]], 'evidence' => []], range(10, 27));
        $this->ai(['summary' => 'Technical support.', 'purpose' => 'Support users.', 'qualifications' => [['kind' => 'national certificate', 'title' => 'FETC: IT: Technical Support', 'saqa_id' => '78964', 'nqf_level' => 4, 'credits' => 163]], 'duty_areas' => $units, 'to_confirm' => []]);
        $file = UploadedFile::fake()->createWithContent('technical-support-78964.md', str_repeat('US 14919 Resolve computer user problems. Specific outcome 1: receive the problem. ', 10));
        $preview = $this->fresh()->post($this->url('/platform/programmes/technical-support/curriculum/read', self::HQ), ['file' => $file], $this->bearer($this->admin) + ['Accept' => 'application/json'])->assertOk()->json('data');
        $this->assertCount(18, $preview['duty_areas']);
        Http::assertSent(fn ($r) => str_contains((string) json_encode($r->data()), 'one duty area per unit standard'));

        $this->hq('POST', '/programmes/technical-support/curriculum', ['structure' => $preview, 'publish' => true, 'fresh' => true])->assertCreated();
        $new = $p->published()->firstOrFail();
        $this->assertNotSame($old->id, $new->id);
        // C6c: outcomes are numbered by module, so no code means two things; the content comes across (B2's "fresh"
        // tick no longer leaves the programme empty) and keeps its earlier codes until an expert confirms the crosswalk.
        $codes = DB::table('outcomes')->where('programme_version_id', $new->id)->pluck('code')->all();
        $this->assertContains('TS-M1.1', $codes);
        $this->assertContains('TS-M18.1', $codes);
        $this->assertSame([], preg_grep('/^TS-\d/', $codes));
        $this->assertSame($before, Activity::query()->where('programme_version_id', $new->id)->count());
        $this->assertSame($before, Activity::query()->where('programme_version_id', $old->id)->count()); // cohorts on the old version keep it
        $carried = Activity::query()->where('programme_version_id', $new->id)->where('code', 'TS-L99')->firstOrFail();
        $this->assertSame([$code], $carried->source_outcomes);
        $this->assertSame([], $carried->outcomeCodes());
        $this->assertSame(['lesson' => 18, 'simulator' => 18, 'assessment' => 18], app(ProgrammeBuild::class)->board($p)['missing']);
        $this->assertSame(5, (int) DB::table('duty_areas')->where('programme_version_id', $new->id)->where('number', 1)->value('credits')); // J1: credits per unit

        // Generate without presenter videos: the lessons wait for a reviewed script before any video is made.
        config(['services.heygen.key' => 'x']);
        Bus::fake();
        $state = $this->hq('POST', '/programmes/technical-support/build', ['kinds' => ['lesson'], 'videos' => false])->assertAccepted()->json('data');
        $this->assertFalse($state['videos']);
        Bus::assertDispatchedTimes(RunProgrammeBuild::class, 1);
        $this->assertSame(18, $state['total']);
    }

    /** 16 Dec 2026: on the worker there is no context; the HQ actor (no tenant) must still be found, or nothing is built. */
    public function test_the_queued_jobs_find_the_hq_actor_without_a_context(): void
    {
        Http::fake(['*' => Http::response(['error' => ['message' => 'down']], 500)]);
        $p = app(TenantContext::class)->runAs(null, fn () => Programme::query()->where('code', 'technical-support')->firstOrFail(), platform: true);
        $item = ['outcome' => 'TS-1.1', 'kind' => 'lesson', 'status' => 'queued', 'code' => null, 'attempts' => 1];
        Cache::put(ProgrammeBuild::key($p->id), ['status' => 'running', 'total' => 1, 'done' => 0, 'failed' => 0, 'items' => [$item], 'actor' => $this->adminUser->id], now()->addHour());
        app(TenantContext::class)->clear();
        Bus::fake([RunProgrammeBuild::class]);
        (new RunProgrammeBuild($p->id))->handle(app(ProgrammeBuild::class));
        // The item was attempted (the AI being down marks it failed after its second try); before the fix it stayed "queued" untouched.
        $state = Cache::get(ProgrammeBuild::key($p->id));
        $this->assertSame('failed', $state['items'][0]['status']);
        $this->assertSame(1, $state['done'] + $state['failed']);
        $this->assertNotEmpty($state['items'][0]['reason']);

        app(TenantContext::class)->clear();
        Cache::forget(ProgrammeLaunch::key($p->id));
        Bus::fake();
        (new LaunchProgramme($p->id, $this->adminUser->id))->handle(app(ProgrammeLaunch::class));
        $this->assertNotNull(Cache::get(ProgrammeLaunch::key($p->id)));
    }

    /** U6-0: Pause, Resume and Stop; a failed item is tried once more with its reason; the budget pauses a build. */
    public function test_u6_0_a_build_can_be_paused_resumed_stopped_and_retries_with_reasons(): void
    {
        $p = app(TenantContext::class)->runAs(null, fn () => Programme::query()->where('code', 'systems-support')->firstOrFail(), platform: true);
        Bus::fake([RunProgrammeBuild::class]);
        $state = $this->hq('POST', '/programmes/systems-support/build', ['kinds' => ['assessment'], 'videos' => false])->assertAccepted()->json('data');
        $total = $state['total'];
        $this->assertGreaterThan(2, $total);

        // The AI is down: the first item is tried, fails, goes to the end of the list to be tried once more.
        Http::fake(['*' => Http::response(['error' => ['message' => 'Overloaded']], 529)]);
        $build = app(ProgrammeBuild::class);
        $first = Cache::get(ProgrammeBuild::key($p->id))['items'][0];
        $this->assertTrue($build->step($p->id));
        $s = Cache::get(ProgrammeBuild::key($p->id));
        $last = $s['items'][$total - 1];
        $this->assertSame([$first['outcome'], 'queued', 1], [$last['outcome'], $last['status'], $last['attempts']]);
        $this->assertSame('The AI service did not answer (HTTP 529). Try again.', $last['reason']);
        $this->assertSame('The AI service was busy.', ProgrammeBuild::reason(new \RuntimeException('overloaded_error')));
        $this->assertSame(0, $s['failed']);

        // Pause: the runner stops; a new build cannot start; Resume queues the runner again.
        $this->hq('POST', '/programmes/systems-support/build/pause')->assertOk()->assertJsonPath('data.status', 'paused');
        $this->assertFalse($build->step($p->id));
        $this->hq('POST', '/programmes/systems-support/build', ['kinds' => ['lesson']])->assertUnprocessable();
        $this->hq('POST', '/programmes/systems-support/build/pause')->assertUnprocessable();
        $this->hq('POST', '/programmes/systems-support/build/resume')->assertOk()->assertJsonPath('data.status', 'running');
        Bus::assertDispatchedTimes(RunProgrammeBuild::class, 2);

        // The monthly budget is used up: the build pauses itself with the reason, before the next item.
        DB::table('ai_usage')->insert(['month' => now()->format('Y-m'), 'model' => 'claude-test', 'input_tokens' => 1_000_000, 'output_tokens' => 1_000_000, 'calls' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->hq('PUT', '/readiness/budget', ['zar' => 1])->assertOk();
        $this->assertFalse($build->step($p->id));
        $s = Cache::get(ProgrammeBuild::key($p->id));
        $this->assertSame('paused', $s['status']);
        $this->assertStringContainsString('budget is used up', $s['reason']);

        // Stop: what is not made yet is skipped, the build is over, a new one may start.
        $finance = $this->person(null, 'support_finance')[1];
        $this->hq('POST', '/programmes/systems-support/build/stop', [], $finance)->assertForbidden();
        $this->hq('POST', '/programmes/systems-support/build/stop')->assertOk()->assertJsonPath('data.status', 'stopped');
        $s = Cache::get(ProgrammeBuild::key($p->id));
        $this->assertSame($total, collect($s['items'])->where('status', 'skipped')->count());
        $this->hq('POST', '/programmes/systems-support/build/resume')->assertUnprocessable();
        $this->assertTrue(app(TenantContext::class)->runAs(null, fn () => DB::table('audit_logs')->where('action', 'programmes.build_stop')->exists(), platform: true));
    }

    /** U6-0: a deploy restarted the worker mid-build: the watchdog starts the runner again, but never twice. */
    public function test_u6_0_the_watchdog_restarts_a_build_that_lost_its_runner(): void
    {
        $p = app(TenantContext::class)->runAs(null, fn () => Programme::query()->where('code', 'systems-support')->firstOrFail(), platform: true);
        $item = ['outcome' => 'SS-1.1', 'kind' => 'lesson', 'status' => 'working', 'code' => null, 'attempts' => 1, 'reason' => null];
        $put = fn (int $minutes) => Cache::put(ProgrammeBuild::key($p->id), ['status' => 'running', 'total' => 1, 'done' => 0, 'failed' => 0, 'items' => [$item], 'actor' => $this->adminUser->id, 'touched' => now()->subMinutes($minutes)->toIso8601String()]);
        $build = app(ProgrammeBuild::class);
        Bus::fake([RunProgrammeBuild::class]);

        $put(1);
        $this->assertSame([], $build->revive()); // still moving

        $put(5);
        $lock = Cache::lock(ProgrammeBuild::key($p->id).':runner', 60);
        $lock->get();
        $this->assertSame([], $build->revive()); // an item is still being made
        $lock->release();
        $this->assertSame([$p->id], $build->revive());
        Bus::assertDispatchedTimes(RunProgrammeBuild::class, 1);
    }

    /**
     * U6-1 (Srini, 18 Dec 2026): a programme with its own material gets simulators from what learners do in class: the
     * class tasks are read once from the practicals, each becomes a job with variants (class set-up first, toughest
     * last) naming its page; an outcome the material doesn't cover gets no job, with the reason.
     */
    public function test_u6_1_simulators_are_built_from_the_class_tasks_in_the_programmes_own_material(): void
    {
        $p = app(TenantContext::class)->runAs(null, fn () => Programme::query()->where('code', 'systems-support')->firstOrFail(), platform: true);
        $board = app(ProgrammeBuild::class)->board($p);
        $code = $board['outcomes'][0]['code'];
        $statement = (string) $board['outcomes'][0]['statement'];
        $practical = "Practical 4: {$statement}. In the server room, put on the antistatic strap, find the failed disk by its amber light, pull it and fit the new disk in the same bay, "
            .'then watch the RAID rebuild and write the asset number on the change form before you close the rack door.';
        app(TenantContext::class)->runAs(null, fn () => ProgrammeSource::query()->create(['programme_id' => $p->id, 'module' => null, 'kind' => 'practical',
            'filename' => 'SS Practical Workbook.docx', 'path' => null, 'sha256' => str_repeat('b', 64), 'words' => 60, 'text' => $practical]), platform: true);

        $task = ['title' => 'Replace a failed RAID disk', 'what' => 'Swap the failed disk and check the rebuild.', 'steps' => ['Put on the strap', 'Find the amber disk', 'Pull it and fit the new one', 'Check the rebuild'],
            'source' => ['file' => 'SS Practical Workbook.docx', 'where' => 'Practical 4'], 'kind' => 'bench', 'tough' => 'Two disks show amber and only one has failed.'];
        $invented = ['title' => 'Something not in the material', 'what' => 'x', 'steps' => ['a', 'b'], 'source' => ['file' => 'Made up.pdf', 'where' => 'p 1'], 'kind' => 'bench', 'tough' => ''];
        $sim = ['title' => 'Swap the failed disk', 'summary' => 'Replace the failed RAID disk.', 'scene' => 'server-room', 'family' => 'Servers', 'difficulty' => 'medium', 'outcomes' => [$code],
            'job' => ['minutes' => 8, 'customer' => 'The RAID shows degraded.'],
            'variants' => [['id' => 'class', 'label' => 'As in class', 'start' => []], ['id' => 'nostrap', 'label' => 'Strap on the floor', 'start' => ['strap' => 'off']], ['id' => 'tough', 'label' => 'Rack door locked, change pending', 'start' => ['rack-door' => 'closed', 'change' => 'pending']]],
            'steps' => [['id' => 'strap', 'type' => 'tap', 'target' => 'strap', 'prompt' => 'Strap on.', 'why' => 'Static.'], ['id' => 'pull', 'type' => 'tap', 'target' => 'disk-failed', 'prompt' => 'Pull the failed disk.', 'why' => 'It is the amber one.'],
                ['id' => 'fit', 'type' => 'place', 'target' => 'disk-new', 'slot' => 'bay-3', 'prompt' => 'Fit the new disk.', 'why' => 'Same bay.']]];
        $this->ai(['tasks' => [$task, $invented]], $sim, $sim + ['title' => 'Swap the failed disk again']);
        app(ProgrammeBuild::class)->make($p, $code, 'simulator', $this->adminUser);

        $kept = app(TenantContext::class)->runAs(null, fn () => ClassTask::query()->where('programme_id', $p->id)->where('outcome_code', $code)->firstOrFail(), platform: true);
        $this->assertSame(['Replace a failed RAID disk'], array_column($kept->tasks, 'title')); // the invented task named no real page
        $a = app(TenantContext::class)->runAs(null, fn () => Activity::query()->whereHas('version', fn ($q) => $q->where('programme_id', $p->id))->where('title', 'Swap the failed disk')->firstOrFail(), platform: true);
        $draft = ScenarioStudio::draftOf($a)['scenario'];
        $this->assertEquals(['file' => 'SS Practical Workbook.docx', 'where' => 'Practical 4', 'task' => 'Replace a failed RAID disk'], $draft['source']);
        $this->assertSame(['class', 'nostrap', 'tough'], array_column($draft['variants'], 'id'));
        Http::assertSent(fn (HttpRequest $r) => str_contains((string) json_encode($r->data()), 'WHAT THE LEARNERS DID IN CLASS') && str_contains((string) json_encode($r->data()), 'Two disks show amber'));
        $this->assertSame('SS Practical Workbook · Practical 4', ClassTasks::label($draft['source']));

        // The tasks are read once: the next simulator for this outcome needs no second reading.
        $sims = fn () => app(TenantContext::class)->runAs(null, fn () => Activity::query()->whereHas('version', fn ($q) => $q->where('programme_id', $p->id))->where('kind', Activity::SCENARIO)->count(), platform: true);
        $before = $sims();
        app(ProgrammeBuild::class)->make($p, $code, 'simulator', $this->adminUser);
        $this->assertSame($before + 1, $sims());
        $this->assertCount(1, array_filter(Http::recorded()->all(), fn ($pair) => str_contains((string) json_encode($pair[0]->data()), 'list what learners actually DO in class')));

        // An outcome the material doesn't cover: no job, and the build says why.
        $other = $board['outcomes'][count($board['outcomes']) - 1]['code'];
        app(TenantContext::class)->runAs(null, fn () => ProgrammeSource::query()->where('programme_id', $p->id)->update(['text' => 'Nothing about any outcome here at all, only a cover page and a long list of names.']), platform: true);
        Cache::put(ProgrammeBuild::key($p->id), ['status' => 'running', 'total' => 1, 'done' => 0, 'failed' => 0, 'items' => [['outcome' => $other, 'kind' => 'simulator', 'status' => 'working', 'code' => null, 'attempts' => 2, 'reason' => null]], 'actor' => $this->adminUser->id]);
        app(ProgrammeBuild::class)->make($p, $other, 'simulator', $this->adminUser);
        $this->assertStringContainsString('No practical, workbook or guide pages were found', Cache::get(ProgrammeBuild::key($p->id))['items'][0]['reason']);
    }
}
