<?php

declare(strict_types=1);

namespace Tests\Feature\CodeRun;

use App\CodeRun\CodeRunner;
use App\Learning\ActivityCatalogue;
use App\Learning\ScenarioContent;
use App\Models\Activity;
use App\Models\PracticeJob;
use App\Models\ProgrammeVersion;
use App\Programmes\GuideImporter;
use App\Tenancy\TenantContext;
use Database\Seeders\Content\CppWorkbench;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Access\AccessTestCase;

/**
 * P2c: code that runs on the server (C++). The runner gets only the code and the job's own checks (never ones a
 * client chose, never learner data), with its token; without a runner the app says so instead of failing.
 */
final class CodeRunTest extends AccessTestCase
{
    private const CPP = ['scene' => 'code-workbench', 'pass_mark' => 70, 'outcome' => 'TS-2.2', 'workbench' => [
        'language' => 'cpp', 'mode' => 'build', 'task' => ['title' => 'Add them up.', 'detail' => '', 'lines' => ''],
        'starter' => 'int total(int a, int b) { return 0; }', 'solution' => 'int total(int a, int b) { return a + b; }',
        'tests' => [['name' => 'Two and three', 'call' => 'total(2, 3)', 'expect' => 5]], 'hidden' => [['name' => 'Zero', 'call' => 'total(0, 0)', 'expect' => 0]],
        'fresh' => [[['name' => 'A', 'call' => 'total(1, 1)', 'expect' => 2], ['name' => 'B', 'call' => 'total(2, 2)', 'expect' => 4], ['name' => 'C', 'call' => 'total(3, 3)', 'expect' => 6], ['name' => 'D', 'call' => 'total(4, 4)', 'expect' => 8]]],
        'hints' => [], 'preview' => ['kind' => 'board', 'title' => 'Total', 'call' => 'total(20, 22)', 'lines' => []],
    ]];

