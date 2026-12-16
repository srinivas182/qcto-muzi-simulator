<?php

declare(strict_types=1);

namespace Tests\Feature\Studio;

use App\Content\ContentWave;
use App\Jobs\BuildProgrammeItem;
use App\Jobs\LaunchProgramme;
use App\Jobs\MakeAvatarVideo;
use App\Learning\ActivityCatalogue;
use App\Models\Activity;
use App\Models\OutcomeCrosswalk;
use App\Models\Programme;
use App\Models\ProgrammeVersion;
use App\Models\User;
use App\Programmes\CurriculumImport;
use App\Programmes\GuideImporter;
use App\Programmes\PilotLive;
use App\Programmes\ProgrammeLaunch;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Access\AccessTestCase;

/**
 * One-click "Launch programme" (Srini, 13 Dec 2026): everything live, content linked to the curriculum by the AI
 * (awaiting an expert), the gaps drafted and published, website previews offered; and on import in pilot.
 */
final class ProgrammeLaunchTest extends AccessTestCase
{
    private User $adminUser;

    private string $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.anthropic.key' => 'test-key', 'services.anthropic.model' => 'claude-test']);
        app(GuideImporter::class)->import(publish: true);
        app(ContentWave::class)->load('technical-support');
        app(TenantContext::class)->clear();
        [$this->adminUser, $this->admin] = $this->person(null, 'super_admin');
    }

    public function test_one_click_puts_everything_live_links_it_by_ai_drafts_the_gaps_and_offers_previews(): void
    {
        $new = $this->importCurriculum();
        $this->assertGreaterThan(0, Activity::query()->where('programme_version_id', $new->id)->whereNotNull('source_outcomes')->count());
        // The AI maps every earlier outcome to the first curriculum outcome (enough to prove the links are applied).
        $sources = array_column($this->hq('GET', '/programmes/technical-support/crosswalk')->json('data.sources'), 'code');
        Http::fake(['api.anthropic.com/*' => Http::response(['content' => [['type' => 'text', 'text' => json_encode(['links' => array_map(fn ($c) => ['from' => $c, 'to' => ['TS-M1.1'], 'why' => 'Same work.'], $sources), 'items' => ['Switches off and unplugs before opening a PC'], 'outcomes' => ['TS-M1.1']])]]])]);
        Bus::fake([BuildProgrammeItem::class]);

        [, $sme] = $this->fresh()->person(null, 'sme_reviewer', ['email' => 'nomsa@muzhi.test']);
        $this->hq('POST', '/programmes/technical-support/launch', [], $sme)->assertForbidden();
        $this->hq('POST', '/programmes/technical-support/launch')->assertAccepted();

        $state = $this->hq('GET', '/programmes/technical-support/launch')->assertOk()->json('data');
        $this->assertSame('done', $state['status'], (string) json_encode($state));
        $this->assertSame(['done', 'done', 'done', 'done', 'done'], array_column($state['steps'], 'status'));
        $this->assertStringContainsString('workplace observation', (string) $state['steps']['final']['note']);
        // 1. Live.
        $programme = Programme::query()->where('code', 'technical-support')->firstOrFail();
        $this->assertTrue($programme->pilot_live);
        $this->assertSame(0, Activity::query()->where('programme_version_id', $new->id)->where('status', '<>', Activity::PUBLISHED)->count());
        // 2. Linked by AI, awaiting an expert: nobody recorded as having confirmed.
        $this->assertSame(count($sources), OutcomeCrosswalk::query()->where('status', OutcomeCrosswalk::AI)->whereNull('confirmed_by')->count());
        $this->assertGreaterThan(0, DB::table('activity_outcomes')->join('activities', 'activities.id', '=', 'activity_outcomes.activity_id')->where('activities.programme_version_id', $new->id)->where('outcome_code', 'TS-M1.1')->count());
        $this->assertStringContainsString('links applied by AI', (string) $state['steps']['link']['note']);
        // 3. The gaps (the other curriculum outcomes) are queued for AI drafts.
        Bus::assertDispatched(BuildProgrammeItem::class);
        // 4. Previews offered per family where HQ hadn't chosen.
        $this->assertContains('open', array_values((array) $programme->preview));
        $this->assertAudited('programmes.crosswalk_ai_linked');

        // An expert still confirms or removes each AI link; Confirm all includes them.
        $this->hq('POST', '/programmes/technical-support/crosswalk/confirm-all', [], $sme)->assertOk();
        $this->assertSame(0, OutcomeCrosswalk::query()->where('status', OutcomeCrosswalk::AI)->count());
    }

    public function test_launch_with_presenter_videos_gives_every_live_lesson_an_ai_intro_at_the_top_and_its_video(): void
    {
        config(['services.heygen.key' => 'x']);
        $programme = Programme::query()->where('code', 'technical-support')->firstOrFail();
        $version = $programme->published()->firstOrFail();
        $lessons = Activity::query()->where('programme_version_id', $version->id)->where('kind', Activity::LESSON)->orderBy('position')->get();
        $this->assertGreaterThan(1, $lessons->count());
        // One lesson already has its video: it is left alone.
        $done = $lessons->first();
        $blocks = [['id' => 'avdone01', 'type' => 'avatar', 'script' => 'Hello.', 'presenter' => 'thandi', 'video_asset_id' => (string) Str::uuid()], ...(array) $done->content['blocks']];
        $done->forceFill(['content' => ['blocks' => $blocks] + (array) $done->content, 'draft' => null])->save();
        Http::fake(['api.anthropic.com/*' => Http::response(['content' => [['type' => 'text', 'text' => json_encode(['script' => 'Hi, I am Thandi. Let us start.', 'links' => [], 'items' => ['Greets the user']])]]])]);
        Bus::fake([BuildProgrammeItem::class, MakeAvatarVideo::class]);

        $this->hq('POST', '/programmes/technical-support/launch', ['videos' => true])->assertAccepted();
        $state = $this->hq('GET', '/programmes/technical-support/launch')->assertOk()->json('data');
        $this->assertSame('done', $state['steps']['videos']['status'], (string) json_encode($state));
        $this->assertStringContainsString(($lessons->count() - 1).' lessons', (string) $state['steps']['videos']['note']);

        Bus::assertDispatchedTimes(MakeAvatarVideo::class, $lessons->count() - 1);
        foreach ($lessons->skip(1) as $l) {
            $l->refresh();
            // The intro is at the top and live at once (pilot), and the lesson stays in the experts' queue.
            $this->assertSame(['avatar', 'Hi, I am Thandi. Let us start.'], [$l->content['blocks'][0]['type'], $l->content['blocks'][0]['script']]);
            $this->assertSame(Activity::PUBLISHED, $l->status);
        }
        $this->assertNull($done->refresh()->draft);

        // Running again starts nothing new: every lesson's video is made or being made.
        $this->hq('POST', '/programmes/technical-support/launch', ['videos' => true])->assertAccepted();
        Bus::assertDispatchedTimes(MakeAvatarVideo::class, $lessons->count() - 1);
        $this->assertStringContainsString('already has', (string) $this->hq('GET', '/programmes/technical-support/launch')->json('data.steps.videos.note'));
    }

    public function test_a_launch_that_never_moved_shows_as_stopped_and_can_run_again_and_a_crash_says_so(): void
    {
        Bus::fake([LaunchProgramme::class]);
        $this->hq('POST', '/programmes/technical-support/launch')->assertAccepted();
        $this->hq('POST', '/programmes/technical-support/launch')->assertUnprocessable(); // still running
        $this->travel(ProgrammeLaunch::STALL_MINUTES + 1)->minutes();
        $this->assertSame('stalled', $this->hq('GET', '/programmes/technical-support/launch')->json('data.status'));
        $this->hq('POST', '/programmes/technical-support/launch')->assertAccepted(); // the button works again
        Bus::assertDispatchedTimes(LaunchProgramme::class, 2);

        $programme = Programme::query()->where('code', 'technical-support')->firstOrFail();
        (new LaunchProgramme($programme->id, $this->adminUser->id))->failed(new \RuntimeException('boom'));
        $state = $this->hq('GET', '/programmes/technical-support/launch')->json('data');
        $this->assertSame('partial', $state['status']);
        $this->assertSame('failed', $state['steps']['live']['status']);
    }

    public function test_an_ai_drafted_lesson_goes_live_with_its_content_and_stays_in_the_review_queue(): void
    {
        $programme = Programme::query()->where('code', 'technical-support')->firstOrFail();
        $version = $programme->published()->firstOrFail();
        $code = (string) DB::table('outcomes')->where('programme_version_id', $version->id)->value('code');
        $lesson = app(TenantContext::class)->runAs(null, function () use ($version, $code): Activity {
            $a = app(ActivityCatalogue::class)->create($version, ['kind' => Activity::LESSON, 'code' => 'TS-L90', 'title' => 'Drafted by AI', 'summary' => null, 'weight' => 1], [$code], $this->adminUser);
            $a->update(['draft' => ['blocks' => [['id' => 'b1', 'type' => 'text', 'body' => 'Switch off at the wall first.']], 'i18n' => [], 'review' => ['en' => ['ai' => true]]]]);

            return $a;
        }, platform: true);
        app(TenantContext::class)->clear();

        $programme->forceFill(['pilot_live' => true])->save();
        $done = app(PilotLive::class)->publishAll($programme);
        $this->assertGreaterThanOrEqual(1, $done['lessons']);
        $live = $lesson->refresh();
        $this->assertSame([Activity::PUBLISHED, 'Switch off at the wall first.'], [$live->status, $live->content['blocks'][0]['body']]);
        $this->assertTrue((bool) ($live->draft['live'] ?? false)); // the review copy, for the experts' queue
        $row = collect($this->hq('GET', '/programmes/technical-support/activities')->json('data.activities'))->firstWhere('code', 'TS-L90');
        $this->assertSame([false, true], [$row['has_draft'], $row['awaiting_review']]);
    }

    public function test_an_imported_curriculum_launches_by_itself_even_before_pilot(): void
    {
        config(['content.auto_launch' => true]);
        Http::fake(['api.anthropic.com/*' => Http::response(['content' => [['type' => 'text', 'text' => json_encode(['links' => []])]]])]);
        Bus::fake([BuildProgrammeItem::class]);
        $this->importCurriculum();
        $state = $this->hq('GET', '/programmes/technical-support/launch')->assertOk()->json('data');
        $this->assertSame('done', $state['steps']['live']['status']);
        $this->assertTrue((bool) $state['videos']); // presenter videos are part of the one click
        $this->assertTrue(Programme::query()->where('code', 'technical-support')->firstOrFail()->pilot_live);
    }

    public function test_u2_4e_a_unit_standard_pack_links_its_simulators_from_the_mcs_map_even_without_an_ai_key(): void
    {
        config(['services.anthropic.key' => null]);
        Bus::fake([BuildProgrammeItem::class]);
        $structure = ['summary' => 'Technical support.', 'purpose' => 'Support users.', 'qualifications' => [], 'to_confirm' => [], 'file' => 'ts.zip', 'duty_areas' => [
            ['title' => 'US 14919 Resolve computer user`s problems', 'credits' => 10, 'outcomes' => [['code' => 'TS-US14919', 'statement' => 'Resolve computer user problems', 'plain_words' => null]]],
            ['title' => 'US 14942 Network communication', 'credits' => 8, 'outcomes' => [
                ['code' => 'TS-US14942-SO1', 'statement' => 'Describe network communication', 'plain_words' => null],
                ['code' => 'TS-US14942-SO2', 'statement' => 'Test network communication', 'plain_words' => null]]],
            ['title' => 'US 114636 Preventative maintenance and safety', 'credits' => 4, 'outcomes' => [['code' => 'TS-US114636', 'statement' => 'Preventive maintenance and safety', 'plain_words' => null]]],
        ]];
        $programme = Programme::query()->where('code', 'technical-support')->firstOrFail();
        $new = app(CurriculumImport::class)->apply($programme, $structure, true, $this->adminUser);
        app(TenantContext::class)->clear();

        $this->hq('POST', '/programmes/technical-support/launch')->assertAccepted();
        $state = $this->hq('GET', '/programmes/technical-support/launch')->assertOk()->json('data');
        $this->assertSame('done', $state['steps']['link']['status'], (string) json_encode($state));
        $this->assertStringContainsString('links from the MCS map', (string) $state['steps']['link']['note']);
        $this->assertStringContainsString('add the AI key', (string) $state['steps']['link']['note']);
        // TS-4.2 (ping, ipconfig) reaches both outcomes of US 14942; TS-1.2 reaches US 14919; nobody confirmed them.
        $links = OutcomeCrosswalk::query()->where('status', OutcomeCrosswalk::MCS)->get(['from_code', 'to_code'])->map(fn ($r) => $r->from_code.'>'.$r->to_code)->all();
        $this->assertContains('TS-4.2>TS-US14942-SO1', $links);
        $this->assertContains('TS-4.2>TS-US14942-SO2', $links);
        $this->assertContains('TS-1.2>TS-US14919', $links);
        $this->assertSame(0, OutcomeCrosswalk::query()->whereNotNull('confirmed_by')->count());
        $linked = DB::table('activity_outcomes')->join('activities', 'activities.id', '=', 'activity_outcomes.activity_id')->where('activities.programme_version_id', $new->id);
        $this->assertGreaterThan(0, (clone $linked)->where('outcome_code', 'TS-US14942-SO2')->count());
        $this->assertGreaterThan(0, (clone $linked)->where('outcome_code', 'TS-US114636')->count());
        $this->assertAudited('programmes.crosswalk_mcs_linked');
        // Shown as "linked by MCS" in the crosswalk; an expert's Confirm all confirms them under the expert's name.
        $view = $this->hq('GET', '/programmes/technical-support/crosswalk')->json('data.sources');
        $this->assertContains('mcs', array_merge(...array_map(fn (array $s) => array_column($s['links'], 'status'), $view)));
        [, $sme] = $this->fresh()->person(null, 'sme_reviewer', ['email' => 'nomsa@muzhi.test']);
        $this->hq('POST', '/programmes/technical-support/crosswalk/confirm-all', [], $sme)->assertOk();
        $this->assertSame(0, OutcomeCrosswalk::query()->where('status', OutcomeCrosswalk::MCS)->count());
    }

    public function test_every_deploy_links_the_content_to_the_unit_standards_of_a_curriculum_imported_earlier(): void
    {
        $structure = ['summary' => 'Technical support.', 'purpose' => 'Support users.', 'qualifications' => [], 'to_confirm' => [], 'file' => 'ts.zip', 'duty_areas' => [
            ['title' => 'US 14942 Network communication', 'credits' => 8, 'outcomes' => [['code' => 'TS-US14942', 'statement' => 'Test network communication', 'plain_words' => null]]],
            ['title' => 'US 114636 Preventative maintenance and safety', 'credits' => 4, 'outcomes' => [['code' => 'TS-US114636', 'statement' => 'Preventive maintenance and safety', 'plain_words' => null]]],
        ]];
        $programme = Programme::query()->where('code', 'technical-support')->firstOrFail();
        $new = app(CurriculumImport::class)->apply($programme, $structure, true, $this->adminUser); // imported before the map existed: nothing linked
        app(TenantContext::class)->clear();
        $linked = fn (string $code) => DB::table('activity_outcomes')->join('activities', 'activities.id', '=', 'activity_outcomes.activity_id')
            ->where('activities.programme_version_id', $new->id)->where('outcome_code', $code)->count();
        $this->assertSame(0, $linked('TS-US14942'));

        $this->artisan('content:wave1', ['programme' => 'technical-support'])->assertSuccessful();
        $this->assertGreaterThan(0, $linked('TS-US14942'));
        $this->assertGreaterThan(0, $linked('TS-US114636'));
        $this->assertSame(0, OutcomeCrosswalk::query()->whereNotNull('confirmed_by')->count()); // nobody confirmed them
        $this->artisan('content:wave1', ['programme' => 'technical-support'])->assertSuccessful(); // idempotent
    }

    private function importCurriculum(): ProgrammeVersion
    {
        $structure = ['summary' => 'Technical support.', 'purpose' => 'Support users.', 'qualifications' => [], 'to_confirm' => [], 'file' => 'ts.pdf', 'duty_areas' => [
            ['title' => 'KM-01: Hardware', 'credits' => 8, 'outcomes' => [['statement' => 'Explain preventive maintenance', 'plain_words' => null]]],
            ['title' => 'PM-01: Practical', 'credits' => 12, 'outcomes' => [['statement' => 'Install a workstation', 'plain_words' => null], ['statement' => 'Fix a printer fault', 'plain_words' => null]]],
        ]];
        $programme = Programme::query()->where('code', 'technical-support')->firstOrFail();
        $version = app(CurriculumImport::class)->apply($programme, $structure, true, $this->adminUser);
        app(TenantContext::class)->clear();

        return $version;
    }

    /** @param array<string, mixed> $body */
    private function hq(string $method, string $path, array $body = [], ?string $token = null): TestResponse
    {
        return $this->fresh()->json($method, $this->url('/platform'.$path, self::HQ), $body, $this->bearer($token ?? $this->admin));
    }
}
