<?php

declare(strict_types=1);

namespace Tests\Feature\Studio;

use App\Learning\ActivityCatalogue;
use App\Learning\LessonContent;
use App\Learning\ScenarioContent;
use App\Models\ProgrammeVersion;
use App\Programmes\BatchDrafting;
use App\Programmes\GuideImporter;
use App\Programmes\ProductionBoard;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Access\AccessTestCase;

/** Sprint 6.4: the HQ production board — outcomes × content, and the quality gates before publishing. */
final class ProductionBoardTest extends AccessTestCase
{
    public function test_the_board_shows_each_outcome_its_content_and_the_gates_still_to_pass(): void
    {
        app(GuideImporter::class)->import(publish: true);
        app(TenantContext::class)->clear();
        [, $author] = $this->person(null, 'scenario_designer');
        $version = ProgrammeVersion::query()->whereHas('programme', fn ($q) => $q->where('code', 'technical-support'))->where('status', 'published')->firstOrFail();
        $catalogue = app(ActivityCatalogue::class);
        app(TenantContext::class)->runAs(null, function () use ($catalogue, $version): void {
            // A published lesson, reviewed in English only.
            $lesson = $catalogue->create($version, ['kind' => 'lesson', 'code' => 'TS-L01', 'title' => 'Working safely', 'weight' => 1], ['TS-2.2']);
            $lesson->update(['content' => ['blocks' => LessonContent::clean([['id' => 'b1', 'type' => 'text', 'body' => 'Switch off at the wall. Then put on the strap.']])[0], 'review' => ['en' => ['by' => 'Zanele (SME)']]]]);
            $catalogue->publish($lesson);
            // A draft scenario from the AI, not yet reviewed, with a step that has no "why" and hard words.
            $sim = $catalogue->create($version, ['kind' => 'scenario', 'code' => 'TS-S01', 'title' => 'A PC won’t boot', 'weight' => 2], []);
            $sim->update(['draft' => ScenarioContent::clean(['scene' => 'pc-bench', 'steps' => [
                ['id' => 'unplug', 'type' => 'tap', 'target' => 'wall-switch', 'prompt' => 'Make it safe.', 'why' => 'Live PCs shock.', 'outcome' => 'TS-2.2'],
                ['id' => 'cause', 'type' => 'choose', 'prompt' => 'Determine the electrostatically compromised componentry configuration responsible.', 'options' => ['PSU', 'RAM'], 'answer' => 1, 'outcome' => 'TS-3.2'],
            ]])[0] + ['review' => ['en' => ['ai' => true]]]]);
        }, platform: true);

        $board = $this->fresh()->getJson($this->url('/platform/programmes/technical-support/production', self::HQ), $this->bearer($author))->assertOk()->json('data');
        $row = collect($board['outcomes'])->keyBy('code');
        $this->assertSame(['lesson' => 'published', 'simulator' => 'draft', 'translations' => 'none'], array_intersect_key($row['TS-2.2'], ['lesson' => 1, 'simulator' => 1, 'translations' => 1]));
        $this->assertSame(['lesson' => null, 'simulator' => 'draft'], array_intersect_key($row['TS-3.2'], ['lesson' => 1, 'simulator' => 1]));
        $this->assertNull(collect($board['outcomes'])->firstWhere('code', 'TS-1.1')['lesson']); // a gap: shown in red
        $this->assertGreaterThan(5, $board['summary']['outcomes']);
        $this->assertSame([1, 2, 0, 0], [$board['summary']['with_lesson'], $board['summary']['with_simulator'], $board['summary']['with_questions'], $board['summary']['ready']]);
        $this->assertSame(array_sum(array_map(fn ($d) => count($d['outcomes']), $board['duty_areas'])), $board['summary']['outcomes']); // every outcome sits in a duty area

        $items = collect($board['items'])->keyBy('code');
        $this->assertSame(['languages'], array_column($items['TS-L01']['gates'], 'gate')); // only the translations are left
        $this->assertSame(['missing' => ['zu', 'xh', 'af']], array_intersect_key($items['TS-L01']['gates'][0], ['missing' => 1]));
        $sim = $items['TS-S01'];
        $this->assertSame(['draft', true, false], [$sim['status'], $sim['ai'], $sim['ready']]);
        $this->assertSame(['why', 'reading', 'sme', 'languages'], array_column($sim['gates'], 'gate'));
        $this->assertSame(['cause'], $sim['gates'][0]['steps']);
        $this->assertSame(['TS-2.2', 'TS-3.2'], $sim['step_outcomes']);

        // Providers can't see HQ's production board.
        [, $admin] = $this->person($this->ubuntu, 'tp_admin');
        $this->fresh()->getJson($this->url('/platform/programmes/technical-support/production', self::HQ), $this->bearer($admin))->assertUnauthorized(); // a provider token is not valid at HQ
        $this->assertSame(0, DB::table('audit_logs')->where('action', 'like', 'production%')->count()); // reading the board changes nothing
    }