    private string $id;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.runner.url' => 'http://runner.test:8080', 'services.runner.token' => 'secret-token']);
        app(GuideImporter::class)->import(publish: true);
        $this->id = app(TenantContext::class)->runAs(null, function (): string {
            $version = ProgrammeVersion::query()->whereHas('programme', fn ($q) => $q->where('code', 'technical-support'))->where('status', 'published')->firstOrFail();
            [$content] = ScenarioContent::clean(self::CPP);
            $this->assertSame('main.cpp', $content['workbench']['file']);
            $a = app(ActivityCatalogue::class)->create($version, ['kind' => 'scenario', 'code' => 'TS-C01', 'title' => 'Totals in C++', 'summary' => null, 'minutes' => 10, 'weight' => 1,
                'content' => $content + ['i18n' => [], 'review' => []]], ['TS-2.2']);
            app(ActivityCatalogue::class)->publish($a);

            return $a->id;
        }, platform: true);
        app(TenantContext::class)->clear();
    }

    public function test_the_server_runs_the_jobs_own_checks_never_ones_the_client_sends(): void
    {
        Http::fake(['runner.test:8080/run' => Http::response(['results' => [['name' => 'Two and three', 'ok' => true, 'got' => '5', 'expected' => '5']], 'logs' => [], 'error' => null, 'timedOut' => false])]);
        [, $hq] = $this->person(null, 'scenario_designer');
        $this->postJson($this->url("/platform/simulators/{$this->id}/run", self::HQ), ['code' => 'int total(int a, int b) { return a + b; }', 'which' => 'all', 'tests' => [['call' => 'system("ls")']]], $this->bearer($hq))
            ->assertOk()->assertJsonPath('data.results.0.ok', true);
        Http::assertSent(function (HttpRequest $r) {
            return $r->url() === 'http://runner.test:8080/run' && $r->header('X-Runner-Token') === ['secret-token']
                && $r['language'] === 'cpp' && array_column($r['tests'], 'call') === ['total(2, 3)', 'total(0, 0)'] && ! str_contains($r->body(), 'system');
        });
        // A new-data set: its first three are visible; the preview runs its own call.
        $this->assertSame(['total(1, 1)', 'total(2, 2)', 'total(3, 3)'], array_column(CodeRunner::checks(Activity::query()->withoutGlobalScopes()->findOrFail($this->id)->content, 'visible', 0), 'call'));
        $this->assertSame(['total(20, 22)'], array_column(CodeRunner::checks(Activity::query()->withoutGlobalScopes()->findOrFail($this->id)->content, 'preview', -1), 'call'));
    }

    public function test_without_a_runner_the_app_says_so_and_only_authors_run_draft_checks(): void
    {
        config(['services.runner.token' => '']);
        [, $hq] = $this->person(null, 'scenario_designer');
        $this->postJson($this->url("/platform/simulators/{$this->id}/run", self::HQ), ['code' => 'x', 'which' => 'visible'], $this->bearer($hq))
            ->assertStatus(503)->assertJsonPath('message', 'The code runner is not set up on this server.');

        config(['services.runner.token' => 'secret-token']);
        Http::fake(['runner.test:8080/run' => Http::response(['results' => [], 'logs' => [], 'error' => 'CompileError: expected ; (line 1)', 'timedOut' => false])]);
        $this->fresh()->postJson($this->url('/platform/code/run', self::HQ), ['language' => 'cpp', 'code' => 'int x', 'tests' => [['name' => 'a', 'call' => 'x', 'expect' => 1]]], $this->bearer($hq))
            ->assertOk()->assertJsonPath('data.error', 'CompileError: expected ; (line 1)');
        [, $admin] = $this->fresh()->person($this->ubuntu, 'tp_admin');
        $this->assertContains($this->fresh()->postJson($this->url('/platform/code/run', self::HQ), ['language' => 'cpp', 'code' => 'int x', 'tests' => []], $this->bearer($admin))->status(), [401, 403]);
        // A provider admin plays published jobs through the gallery, with the job's checks.
        $this->fresh()->postJson($this->url("/simulators/{$this->id}/run"), ['code' => 'int x', 'which' => 'preview'], $this->bearer($admin))->assertOk();
        $this->fresh()->postJson($this->url("/simulators/{$this->id}/run"), ['code' => 'int x', 'which' => 'everything'], $this->bearer($admin))->assertUnprocessable();
    }

    public function test_the_cpp_jobs_are_complete_and_keep_their_language(): void
    {
        $jobs = CppWorkbench::scenarios();
        $this->assertCount(10, $jobs);
        foreach ($jobs as $j) {
            [$content, $problems] = ScenarioContent::clean($j['content']);
            $this->assertSame([], $problems, $j['code']);
            $this->assertSame('cpp', $content['workbench']['language']);
            $this->assertMatchesRegularExpression('/^CPP-PM0[2-4]-PA\d{4}$/', $content['outcome']);
        }
    }

    public function test_ai_suggests_new_data_and_the_runner_sets_the_values(): void
    {
        config(['services.anthropic.key' => 'k']);
        $sets = ['sets' => [[['name' => 'A', 'call' => 'total(10, 5)'], ['name' => 'B', 'call' => 'total(0, 0)'], ['name' => 'C', 'call' => 'total(-1, 1)'], ['name' => 'D', 'call' => 'total(99, 1)'], ['name' => 'Bad', 'call' => 'nope(1)']], [['call' => 'total(1, 1)']]]];
        $got = fn (array $g) => ['results' => array_map(fn ($x) => ['name' => 'x', 'ok' => false, 'got' => $x, 'expected' => 'null'], $g), 'logs' => [], 'error' => null, 'timedOut' => false];
        Http::fake(['api.anthropic.com/*' => Http::response(['content' => [['type' => 'text', 'text' => json_encode($sets)]]]),
            'runner.test:8080/run' => Http::sequence()->push($got(['15', '0', '0', '100', "CompileError: 'nope' was not declared"]))->push($got(['2']))]);
        [, $hq] = $this->person(null, 'scenario_designer');
        $out = $this->postJson($this->url('/platform/code/suggest-data', self::HQ), ['language' => 'cpp', 'task' => 'Add them up.', 'solution' => 'int total(int a, int b) { return a + b; }', 'calls' => ['total(2, 3)'], 'sets' => 2], $this->bearer($hq))
            ->assertOk()->json('data.sets');
        // The bad call is dropped; a set with fewer than four good calls is dropped.
        $this->assertSame([[['name' => 'A', 'call' => 'total(10, 5)', 'expect' => 15], ['name' => 'B', 'call' => 'total(0, 0)', 'expect' => 0], ['name' => 'C', 'call' => 'total(-1, 1)', 'expect' => 0], ['name' => 'D', 'call' => 'total(99, 1)', 'expect' => 100]]], $out);
        [, $admin] = $this->fresh()->person($this->ubuntu, 'tp_admin');
        $this->assertContains($this->fresh()->postJson($this->url('/platform/code/suggest-data', self::HQ), ['language' => 'cpp', 'task' => 'x', 'solution' => 'x', 'calls' => ['x']], $this->bearer($admin))->status(), [401, 403]);
    }

    public function test_hq_sees_the_ai_practice_jobs_of_a_coding_job_and_retires_one(): void
    {
        $job = PracticeJob::query()->create(['activity_id' => $this->id, 'language' => 'cpp', 'targets' => ['cpp-int-div'], 'content' => ['workbench' => ['task' => ['title' => 'Share the fuel cost.'], 'mode' => 'build']], 'content_version' => 1, 'served' => 7]);
        [, $hq] = $this->person(null, 'scenario_designer');
        $this->getJson($this->url("/platform/simulators/{$this->id}/practice-jobs", self::HQ), $this->bearer($hq))->assertOk()
            ->assertJsonPath('data.0.title', 'Share the fuel cost.')->assertJsonPath('data.0.served', 7)->assertJsonPath('data.0.targets', ['cpp-int-div'])->assertJsonPath('data.0.retired_at', null);
        $this->fresh()->postJson($this->url("/platform/practice-jobs/{$job->id}/retire", self::HQ), [], $this->bearer($hq))->assertOk();
        $this->assertNotNull($job->refresh()->retired_at);
    }
}
