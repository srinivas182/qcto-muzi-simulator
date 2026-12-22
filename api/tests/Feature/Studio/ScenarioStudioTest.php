<?php

declare(strict_types=1);

namespace Tests\Feature\Studio;

use App\Learning\ScenarioContent;
use App\Programmes\GuideImporter;
use App\Tenancy\TenantContext;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Access\AccessTestCase;

/** Sprint 4.5: Scenario Studio — build, branch, translate, review and publish simulator scenarios. */
final class ScenarioStudioTest extends AccessTestCase
{
    private string $author;

    private string $reviewer;

    private string $publisher;

    private const SCENARIO = [
        'scene' => 'pc-bench', 'pass_mark' => 70, 'job' => ['minutes' => 10, 'customer' => 'Thandi needs her PC.'],
        'variants' => [['id' => 'ram', 'label' => 'Faulty RAM', 'start' => []], ['id' => 'cable', 'label' => 'Loose cable', 'start' => ['psu-cable' => 'loose', 'nope' => 'x']]],
        'steps' => [
            ['id' => 'unplug', 'type' => 'tap', 'target' => 'wall-switch', 'prompt' => 'Make it safe.', 'critical' => true, 'hints' => ['At the wall.'], 'why' => 'Shocks.',
                'wrong' => [['on' => 'case-panel', 'effect' => 'spark', 'message' => 'Live PC!']], 'lesson' => ['code' => 'TS-L01']],
            ['id' => 'fitram', 'type' => 'place', 'target' => 'ram-new', 'slot' => 'slot-a1', 'prompt' => 'Fit the RAM.', 'only' => ['ram', 'ghost']],
            ['id' => 'reseat', 'type' => 'tap', 'target' => 'psu-cable', 'prompt' => 'Reseat the cable.', 'only' => ['cable']],
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.anthropic.key' => 'test-key', 'services.anthropic.model' => 'claude-test']);
        app(GuideImporter::class)->import(publish: true);
        app(TenantContext::class)->clear();
        [, $this->author] = $this->person(null, 'scenario_designer');
        [, $this->reviewer] = $this->person(null, 'sme_reviewer');
        [, $this->publisher] = $this->person(null, 'content_manager');
    }

    /** @param array<string, mixed> $body */
    private function hq(string $method, string $path, array $body = [], ?string $token = null): TestResponse
    {
        return $this->fresh()->json($method, $this->url('/platform'.$path, self::HQ), $body, $this->bearer($token ?? $this->author));
    }

    private function scenario(): string
    {
        return (string) $this->hq('POST', '/programmes/technical-support/activities', ['kind' => 'scenario', 'title' => 'A PC won’t boot', 'outcomes' => ['TS-2.2']])
            ->assertCreated()->assertJsonPath('data.code', 'TS-S01')->assertJsonPath('data.draft.scenario.scene', 'pc-bench')
            ->assertJsonPath('data.scenes.pc-bench.9', 'psu-cable')->json('data.id');
    }

    public function test_sc3_a_simulator_publishes_only_when_every_step_of_this_draft_was_played_through(): void
    {
        $id = $this->hq('POST', '/programmes/technical-support/activities', ['kind' => 'scenario', 'title' => 'Dead PC', 'outcomes' => ['TS-2.1']])->assertCreated()->json('data.id');
        // Saved without the Studio's play-through (an old draft, or a step a learner could not do): not publishable.
        $this->hq('PATCH', "/activities/{$id}", ['scenario' => self::SCENARIO])->assertOk()
            ->assertJsonPath('data.problems.0', 'Every step must be playable: save again, and fix any step the check says a learner can\'t do.');
        // Played through: stamped for exactly this draft.
        $this->hq('PATCH', "/activities/{$id}", ['scenario' => self::SCENARIO, 'played' => true])->assertOk()->assertJsonPath('data.problems', [])
            ->assertJsonPath('data.draft.played', fn ($v) => is_string($v) && strlen($v) === 64);
        // Any change to the steps afterwards needs playing again.
        $moved = self::SCENARIO;
        $moved['pass_mark'] = 80;
        $this->hq('PATCH', "/activities/{$id}", ['scenario' => $moved])->assertOk()->assertJsonPath('data.problems.0', fn ($v) => str_starts_with((string) $v, 'Every step must be playable'));
    }

    public function test_a_branching_scenario_is_cleaned_and_its_problems_listed(): void
    {
        $id = $this->scenario();
        $this->hq('PATCH', "/activities/{$id}", ['played' => true, 'scenario' => self::SCENARIO])->assertOk()
            ->assertJsonPath('data.steps', 3)
            ->assertJsonPath('data.draft.scenario.variants.1.start', ['psu-cable' => 'loose']) // unknown objects dropped
            ->assertJsonPath('data.draft.scenario.steps.1.only', ['ram'])                       // unknown causes dropped
            ->assertJsonPath('data.problems', []);

        $broken = self::SCENARIO;
        $broken['steps'][2]['only'] = ['ram'];               // the cable cause now has only the shared step… fine
        $broken['variants'] = [self::SCENARIO['variants'][0]]; // one cause is not branching
        $broken['steps'][0]['target'] = 'teapot';
        $this->hq('PATCH', "/activities/{$id}", ['scenario' => $broken])->assertOk()
            ->assertJsonPath('data.problems', ['Add a second cause, or remove the only one: one cause is the same as none.', 'Step 1: choose the object to touch.']);
    }

    public function test_reviews_reset_when_the_scenario_changes_and_publishing_needs_an_expert_and_real_lessons(): void
    {
        $id = $this->scenario();
        $this->hq('PATCH', "/activities/{$id}", ['played' => true, 'scenario' => self::SCENARIO, 'i18n' => ['zu' => ['steps' => ['unplug' => ['prompt' => 'Yenza kuphephe.', 'hints' => ['Odongeni.', 'extra dropped']]], 'job' => ['customer' => 'UThandi udinga i-PC yakhe.']]]])->assertOk()
            ->assertJsonPath('data.draft.i18n.zu.steps.unplug.hints', ['Odongeni.']);
        $this->hq('POST', "/activities/{$id}/review", ['locale' => 'en', 'reviewed' => true], $this->reviewer)->assertOk();
        $this->hq('POST', "/activities/{$id}/review", ['locale' => 'zu', 'reviewed' => true], $this->reviewer)->assertOk()->assertJsonPath('data.review', ['en' => 'reviewed', 'zu' => 'reviewed']);

        // The lesson TS-L01 does not exist yet.
        $this->hq('POST', "/activities/{$id}/publish", [], $this->publisher)->assertUnprocessable()
            ->assertJsonPath('errors.publish.0', 'Step 1: the lesson TS-L01 does not exist in this programme.');
        $this->hq('POST', '/programmes/technical-support/activities', ['kind' => 'lesson', 'title' => 'Safety', 'outcomes' => ['TS-2.2']])->assertCreated();

        // Changing an answer (not the words) needs the English checked again; translations stay reviewed.
        $moved = self::SCENARIO;
        $moved['steps'][0]['target'] = 'pc-power';
        $this->hq('PATCH', "/activities/{$id}", ['played' => true, 'scenario' => $moved])->assertJsonPath('data.review', ['zu' => 'reviewed']);
        $this->hq('POST', "/activities/{$id}/publish", [], $this->publisher)->assertUnprocessable();
        $this->hq('PATCH', "/activities/{$id}", ['played' => true, 'scenario' => self::SCENARIO])->assertOk();
        $this->hq('POST', "/activities/{$id}/review", ['locale' => 'en', 'reviewed' => true], $this->reviewer)->assertOk();
        $this->hq('POST', "/activities/{$id}/publish", [], $this->publisher)->assertOk()->assertJsonPath('data.status', 'published')->assertJsonPath('data.has_draft', false);

        // Changing the English words clears every review.
        $reworded = self::SCENARIO;
        $reworded['steps'][0]['prompt'] = 'Switch it off safely.';
        $this->hq('PATCH', "/activities/{$id}", ['played' => true, 'scenario' => $reworded])->assertJsonPath('data.review', [])->assertJsonPath('data.has_draft', true);
    }

    public function test_simulators_are_locked_on_a_live_site_until_hq_unlocks_editing_and_hq_sees_every_simulator_with_its_reports(): void
    {
        $id = $this->scenario();
        $this->hq('PATCH', "/activities/{$id}", ['played' => true, 'scenario' => self::SCENARIO])->assertOk()->assertJsonPath('data.locked', false);

        // A live site: editing is off until HQ turns it on (SC-1).
        config(['content.simulator_editing' => false]);
        $this->hq('GET', "/activities/{$id}")->assertOk()->assertJsonPath('data.locked', true);
        $this->hq('PATCH', "/activities/{$id}", ['title' => 'Renamed'])->assertUnprocessable()->assertJsonValidationErrors('locked');
        $this->hq('POST', "/activities/{$id}/publish", [], $this->publisher)->assertUnprocessable()->assertJsonValidationErrors('locked');
        $this->hq('POST', '/programmes/technical-support/activities', ['kind' => 'scenario', 'title' => 'New', 'outcomes' => ['TS-2.2']])->assertUnprocessable();
        // Lessons are not simulators: still editable.
        $this->hq('POST', '/programmes/technical-support/activities', ['kind' => 'lesson', 'title' => 'Safety', 'outcomes' => ['TS-2.2']])->assertCreated();

        // Only someone who manages settings can unlock it; it is audited.
        $this->hq('PUT', '/simulator-health/editing', ['editing' => true])->assertForbidden();
        [, $admin] = $this->person(null, 'super_admin');
        $this->hq('PUT', '/simulator-health/editing', ['editing' => true], $admin)->assertOk()->assertJsonPath('data.locked', false);
        $this->hq('PATCH', "/activities/{$id}", ['title' => 'Renamed'])->assertOk();
        $this->assertTrue(app(TenantContext::class)->runAs(null, fn () => DB::table('audit_logs')->where('action', 'platform.setting_saved')->exists(), platform: true));

        // Simulator health lists every simulator of every live programme, with open reports and whether HQ changed it.
        $health = $this->hq('GET', '/simulator-health')->assertOk()->assertJsonPath('data.locked', false);
        $ts = collect($health->json('data.programmes'))->firstWhere('code', 'technical-support');
        $this->assertNotNull($ts);
        $sim = collect($ts['simulators'])->firstWhere('id', $id);
        $this->assertSame([true, 0], [$sim['edited'], $sim['reports']]);
        $this->assertIsArray($sim['reading']); // SL-4: lines a person would find hard to read or do
        $this->hq('PUT', '/simulator-health/editing', ['editing' => false], $admin)->assertOk()->assertJsonPath('data.locked', true);
    }

    public function test_ai_translates_only_the_scenario_text(): void
    {
        $id = $this->scenario();
        $this->hq('PATCH', "/activities/{$id}", ['played' => true, 'scenario' => self::SCENARIO])->assertOk();
        Http::fake(['api.anthropic.com/*' => Http::response(['content' => [['type' => 'text', 'text' => json_encode(['steps' => ['unplug' => ['prompt' => 'Maak dit veilig.', 'wrong' => ['Lewendige rekenaar!']]], 'job' => ['customer' => 'Thandi het haar rekenaar nodig.']])]]])]);
        $this->hq('POST', "/activities/{$id}/translate", ['locales' => ['af']])->assertOk()
            ->assertJsonPath('data.draft.i18n.af.steps.unplug.prompt', 'Maak dit veilig.')->assertJsonPath('data.review.af', 'ai');
        Http::assertSent(fn (HttpRequest $r) => str_contains((string) json_encode($r->data()), 'Live PC!') && ! str_contains((string) json_encode($r->data()), 'Faulty RAM'));
    }

    public function test_a_mistake_can_leave_a_mark_and_smoke_is_an_effect(): void
    {
        [$clean, $problems] = ScenarioContent::clean(['scene' => 'phone-bench', 'pass_mark' => 70, 'steps' => [[
            'id' => 'screw', 'type' => 'place', 'target' => 'screw-short', 'slot' => 'hole-board', 'prompt' => 'Short screw over the board.', 'outcome' => null,
            'wrong' => [
                ['on' => 'screw-long', 'effect' => 'spark', 'message' => 'Through the board.', 'sets' => ['board' => 'marked', 'not-in-scene' => 'x', 'battery' => 'NOT OK']],
                ['on' => 'tweezers', 'effect' => 'smoke', 'message' => 'Punctured.'],
            ],
        ]]]);

        $this->assertSame([], $problems);
        $this->assertSame(['board' => 'marked'], $clean['steps'][0]['wrong'][0]['sets']); // only real objects, valid states
        $this->assertSame('smoke', $clean['steps'][0]['wrong'][1]['effect']);
        $this->assertArrayNotHasKey('sets', $clean['steps'][0]['wrong'][1]);
    }

    public function test_branching_runs_are_scored_against_the_cause_that_was_played(): void
    {
        [$content] = ScenarioContent::clean(self::SCENARIO);
        $unplug = ['step' => 'unplug', 'action' => 'tap', 'value' => 'wall-switch'];
        $this->assertSame(100, ScenarioContent::score($content, [$unplug, ['step' => 'reseat', 'action' => 'tap', 'value' => 'psu-cable']], 'job', 'cable')['score']);
        $this->assertFalse(ScenarioContent::score($content, [$unplug, ['step' => 'reseat', 'action' => 'tap', 'value' => 'psu-cable']], 'job', 'ram')['completed']);
        $this->assertFalse(ScenarioContent::score($content, [$unplug], 'job', null)['completed']); // the cause must be named

        $learner = ScenarioContent::localise($content + ['review' => ['en' => ['by' => 'HQ']]], 'en');
        $this->assertSame([['id' => 'ram', 'start' => []], ['id' => 'cable', 'start' => ['psu-cable' => 'loose']]], $learner['variants']); // no labels: they give the answer away
    }

    public function test_the_studio_home_lists_scenarios_by_programme(): void
    {
        $this->scenario();
        $this->hq('GET', '/activities?kind=scenario')->assertOk()
            ->assertJsonPath('data.0.title', fn ($t) => is_string($t))
            ->assertJsonFragment(['code' => 'TS-S01', 'kind' => 'scenario']);
        $this->hq('GET', '/activities?kind=nope')->assertUnprocessable();
    }

    public function test_a_coding_job_survives_the_studio_and_publishing_needs_a_check_after_the_last_change(): void
    {
        $id = $this->scenario();
        $job = ['scene' => 'code-workbench', 'pass_mark' => 70, 'outcome' => 'TS-2.2', 'job' => ['minutes' => 15, 'customer' => ''], 'workbench' => [
            'language' => 'javascript', 'mode' => 'review', 'file' => 'fee.js', 'task' => ['title' => 'Review the change.', 'detail' => '', 'lines' => ''],
            'starter' => "function fee(n) {\n  return n * 3;\n}", 'solution' => "function fee(n) {\n  return n * 2;\n}",
            'tests' => [['name' => 'Two', 'call' => 'fee(2)', 'expect' => 4]], 'hidden' => [], 'hints' => [],
            'review' => ['title' => 'Fee', 'author' => 'Sipho', 'branch' => 'fee', 'description' => 'Doubles.', 'before' => "function fee(n) {\n  return n;\n}",
                'predict' => ['question' => 'What does fee(2) return?', 'call' => 'fee(2)', 'options' => ['4', '6'], 'answer' => 1], 'issues' => [2], 'decision' => 'request'],
        ]];
        $draft = $this->hq('PATCH', "/activities/{$id}", ['scenario' => $job])->assertOk()
            ->assertJsonPath('data.draft.scenario.workbench.solution', "function fee(n) {\n  return n * 2;\n}") // HQ authors see the solution
            ->assertJsonPath('data.draft.scenario.outcome', 'TS-2.2')
            ->assertJsonPath('data.draft.checked', null)
            ->assertJsonPath('data.problems', ['Run "Check this job" after your last change, then save.'])
            ->json('data.draft.scenario');
        $this->assertArrayNotHasKey('answer', $draft['workbench']['review']['predict']);

        // The form sends the job back without the answers (they live in the steps): they are kept, and the check stamps it.
        $checked = $this->hq('PATCH', "/activities/{$id}", ['scenario' => $draft, 'checked' => true])->assertOk()
            ->assertJsonPath('data.problems', [])->json('data.draft');
        $this->assertSame([['1'], ['2'], ['request']], array_column(array_slice($checked['scenario']['steps'], 0, 3), 'answers'));
        $this->assertSame($draft, $checked['scenario']);
        $this->assertNotNull($checked['checked']);

        // Reviewing keeps the stamp; an edit after the check needs another check before publishing.
        $this->hq('POST', "/activities/{$id}/review", ['locale' => 'en', 'reviewed' => true], $this->reviewer)->assertOk();
        $edited = $draft;
        $edited['workbench']['tests'][0]['name'] = 'Two people';
        $this->hq('PATCH', "/activities/{$id}", ['scenario' => $edited])->assertOk()->assertJsonPath('data.problems.0', 'Run "Check this job" after your last change, then save.');
        $this->hq('POST', "/activities/{$id}/publish", [], $this->publisher)->assertUnprocessable()
            ->assertJsonPath('errors.publish.0', 'Run "Check this job" after your last change, then save.');
        $this->hq('PATCH', "/activities/{$id}", ['scenario' => $edited, 'checked' => true])->assertOk();
        $this->hq('POST', "/activities/{$id}/review", ['locale' => 'en', 'reviewed' => true], $this->reviewer)->assertOk();
        $this->hq('POST', "/activities/{$id}/publish", [], $this->publisher)->assertOk();
        // Published, the job still carries its stamp, so opening and publishing again needs no new check.
        $this->hq('GET', "/activities/{$id}")->assertOk()->assertJsonPath('data.problems', [])->assertJsonPath('data.draft.scenario.workbench.tests.0.name', 'Two people');

        // Checking the live job again changes nothing for learners: it is stamped, not turned into a new draft.
        $live = $this->hq('GET', "/activities/{$id}")->json('data.draft.scenario');
        $this->hq('PATCH', "/activities/{$id}", ['scenario' => $live, 'checked' => true])->assertOk()
            ->assertJsonPath('data.has_draft', false)->assertJsonPath('data.content_version', 1)->assertJsonPath('data.problems', []);
    }

    public function test_the_customer_voice_survives_a_studio_save(): void
    {
        $id = $this->scenario();
        $talk = ['scene' => 'phone-call', 'pass_mark' => 70, 'voice' => 'male', 'job' => ['minutes' => 5, 'customer' => 'A caller.'], 'variants' => [],
            'steps' => [['id' => 'greet', 'type' => 'choose', 'prompt' => 'Greet.', 'line' => 'Hello?', 'options' => ['Good morning', 'What?'], 'answer' => 0]]];
        $this->hq('PATCH', "/activities/{$id}", ['scenario' => $talk])->assertOk()->assertJsonPath('data.draft.scenario.voice', 'male');
        $this->hq('PATCH', "/activities/{$id}", ['family' => 'Calls'])->assertOk()->assertJsonPath('data.draft.scenario.voice', 'male');
    }
}