    public function test_the_reading_check_flags_long_sentences_and_long_words_only(): void
    {
        $this->assertFalse(ProductionBoard::reading('Switch off at the wall. Put on the antistatic strap. Open the case.')['hard']);
        $this->assertTrue(ProductionBoard::reading('When you have made absolutely sure that the computer is switched off at the wall and that the strap is on your wrist and clipped to the frame you may open it.')['hard']);
        $this->assertTrue(ProductionBoard::reading('Electrostatically compromised componentry necessitates troubleshooting.')['hard']);
        $this->assertSame(['words_per_sentence' => 0.0, 'long_words' => 0.0, 'hard' => false], ProductionBoard::reading(''));
    }

    public function test_batch_drafting_fills_a_duty_areas_gaps_with_ai_drafts_that_need_an_sme_and_never_duplicates(): void
    {
        app(GuideImporter::class)->import(publish: true);
        app(TenantContext::class)->clear();
        [, $author] = $this->person(null, 'scenario_designer');
        $version = ProgrammeVersion::query()->whereHas('programme', fn ($q) => $q->where('code', 'technical-support'))->where('status', 'published')->firstOrFail();
        $area = DB::table('duty_areas')->where('programme_version_id', $version->id)->orderBy('number')->first();
        $codes = DB::table('outcomes')->where('duty_area_id', $area->id)->orderBy('position')->pluck('code')->all();
        $url = $this->url('/platform/programmes/technical-support/production/draft', self::HQ);
        $board = fn () => $this->fresh()->getJson($this->url('/platform/programmes/technical-support/production', self::HQ), $this->bearer($author))->json('data');

        config(['services.anthropic.key' => '']);
        $this->fresh()->postJson($url, ['duty_area' => $area->id, 'scene' => 'phone-call'], $this->bearer($author))->assertUnprocessable()->assertJsonValidationErrors('ai');
        config(['services.anthropic.key' => 'test-key', 'services.anthropic.model' => 'claude-test']);
        $this->fresh()->postJson($url, ['duty_area' => $area->id, 'scene' => 'moon-base'], $this->bearer($author))->assertUnprocessable()->assertJsonValidationErrors('scene');

        $scenarioOk = true;
        $reply = fn (array $data) => Http::response(['content' => [['type' => 'text', 'text' => json_encode($data)]]]);
        Http::fake(['api.anthropic.com/*' => function ($request) use ($reply, $codes, &$scenarioOk) {
            $body = (string) json_encode($request->data());

            return match (true) {
                str_contains($body, 'workplace simulator scenarios') => $scenarioOk ? $reply(['job' => ['minutes' => 8, 'customer' => 'A stressed caller.'], 'steps' => [
                    ['id' => 'greet', 'type' => 'choose', 'line' => '', 'prompt' => 'Answer the call.', 'options' => ['Good morning, service desk.', 'Yes?'], 'answer' => 0, 'moment' => 'greet', 'why' => 'First words set the tone.', 'outcome' => $codes[0]],
                    ['id' => 'verify', 'type' => 'choose', 'line' => 'Reset my password.', 'prompt' => 'First?', 'options' => ['Check who it is.', 'Reset it.'], 'answer' => 0, 'moment' => 'verify', 'critical' => true, 'why' => 'Stops account takeover.', 'outcome' => $codes[0]],
                ]]) : $reply(['steps' => []]),
                str_contains($body, 'summative knowledge questions') => $reply(['questions' => [
                    ['type' => 'single', 'prompt' => 'What do you log first?', 'options' => ['The caller’s problem', 'The weather'], 'answer' => 0, 'explain' => 'The ticket is about the problem.', 'outcome' => $codes[0], 'marks' => 1],
                ]]),
                default => $reply(['blocks' => [['type' => 'text', 'body' => 'Log every call. Keep it short.'], ['type' => 'check', 'prompt' => 'First step?', 'options' => ['Log it', 'Ignore it'], 'answer' => 0, 'explain' => 'Every call is logged.', 'outcome' => $codes[0]]]]),
            };
        }]);

        $this->fresh()->postJson($url, ['duty_area' => $area->id, 'scene' => 'phone-call'], $this->bearer($author))->assertStatus(202);
        $b = $board();
        $drafting = collect($b['duty_areas'])->firstWhere('id', $area->id)['drafting'];
        $this->assertSame('done', $drafting['status']);
        $this->assertCount(count($codes) + 2, $drafting['made']); // a lesson per outcome, one scenario, one test
        foreach (collect($b['outcomes'])->whereIn('code', $codes) as $row) {
            $this->assertSame('draft', $row['lesson'], $row['code']);
            $this->assertSame('draft', $row['simulator'], $row['code']);
        }
        $this->assertSame(1, collect($b['outcomes'])->firstWhere('code', $codes[0])['questions']['draft']);
        $sim = collect($b['items'])->firstWhere('kind', 'scenario');
        $this->assertTrue($sim['ai']);
        $this->assertContains('sme', array_column($sim['gates'], 'gate')); // an SME must still sign it off
        $draft = json_decode((string) DB::table('activities')->where('id', $sim['id'])->value('draft'), true);
        $this->assertSame(['phone-call', ['greet', 'verify'], ['ai' => true]], [$draft['scene'], array_column($draft['steps'], 'id'), $draft['review']['en']]); // the studio opens it as normal
        $this->assertSame(0, DB::table('activities')->where('programme_version_id', $version->id)->where('status', 'published')->count()); // nothing reaches learners

        // Running it again makes nothing new: every gap is filled.
        $this->fresh()->postJson($url, ['duty_area' => $area->id, 'scene' => 'phone-call'], $this->bearer($author))->assertStatus(202);
        $this->assertSame([], collect($board()['duty_areas'])->firstWhere('id', $area->id)['drafting']['made']);

        // In another duty area a failed part is reported, and the rest is still made.
        $scenarioOk = false;
        $other = DB::table('duty_areas')->where('programme_version_id', $version->id)->orderBy('number')->skip(1)->first();
        $this->fresh()->postJson($url, ['duty_area' => $other->id, 'scene' => 'pc-bench'], $this->bearer($author))->assertStatus(202);
        $drafting = collect($board()['duty_areas'])->firstWhere('id', $other->id)['drafting'];
        $this->assertSame(['partial', ['scenario']], [$drafting['status'], $drafting['failed']]);
        $this->assertNotEmpty($drafting['made']);
    }

