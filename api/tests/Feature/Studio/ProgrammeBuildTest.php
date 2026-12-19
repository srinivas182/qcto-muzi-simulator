<?php

declare(strict_types=1);

namespace Tests\Feature\Studio;

use App\Ai\AiUsage;
use App\Assessment\AssessmentPlans;
use App\Jobs\LaunchProgramme;
use App\Jobs\RunProgrammeBuild;
use App\Learning\ActivityCatalogue;
use App\Learning\ScenarioContent;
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
use App\Programmes\ProgrammePlan;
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
        $this->assertSame(['lesson' => 3, 'simulator' => 3, 'assessment' => 3, 'repair' => 0, 'quiz' => 0, 'quiz_questions' => 0, 'quiz_calls' => 0, 'pool' => 0, 'pool_jobs' => 0], $board['missing']);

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
        $this->assertSame(['lesson' => 18, 'simulator' => 18, 'assessment' => 18, 'repair' => 0, 'quiz' => 0, 'quiz_questions' => 0, 'quiz_calls' => 0, 'pool' => 0, 'pool_jobs' => 0], app(ProgrammeBuild::class)->board($p)['missing']);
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
        $this->ai(['tasks' => [$task, $invented]], $sim, $sim + ['title' => 'Swap the failed disk again'], $sim + ['title' => 'A workplace job for the uncovered outcome']);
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

        // An outcome the material doesn't cover: a realistic workplace job for the outcome instead of a failure (19 Dec 2026).
        $other = $board['outcomes'][count($board['outcomes']) - 1]['code'];
        app(TenantContext::class)->runAs(null, fn () => ProgrammeSource::query()->where('programme_id', $p->id)->update(['text' => 'Nothing about any outcome here at all, only a cover page and a long list of names.']), platform: true);
        Cache::put(ProgrammeBuild::key($p->id), ['status' => 'running', 'total' => 1, 'done' => 0, 'failed' => 0, 'items' => [['outcome' => $other, 'kind' => 'simulator', 'status' => 'working', 'code' => null, 'attempts' => 2, 'reason' => null]], 'actor' => $this->adminUser->id]);
        app(ProgrammeBuild::class)->make($p, $other, 'simulator', $this->adminUser);
        $this->assertSame($before + 2, $sims());
    }

    /** 19 Dec 2026: an outcome whose material has no practical (communication, maths) still gets a workplace job. */
    public function test_an_outcome_without_a_practical_gets_a_workplace_job_instead_of_failing(): void
    {
        $p = app(TenantContext::class)->runAs(null, fn () => Programme::query()->where('code', 'systems-support')->firstOrFail(), platform: true);
        $board = app(ProgrammeBuild::class)->board($p);
        $code = $board['outcomes'][0]['code'];
        $statement = (string) $board['outcomes'][0]['statement'];
        app(TenantContext::class)->runAs(null, fn () => ProgrammeSource::query()->create(['programme_id' => $p->id, 'module' => null,
            'filename' => 'SS Learner Guide.docx', 'path' => null, 'sha256' => str_repeat('c', 64), 'words' => 40, 'kind' => 'practical',
            'text' => "Unit 1: {$statement}. Read the text about audiences and discuss why tone matters when you speak to a customer."]), platform: true);
        $sim = ['title' => 'Explain a fault to an upset customer', 'summary' => 'Adapt your words to the customer.', 'scene' => 'server-room', 'family' => 'Servers', 'difficulty' => 'medium', 'outcomes' => [$code],
            'job' => ['minutes' => 8, 'customer' => 'The customer does not understand the jargon.'],
            'variants' => [['id' => 'class', 'label' => 'As usual', 'start' => []], ['id' => 'tough', 'label' => 'Rack door locked', 'start' => ['rack-door' => 'closed']]],
            'steps' => [['id' => 'strap', 'type' => 'tap', 'target' => 'strap', 'prompt' => 'Strap on.', 'why' => 'Static.'], ['id' => 'pull', 'type' => 'tap', 'target' => 'disk-failed', 'prompt' => 'Pull the failed disk.', 'why' => 'It is the amber one.'],
                ['id' => 'fit', 'type' => 'place', 'target' => 'disk-new', 'slot' => 'bay-3', 'prompt' => 'Fit the new disk.', 'why' => 'Same bay.']]];
        $this->ai(['tasks' => []], $sim);

        app(ProgrammeBuild::class)->make($p, $code, 'simulator', $this->adminUser);

        $made = app(TenantContext::class)->runAs(null, fn () => Activity::query()->whereHas('version', fn ($q) => $q->where('programme_id', $p->id))
            ->where('kind', Activity::SCENARIO)->where('title', 'Explain a fault to an upset customer')->exists(), platform: true);
        $this->assertTrue($made);
    }

    /** U6-1b: a network practical becomes a command-prompt job with fresh random seeds and the engine's proven answers. */
    public function test_u6_1b_a_network_practical_becomes_an_engine_job_with_fresh_seeds(): void
    {
        $p = app(TenantContext::class)->runAs(null, fn () => Programme::query()->where('code', 'technical-support')->firstOrFail(), platform: true);
        $board = app(ProgrammeBuild::class)->board($p);
        $code = $board['outcomes'][0]['code'];
        $statement = (string) $board['outcomes'][0]['statement'];
        app(TenantContext::class)->runAs(null, fn () => ProgrammeSource::query()->create(['programme_id' => $p->id, 'module' => null, 'kind' => 'practical',
            'filename' => 'TS Networking Practicals.pdf', 'path' => null, 'sha256' => str_repeat('c', 64), 'words' => 60,
            'text' => "Practical 7: {$statement}. At the command prompt run ipconfig /all and ping the gateway, then the server by IP and by name, to find why a PC has no network, fix it with ipconfig /renew or netsh, and prove it works."]), platform: true);
        $task = ['title' => 'Find why a PC has no network', 'what' => 'Use ipconfig and ping to find and fix the fault.', 'steps' => ['ipconfig /all', 'Ping the gateway', 'Ping by name', 'Fix and prove it'],
            'source' => ['file' => 'TS Networking Practicals.pdf', 'where' => 'Practical 7'], 'kind' => 'network', 'tough' => 'The user is on Wi-Fi in a meeting room.'];
        $this->ai(['tasks' => [$task]], ['title' => 'No network in accounts', 'summary' => 'Find and fix why a PC cannot reach the network.', 'difficulty' => 'medium', 'minutes' => 12,
            'faults' => ['dns', 'apipa', 'made-up'], 'ticket' => 'My email stopped and the shared drive is gone.']);
        app(ProgrammeBuild::class)->make($p, $code, 'simulator', $this->adminUser);

        $a = app(TenantContext::class)->runAs(null, fn () => Activity::query()->whereHas('version', fn ($q) => $q->where('programme_id', $p->id))->where('title', 'No network in accounts')->firstOrFail(), platform: true);
        $job = ScenarioStudio::draftOf($a)['scenario'];
        $table = json_decode((string) file_get_contents(database_path('data/engine-answers.json')), true);
        $this->assertSame('net-cli', $job['scene']);
        $this->assertSame('My email stopped and the shared drive is gone.', $job['net']['ticket']['text']);
        $this->assertCount(ScenarioStudio::ENGINE_CASES, $job['net']['cases']);
        $this->assertSame(['dns', 'apipa'], array_values(array_unique(array_column($job['net']['cases'], 'fault')))); // the made-up fault is dropped
        $this->assertCount(ScenarioStudio::ENGINE_CASES, array_unique(array_column($job['net']['cases'], 'seed'))); // a different office every case
        foreach ($job['net']['cases'] as $c) {
            $this->assertEquals($table['net'][$c['fault']], $c['answers']);
        }
        $this->assertSame('TS Networking Practicals.pdf', $job['source']['file']);
        $this->assertSame('Network troubleshooting (command prompt)', $a->family);
        [, $problems] = ScenarioContent::clean($job);
        $this->assertSame([], $problems);
    }

    /** U6-1c: a coding practical becomes a workbench job in the programme's language, proven by the code runner. */
    public function test_u6_1c_a_coding_practical_becomes_a_proven_workbench_job(): void
    {
        config(['services.runner.url' => 'http://runner.test:8080', 'services.runner.token' => 'secret-token']);
        $p = app(TenantContext::class)->runAs(null, fn () => Programme::query()->where('code', 'technical-support')->firstOrFail(), platform: true);
        // The programme's published coding job, whose language the new one takes.
        app(TenantContext::class)->runAs(null, function () use ($p): void {
            $version = $p->published()->firstOrFail();
            [$content] = ScenarioContent::clean(['scene' => 'code-workbench', 'pass_mark' => 70, 'outcome' => 'TS-2.2', 'workbench' => ['language' => 'python', 'mode' => 'build',
                'task' => ['title' => 'Add them up.', 'detail' => '', 'lines' => ''], 'starter' => "def total(a, b):\n    return 0", 'solution' => "def total(a, b):\n    return a + b",
                'tests' => [['name' => 'A', 'call' => 'total(2, 3)', 'expect' => 5], ['name' => 'B', 'call' => 'total(1, 1)', 'expect' => 2], ['name' => 'C', 'call' => 'total(0, 4)', 'expect' => 4]],
                'hidden' => [['name' => 'Zero', 'call' => 'total(0, 0)', 'expect' => 0]], 'hints' => []]]);
            $a = app(ActivityCatalogue::class)->create($version, ['kind' => 'scenario', 'code' => 'TS-C01', 'title' => 'Totals in Python', 'summary' => null, 'minutes' => 10, 'weight' => 1,
                'content' => $content + ['i18n' => [], 'review' => []]], ['TS-2.2']);
            app(ActivityCatalogue::class)->publish($a);
        }, platform: true);
        $board = app(ProgrammeBuild::class)->board($p);
        $code = $board['outcomes'][1]['code'];
        $statement = (string) $board['outcomes'][1]['statement'];
        app(TenantContext::class)->runAs(null, fn () => ProgrammeSource::query()->create(['programme_id' => $p->id, 'module' => null, 'kind' => 'workbook',
            'filename' => 'PY Programming Workbook.docx', 'path' => null, 'sha256' => str_repeat('d', 64), 'words' => 60,
            'text' => "Activity 5.1: {$statement}. Write a function that adds up the VAT on a list of invoice amounts and returns the total, rounding to cents, and test it with an empty list."]), platform: true);
        $task = ['title' => 'Add up the VAT on invoices', 'what' => 'Write a function that totals VAT.', 'steps' => ['Loop over the amounts', 'Add 15%', 'Round to cents'],
            'source' => ['file' => 'PY Programming Workbook.docx', 'where' => 'Activity 5.1'], 'kind' => 'code', 'tough' => 'Some amounts are zero.'];
        $job = ['title' => 'VAT for the spaza shop', 'mode' => 'build', 'task' => ['title' => 'Total the VAT.', 'detail' => 'Return the VAT on all amounts.', 'lines' => '3-6'],
            'ticket' => ['from' => 'Thandi', 'role' => 'Owner, spaza shop, Soweto', 'text' => 'How much VAT did I charge?'], 'requirements' => ['Return a number'], 'example' => 'vat([100]) gives 15',
            'starter' => "def vat(a):\n    return 0", 'solution' => "def vat(a):\n    return sum(x * 0.15 for x in a)",
            'tests' => [['name' => 'One', 'call' => 'vat([100])'], ['name' => 'Two', 'call' => 'vat([100, 200])'], ['name' => 'Zero', 'call' => 'vat([0])']],
            'hidden' => [['name' => 'Empty', 'call' => 'vat([])'], ['name' => 'Three', 'call' => 'vat([10, 20, 30])']], 'hints' => ['Start at zero.', 'Add 15% of each.', 'Return the total.']];
        $ok = fn (bool $all) => ['results' => array_map(fn ($n) => ['name' => "c{$n}", 'ok' => $all || $n > 0, 'got' => (string) (15 * ($n + 1)), 'expected' => null], range(0, 4)), 'logs' => [], 'error' => null, 'timedOut' => false];
        Http::fake(['runner.test:8080/*' => Http::sequence()->push($ok(true))->push($ok(true))->push($ok(false))]);
        $this->ai(['tasks' => [$task]], $job);
        app(ProgrammeBuild::class)->make($p, $code, 'simulator', $this->adminUser);

        $a = app(TenantContext::class)->runAs(null, fn () => Activity::query()->whereHas('version', fn ($q) => $q->where('programme_id', $p->id))->where('title', 'VAT for the spaza shop')->firstOrFail(), platform: true);
        $content = ScenarioStudio::draftOf($a)['scenario'];
        $this->assertSame('python', $content['workbench']['language']);
        $this->assertSame(15, $content['workbench']['tests'][0]['expect']); // worked out by running the solution, never the AI's own
        $this->assertEquals(['file' => 'PY Programming Workbook.docx', 'where' => 'Activity 5.1', 'task' => 'Add up the VAT on invoices'], $content['source']);
        $this->assertSame($code, $content['outcome']);
    }

    /** U6-4: one plan: what the build makes, the AI cost against the budget, and the video minutes and cost separately. */
    public function test_u6_4_the_plan_shows_what_is_made_and_the_ai_and_video_costs_apart(): void
    {
        config(['services.heygen.usd_per_minute' => 2, 'services.anthropic.usd_zar' => 18]);
        Http::fake(['api.heygen.com/*' => Http::response(['data' => ['wallet' => ['remaining_balance' => 42.5, 'currency' => 'usd']]])]); // never the real service in tests
        $missing = app(ProgrammeBuild::class)->board(app(TenantContext::class)->runAs(null, fn () => Programme::query()->where('code', 'systems-support')->firstOrFail(), platform: true))['missing'];
        $plan = $this->hq('GET', '/programmes/systems-support/plan')->assertOk()->json('data');
        $this->assertSame($missing['lesson'], $plan['make']['lessons']);
        $this->assertSame($missing['assessment'] * ProgrammeBuild::QUESTIONS + $missing['lesson'] * ProgrammePlan::BANK_PER_LESSON, $plan['make']['questions']);
        $this->assertFalse($plan['material']); // no module pack: made from the QCTO outcomes
        $this->assertEquals(AiUsage::estimate($missing)['zar'], $plan['ai']['zar']);
        $minutes = (int) ceil($missing['lesson'] * ProgrammePlan::VIDEO_MINUTES_PER_LESSON);
        $this->assertSame($minutes, $plan['videos']['minutes']);
        $this->assertEquals(round($minutes * 2 * 18, 2), $plan['videos']['zar']);
        $this->assertTrue($plan['fits']);

        config(['services.heygen.usd_per_minute' => null]);
        $this->assertNull($this->hq('GET', '/programmes/systems-support/plan')->json('data.videos.zar')); // no price set: minutes only
    }

    public function test_held_tests_show_why_and_the_build_tops_them_up_and_puts_them_live(): void
    {
        $p = Programme::query()->where('code', 'systems-support')->firstOrFail();
        DB::table('programmes')->where('id', $p->id)->update(['pilot_live' => true]); // live as each item is made
        $version = $p->published()->firstOrFail();
        $code = (string) DB::table('outcomes')->where('programme_version_id', $version->id)->orderBy('position')->value('code');
        $q = fn (string $prompt) => ['type' => 'single', 'prompt' => $prompt, 'options' => ['Yes', 'No'], 'answer' => 0, 'explain' => 'Because.', 'outcome' => $code, 'marks' => 1];
        // An old draft: 2 good questions, 1 broken one, and the default draw of 10, so it is held.
        $test = app(TenantContext::class)->runAs(null, function () use ($version, $code, $q): AssessmentTask {
            $plans = app(AssessmentPlans::class);
            $t = $plans->create($version, ['title' => 'Check disks', 'component' => 'knowledge', 'kind' => 'test'], [$code], $this->adminUser);

            return $plans->save($t, ['questions' => [$q('Is the amber disk the failed one?'), $q('Do you log the change?'), ['type' => 'single', 'prompt' => '', 'options' => [], 'outcome' => $code]]], $this->adminUser);
        }, platform: true);
        // 19 Dec 2026: a second held test on the same outcome is counted and repaired too (the plan and the build agree).
        $second = app(TenantContext::class)->runAs(null, function () use ($version, $code, $q): AssessmentTask {
            $plans = app(AssessmentPlans::class);
            $t = $plans->create($version, ['title' => 'Check disks again', 'component' => 'knowledge', 'kind' => 'test'], [$code], $this->adminUser);

            return $plans->save($t, ['questions' => [$q('Is a hot spare a disk?')]], $this->adminUser);
        }, platform: true);

        $row = collect($this->hq('GET', '/programmes/systems-support/build')->json('data.outcomes'))->firstWhere('code', $code);
        $this->assertSame($test->code, $row['assessment']['code']);
        $this->assertNotEmpty($row['assessment']['problems']); // the card says why it is held
        $plan = app(ProgrammePlan::class)->for($p);
        $this->assertSame(2, $plan['make']['repairs']);
        $this->assertSame(2, app(ProgrammeBuild::class)->estimate($p, ['assessment'])['make']['repairs']);

        Bus::fake();
        $state = $this->hq('POST', '/programmes/systems-support/build', ['kinds' => ['assessment']])->assertAccepted()->json('data');
        $repairs = array_values(array_filter($state['items'], fn ($i) => $i['kind'] === 'repair'));
        $this->assertSame([[$test->code, $test->code], [$second->code, $second->code]], array_map(fn ($i) => [$i['outcome'], $i['code']], $repairs));

        // The repair: the broken question goes, the AI tops the bank up, and the test goes live.
        $this->ai(['questions' => array_map(fn ($n) => $q("Extra question {$n}?"), range(1, 12))], ['questions' => array_map(fn ($n) => $q("More question {$n}?"), range(1, 14))]);
        Cache::put(ProgrammeBuild::key($p->id), $state);
        app(ProgrammeBuild::class)->make($p, $test->code, 'repair', $this->adminUser);
        app(ProgrammeBuild::class)->make($p, $second->code, 'repair', $this->adminUser);
        $this->assertSame('published', AssessmentTask::query()->withoutGlobalScopes()->findOrFail($second->id)->status);
        $fresh = AssessmentTask::query()->withoutGlobalScopes()->findOrFail($test->id);
        $this->assertSame('published', $fresh->status);
        $this->assertSame(14, count($fresh->content['questions']));
        $this->assertSame(0, app(ProgrammeBuild::class)->board($p)['missing']['repair']);
    }

    public function test_new_tests_draw_no_more_questions_than_their_bank_holds(): void
    {
        $p = Programme::query()->where('code', 'systems-support')->firstOrFail();
        $code = (string) DB::table('outcomes')->where('programme_version_id', $p->published()->firstOrFail()->id)->orderBy('position')->value('code');
        $this->ai(['questions' => array_map(fn ($n) => ['type' => 'single', 'prompt' => "Q{$n}?", 'options' => ['A', 'B'], 'answer' => 0, 'explain' => 'x', 'outcome' => $code, 'marks' => 1], range(1, 7))]);
        app(ProgrammeBuild::class)->make($p, $code, 'assessment', $this->adminUser);
        $row = collect(app(ProgrammeBuild::class)->board($p)['outcomes'])->firstWhere('code', $code);
        $t = AssessmentTask::query()->withoutGlobalScopes()->where('code', $row['assessment']['code'])->firstOrFail();
        $this->assertSame(7, AssessmentPlans::draftOf($t)['settings']['pick']); // 7 made, so it draws 7 (not 10)
        $this->assertSame([], $row['assessment']['problems']);
    }

    /** 19 Dec 2026: a topic whose live lessons hold fewer than 5 questions gets 8 more in one build item. */
    public function test_a_topic_bank_is_topped_up_to_30_and_written_questions_go_live_without_a_second_ai_cost(): void
    {
        $p = app(TenantContext::class)->runAs(null, fn () => Programme::query()->where('code', 'systems-support')->firstOrFail(), platform: true);
        $code = app(ProgrammeBuild::class)->board($p)['outcomes'][0]['code'];
        $lesson = app(TenantContext::class)->runAs(null, function () use ($p, $code): Activity {
            $version = $p->published()->firstOrFail();
            $a = app(ActivityCatalogue::class)->create($version, ['kind' => Activity::LESSON, 'code' => 'SS-L01', 'title' => 'Disks', 'summary' => 'Disks', 'weight' => 1], [$code], $this->adminUser);
            $check = fn (string $id) => ['id' => $id, 'type' => 'check', 'prompt' => "Question {$id}?", 'options' => ['Yes', 'No'], 'answer' => 0, 'explain' => 'Because.'];
            $a->forceFill(['status' => Activity::PUBLISHED, 'content' => ['blocks' => [['id' => 't1', 'type' => 'text', 'body' => 'Disks fail.'], $check('c1'), $check('c2')]], 'draft' => null])->save();

            return $a;
        }, platform: true);

        $board = app(ProgrammeBuild::class)->board($p);
        $this->assertSame(1, $board['missing']['quiz']);
        $this->assertSame(['checks' => 2, 'waiting' => 0, 'need' => 28], collect($board['outcomes'])->firstWhere('code', $code)['quiz']);
        $estimate = app(ProgrammeBuild::class)->estimate($p, ['assessment']);
        $this->assertSame([1, 28], [$estimate['make']['quizzes'], $estimate['make']['quiz_questions']]);
        $this->assertSame(AiUsage::estimate(['assessment' => $estimate['counts']['assessment'], 'repair' => $estimate['counts']['repair'], 'quiz' => 3])['zar'], $estimate['estimate']['zar']); // 3 calls of 12

        $q = fn (int $n) => ['prompt' => "Why do disks fail {$n}?", 'options' => ['Heat', 'Paint', 'Light', 'Noise'], 'answer' => 0, 'explain' => 'Heat wears them.', 'outcome' => $code];
        $this->ai(['questions' => array_map($q, range(1, 12))], ['questions' => array_map($q, range(13, 24))], ['questions' => array_map($q, range(25, 28))]);
        app(ProgrammeBuild::class)->make($p, $code, 'quiz', $this->adminUser);
        Http::assertSentCount(3);

        $draft = app(TenantContext::class)->runAs(null, fn () => Activity::query()->findOrFail($lesson->id)->draft, platform: true);
        $checks = array_values(array_filter($draft['blocks'], fn ($b) => $b['type'] === 'check'));
        $this->assertCount(30, $checks);
        $this->assertTrue($checks[29]['bank']);
        $this->assertSame($code, $checks[29]['outcome']);
        $this->assertTrue($draft['review']['en']['ai']);
        $this->assertAudited('activities.quiz_topped_up');

        // Not live for testing: the questions wait in the lesson's draft; the plan shows them at no AI cost.
        $this->assertSame(['checks' => 2, 'waiting' => 28, 'need' => 0], collect(app(ProgrammeBuild::class)->board($p)['outcomes'])->firstWhere('code', $code)['quiz']);
        $e = app(ProgrammeBuild::class)->estimate($p, ['assessment']);
        $this->assertSame(AiUsage::estimate(['assessment' => $e['counts']['assessment'], 'repair' => $e['counts']['repair']])['zar'], $e['estimate']['zar']);

        // Live for testing: the next build puts the written questions live, with no new AI call.
        app(TenantContext::class)->runAs(null, fn () => $p->forceFill(['pilot_live' => true])->save(), platform: true);
        Http::fake(fn () => throw new \RuntimeException('no AI call expected'));
        app(ProgrammeBuild::class)->make($p, $code, 'quiz', $this->adminUser);
        $live = app(TenantContext::class)->runAs(null, fn () => Activity::query()->findOrFail($lesson->id), platform: true);
        $this->assertCount(30, array_filter($live->content['blocks'], fn ($b) => $b['type'] === 'check'));
        $this->assertSame(0, app(ProgrammeBuild::class)->board($p)['missing']['quiz']);
    }

    public function test_a_topic_with_fewer_than_six_scenarios_gets_different_practice_and_real_jobs(): void
    {
        $p = app(TenantContext::class)->runAs(null, fn () => Programme::query()->where('code', 'systems-support')->firstOrFail(), platform: true);
        $code = app(ProgrammeBuild::class)->board($p)['outcomes'][0]['code'];
        app(TenantContext::class)->runAs(null, function () use ($p, $code): void {
            $version = $p->published()->firstOrFail();
            foreach (range(1, 4) as $n) {
                $a = app(ActivityCatalogue::class)->create($version, ['kind' => Activity::SCENARIO, 'code' => "SS-S0{$n}", 'title' => "Existing job {$n}", 'summary' => 'x', 'weight' => 1], [$code], $this->adminUser);
                $a->forceFill(['status' => Activity::PUBLISHED, 'difficulty' => 'medium'])->save();
            }
        }, platform: true);
        $board = app(ProgrammeBuild::class)->board($p);
        $this->assertSame(['have' => 4, 'need' => 2], collect($board['outcomes'])->firstWhere('code', $code)['pool']);
        $this->assertSame([1, 2], [$board['missing']['pool'], $board['missing']['pool_jobs']]);
        $plan = app(ProgrammeBuild::class)->estimate($p, ['simulator']);
        $this->assertSame([1, 2], [$plan['make']['pools'], $plan['make']['pool_jobs']]);

        $sim = fn (string $title) => ['title' => $title, 'summary' => 'Fix it.', 'scene' => 'server-room', 'family' => 'Servers', 'difficulty' => 'medium', 'outcomes' => [$code],
            'job' => ['minutes' => 8, 'customer' => 'Hurry.'], 'variants' => [['id' => 'class', 'label' => 'As usual', 'start' => []]],
            'steps' => [['id' => 'strap', 'type' => 'tap', 'target' => 'strap', 'prompt' => 'Strap on.', 'why' => 'Static.'], ['id' => 'pull', 'type' => 'tap', 'target' => 'disk-failed', 'prompt' => 'Pull the failed disk.', 'why' => 'It is the amber one.']]];
        $this->ai($sim('Swap a disk at a clinic'), $sim('Rebuild a RAID at a law firm under pressure'));
        app(ProgrammeBuild::class)->make($p, $code, 'pool', $this->adminUser);

        $made = app(TenantContext::class)->runAs(null, fn () => Activity::query()->whereIn('title', ['Swap a disk at a clinic', 'Rebuild a RAID at a law firm under pressure'])->orderBy('title')->get(), platform: true);
        $this->assertCount(2, $made);
        $this->assertEqualsCanonicalizing(['easy', 'tough'], $made->pluck('difficulty')->all()); // one practice, one real job
        Http::assertSent(fn ($r) => str_contains((string) $r->body(), 'Existing job 1')); // asked for a different job
        $this->assertArrayNotHasKey('pool', collect(app(ProgrammeBuild::class)->board($p)['outcomes'])->firstWhere('code', $code));
    }
}