    public function test_the_content_draft_command_plans_and_drafts_whole_batches_with_the_right_scene_per_duty_area(): void
    {
        app(GuideImporter::class)->import(publish: true);
        app(TenantContext::class)->clear();
        $this->person(null, 'super_admin');
        $this->assertSame('shop-counter', BatchDrafting::sceneFor('cellphone-repair', 'Customer intake and job cards'));
        $this->assertSame('phone-bench', BatchDrafting::sceneFor('cellphone-repair', 'Diagnostics'));
        $this->assertSame('phone-call', BatchDrafting::sceneFor('business-process-outsourcing', 'Complaints and sensitive interactions'));

        config(['services.anthropic.key' => '']);
        $this->artisan('content:draft', ['--batch' => 1])->expectsOutputToContain('AI is not set up')->assertFailed();
        // A dry run needs no key and changes nothing: six programmes, 42 duty areas.
        $this->artisan('content:draft', ['--batch' => 1, '--dry-run' => true])->expectsOutputToContain('Would make')->assertSuccessful();
        $this->assertSame(0, DB::table('activities')->count());

        config(['services.anthropic.key' => 'test-key']);
        $reply = fn (array $data) => Http::response(['content' => [['type' => 'text', 'text' => json_encode($data)]]]);
        Http::fake(['api.anthropic.com/*' => function ($request) use ($reply) {
            $body = (string) json_encode($request->data());

            return match (true) {
                str_contains($body, 'workplace simulator scenarios') => $reply(['steps' => [['id' => 'greet', 'type' => 'choose', 'line' => '', 'prompt' => 'Greet the customer.', 'options' => ['Hello, welcome!', 'What?'], 'answer' => 0, 'moment' => 'greet', 'why' => 'First impressions.']]]),
                str_contains($body, 'summative knowledge questions') => $reply(['questions' => [['type' => 'single', 'prompt' => 'Which is safe?', 'options' => ['Power off first', 'Work live'], 'answer' => 0, 'explain' => 'Safety first.', 'marks' => 1]]]),
                default => $reply(['blocks' => [['type' => 'text', 'body' => 'Work safely. Check twice.']]]),
            };
        }]);
        $this->artisan('content:draft', ['programmes' => ['cellphone-repair']])->expectsOutputToContain('Every draft waits in HQ')->assertSuccessful();
        $version = ProgrammeVersion::query()->whereHas('programme', fn ($q) => $q->where('code', 'cellphone-repair'))->where('status', 'published')->firstOrFail();
        $areas = DB::table('duty_areas')->where('programme_version_id', $version->id)->count();
        $outcomes = DB::table('outcomes')->where('programme_version_id', $version->id)->count();
        $this->assertSame($outcomes, DB::table('activities')->where('programme_version_id', $version->id)->where('kind', 'lesson')->count());
        $this->assertSame($areas, DB::table('activities')->where('programme_version_id', $version->id)->where('kind', 'scenario')->count());
        $this->assertSame($areas, DB::table('assessment_tasks')->where('programme_version_id', $version->id)->where('kind', 'test')->count()); // plus one practical checklist per duty area (PE-2a)
        $scenes = DB::table('activities')->where('programme_version_id', $version->id)->where('kind', 'scenario')->pluck('draft')->map(fn ($d) => json_decode((string) $d, true)['scene'])->unique()->sort()->values()->all();
        $this->assertSame(['phone-bench', 'shop-counter'], $scenes);
        $this->assertSame(0, DB::table('activities')->where('status', 'published')->count());

        // Run again: nothing is missing, so no AI calls.
        Http::fake();
        $this->artisan('content:draft', ['programmes' => ['cellphone-repair'], '--dry-run' => true])->expectsOutputToContain('Would make: 0 AI calls')->assertSuccessful();
    }
}
