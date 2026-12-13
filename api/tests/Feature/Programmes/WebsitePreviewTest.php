<?php

declare(strict_types=1);

namespace Tests\Feature\Programmes;

use App\Learning\ActivityCatalogue;
use App\Learning\ScenarioContent;
use App\Models\Activity;
use App\Models\Centre;
use App\Models\LicencePool;
use App\Models\Package;
use App\Models\PreviewSignup;
use App\Models\Programme;
use App\Models\ProgrammeVersion;
use App\Models\User;
use App\Notifications\PreviewLink;
use App\Programmes\GuideImporter;
use App\Programmes\SimulatorReviews;
use App\Programmes\WebsitePreview;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Access\AccessTestCase;

/** Sprints C6a and C6b: HQ offers validated simulators on the academies' websites before enrolment, within per-family limits. */
final class WebsitePreviewTest extends AccessTestCase
{
    private const TRY = 'http://ubuntu.simuwork.test/api/v1/site/taster?programme=technical-support';

    /** @var array<string, string> simulator code => id */
    private array $ids = [];

    protected function setUp(): void
    {
        parent::setUp();
        app(GuideImporter::class)->import(publish: true);
        app(TenantContext::class)->runAs(null, function (): void {
            $version = ProgrammeVersion::query()->whereHas('programme', fn ($q) => $q->where('code', 'technical-support'))->where('status', 'published')->firstOrFail();
            $catalogue = app(ActivityCatalogue::class);
            $sims = [['TS-S90', 'PC will not start', 'Hardware'], ['TS-S91', 'Slow laptop', 'Hardware'], ['TS-S92', 'A new SSD', 'Hardware'], ['TS-S93', 'No network at desk 4', 'Networks and connectivity']];
            foreach ($sims as $i => [$code, $title, $family]) {
                $a = $catalogue->create($version, ['kind' => 'scenario', 'code' => $code, 'title' => $title, 'weight' => 1, 'required' => true], []);
                $catalogue->publish($a);
                $a->update(['minutes' => 5 + $i, 'family' => $family, 'summary' => "One line about {$title}.", 'content' => ScenarioContent::clean(['scene' => 'pc-bench', 'pass_mark' => 70, 'job' => null, 'steps' => [
                    ['id' => 'unplug', 'type' => 'tap', 'target' => 'wall-switch', 'prompt' => 'Make it safe.', 'why' => 'Power off before you open a PC.'],
                ]])[0]]);
                $this->ids[$code] = $a->id;
            }
        }, platform: true);
        app(TenantContext::class)->clear();
    }

    public function test_hq_offers_validated_simulators_within_the_family_limits_and_visitors_play_only_the_open_ones(): void
    {
        [$expertUser, $sme] = $this->person(null, 'sme_reviewer', ['email' => 'nomsa@muzhi.test', 'name' => 'Nomsa Dube']);
        [, $manager] = $this->fresh()->person(null, 'content_manager', ['email' => 'content@mayuraconsultancy.com']);
        $level = fn (string $code, ?string $to, string $token) => $this->fresh()->putJson($this->url("/platform/simulators/{$this->ids[$code]}/preview", self::HQ), ['level' => $to], $this->bearer($token));

        // Not validated yet: nothing can be offered. An expert without publishing rights can't choose either.
        $level('TS-S90', 'open', $manager)->assertUnprocessable()->assertJsonValidationErrors('level');
        $this->validate($expertUser, ['TS-S90', 'TS-S91', 'TS-S92', 'TS-S93']);
        $level('TS-S90', 'open', $sme)->assertForbidden();

        // One open and two free per skill family.
        $level('TS-S90', 'open', $manager)->assertOk()->assertJsonPath('data.preview', 'open');
        $level('TS-S91', 'open', $manager)->assertUnprocessable();
        $level('TS-S91', 'free', $manager)->assertOk();
        $level('TS-S92', 'free', $manager)->assertOk();
        $level('TS-S90', 'free', $manager)->assertUnprocessable(); // would be a third free one
        $level('TS-S93', 'open', $manager)->assertOk(); // another family has its own allowance
        $level('TS-S93', 'party', $manager)->assertUnprocessable();
        $this->assertAudited('simulators.preview');
        $this->assertSame(['TS-S90' => 'open', 'TS-S91' => 'free', 'TS-S92' => 'free', 'TS-S93' => 'open'],
            json_decode((string) DB::table('programmes')->where('code', 'technical-support')->value('preview'), true));
        $gallery = collect($this->fresh()->getJson($this->url('/platform/simulators', self::HQ), $this->bearer($manager))->assertOk()->json('data'))->firstWhere('code', 'technical-support');
        $this->assertSame('free', collect($gallery['simulators'])->firstWhere('code', 'TS-S91')['preview']);

        // The academy's Try page lists the jobs by family: open first, then free, then locked; no steps for any of them.
        $this->publishSite();
        $data = $this->fresh()->getJson(self::TRY)->assertOk()->json('data');
        $families = collect($data['catalogue'])->keyBy('family');
        $this->assertSame([['TS-S90', 'open'], ['TS-S91', 'free'], ['TS-S92', 'free']], array_map(fn ($s) => [$s['code'], $s['level']], $families['Hardware']['sims']));
        $this->assertSame('open', $families['Networks and connectivity']['sims'][0]['level']);
        $this->assertArrayNotHasKey('content', $families['Hardware']['sims'][1]);
        // The platform's landing page says how many more jobs can be tried free.
        $this->fresh()->get('http://simuwork.test/')->assertOk()->assertSee('2 more jobs free to try');

        // Visitors play an open job by its code; a free or locked one, or one without its programme, is refused.
        $this->fresh()->getJson(self::TRY.'&sim=TS-S93')->assertOk()->assertJsonPath('data.scenario.code', 'TS-S93');
        $this->fresh()->getJson(self::TRY.'&sim=TS-S91')->assertNotFound();
        $this->fresh()->getJson('http://ubuntu.simuwork.test/api/v1/site/taster?sim=TS-S93')->assertNotFound();

        // A change after validation takes it off the website until an expert validates it again; HQ's choice is kept.
        app(TenantContext::class)->runAs(null, fn () => Activity::query()->findOrFail($this->ids['TS-S93'])->increment('content_version'), platform: true);
        app(TenantContext::class)->clear();
        $this->fresh()->getJson(self::TRY.'&sim=TS-S93')->assertNotFound();
        $this->assertSame('locked', collect($this->fresh()->getJson(self::TRY)->json('data.catalogue'))->firstWhere('family', 'Networks and connectivity')['sims'][0]['level']);
        $this->fresh()->getJson($this->url("/platform/simulators/{$this->ids['TS-S93']}/review", self::HQ), $this->bearer($manager))->assertOk()->assertJsonPath('data.preview', 'open');

        // Back to enrolled only.
        $level('TS-S90', null, $manager)->assertOk()->assertJsonPath('data.preview', null);
    }

    public function test_c6b_a_visitor_signs_up_free_plays_the_free_jobs_and_keeps_the_best_result_as_a_lead_for_the_academy(): void
    {
        Notification::fake();
        [$expertUser] = $this->person(null, 'sme_reviewer', ['email' => 'nomsa@muzhi.test', 'name' => 'Nomsa Dube']);
        $this->validate($expertUser, ['TS-S90', 'TS-S91', 'TS-S92']);
        DB::table('programmes')->where('code', 'technical-support')->update(['preview' => json_encode(['TS-S90' => 'open', 'TS-S91' => 'free'])]);
        $this->publishSite();
        $host = 'http://ubuntu.simuwork.test/api/v1';
        $form = ['programme' => 'technical-support', 'name' => 'Thandi', 'email' => 'Thandi@Example.com', 'locale' => 'zu'];

        // Consent is required; nothing is stored without it.
        $this->fresh()->postJson("{$host}/site/preview/signups", $form)->assertUnprocessable()->assertJsonValidationErrors('consent');
        $key = $this->fresh()->postJson("{$host}/site/preview/signups", $form + ['consent' => true])->assertCreated()
            ->assertJsonPath('data.me.name', 'Thandi')->json('data.key');
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $key);
        $row = $this->in(fn () => PreviewSignup::query()->firstOrFail());
        $this->assertSame(['thandi@example.com', '2026-12', 'zu'], [$row->email, $row->consent_version, $row->locale]);
        $this->assertNotSame($key, $row->key_hash); // only the hash is kept
        Notification::assertSentOnDemand(PreviewLink::class, fn (PreviewLink $n) => str_ends_with($n->url, "/try/technical-support?key={$key}"));

        // The same address again: the link goes by email, no key in the page.
        $this->fresh()->postJson("{$host}/site/preview/signups", $form + ['consent' => true, 'name' => 'Someone else'])->assertStatus(202)->assertJsonMissingPath('data.key');
        Notification::assertSentOnDemandTimes(PreviewLink::class, 2);

        // With the key: the free job plays; a locked one doesn't; without the key the free one is refused.
        $k = ['X-Preview-Key' => $key];
        $this->fresh()->getJson(self::TRY.'&sim=TS-S91')->assertNotFound();
        $this->fresh()->getJson(self::TRY.'&sim=TS-S91', $k)->assertOk()->assertJsonPath('data.scenario.code', 'TS-S91')->assertJsonPath('data.me.name', 'Thandi')
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->fresh()->getJson(self::TRY.'&sim=TS-S92', $k)->assertNotFound();

        // Results: the best is kept and the plays counted; a locked job can't be recorded; a wrong key is refused.
        $this->fresh()->postJson("{$host}/site/preview/runs", ['sim' => 'TS-S91', 'score' => 80, 'stars' => 2], $k)->assertOk();
        $this->fresh()->postJson("{$host}/site/preview/runs", ['sim' => 'TS-S91', 'score' => 60, 'stars' => 1], $k)->assertOk()
            ->assertJsonPath('data.runs.TS-S91', ['score' => 80, 'stars' => 2, 'plays' => 2]);
        $this->fresh()->postJson("{$host}/site/preview/runs", ['sim' => 'TS-S92', 'score' => 90, 'stars' => 3], $k)->assertNotFound();
        $this->fresh()->postJson("{$host}/site/preview/runs", ['sim' => 'TS-S91', 'score' => 90, 'stars' => 3], ['X-Preview-Key' => str_repeat('a', 64)])->assertUnauthorized();

        // The emailed link confirms the address.
        $this->fresh()->postJson("{$host}/site/preview/confirm", [], $k)->assertOk()->assertJsonPath('data.confirmed', true);

        // The academy sees the lead; another academy sees nothing of it.
        [, $admin] = $this->fresh()->person($this->ubuntu, 'tp_admin', ['email' => 'admin2@ubuntu.test']);
        $lead = $this->fresh()->getJson($this->url('/preview-signups'), $this->bearer($admin))->assertOk()->json('data.0');
        $this->assertSame(['Thandi', 'thandi@example.com', true, 1, 80], [$lead['name'], $lead['email'], $lead['confirmed'], $lead['jobs'], $lead['best']]);
        [, $other] = $this->fresh()->person($this->lebone, 'tp_admin', ['email' => 'admin@lebone.test']);
        $this->fresh()->getJson($this->url('/preview-signups', 'lebone.simuwork.test'), $this->bearer($other))->assertOk()->assertJsonPath('data', []);

        // POPIA: deleted 12 months after the last visit.
        $this->in(fn () => PreviewSignup::query()->update(['last_seen_at' => now()->subMonths(13)]));
        $this->artisan('applications:purge')->assertSuccessful();
        $this->assertSame(0, $this->in(fn () => PreviewSignup::query()->count()));
    }

    public function test_a_3d_job_is_the_one_anyone_can_try_and_comes_first_on_the_website(): void
    {
        // TS-S91 is a desk job; the other Hardware jobs are on the 3D PC bench.
        $this->in(function (): void {
            $a = Activity::query()->findOrFail($this->ids['TS-S91']);
            $a->update(['content' => ScenarioContent::clean(['scene' => 'helpdesk-desk', 'pass_mark' => 70, 'job' => null, 'steps' => [
                ['id' => 'look', 'type' => 'choose', 'prompt' => 'What first?', 'options' => ['Ask', 'Guess'], 'answer' => 0, 'why' => 'Ask before you act.'],
            ]])[0]]);
        });
        $programme = Programme::query()->where('code', 'technical-support')->firstOrFail();
        // Launch had offered the desk job to everyone.
        $programme->forceFill(['pilot_live' => true, 'preview' => ['TS-S91' => 'open', 'TS-S93' => 'open']])->save();
        $preview = app(WebsitePreview::class);
        $this->assertSame(1, $preview->prefer3d($programme->refresh()));
        $this->assertEquals(['TS-S91' => 'free', 'TS-S93' => 'open', 'TS-S90' => 'open'], $programme->refresh()->preview);
        $this->assertSame(0, $preview->prefer3d($programme)); // nothing more to change
        $catalogue = $preview->catalogue($programme);
        $hardware = collect($catalogue)->firstWhere('family', 'Hardware');
        $this->assertSame(['TS-S90', true, 'open'], [$hardware['sims'][0]['code'], $hardware['sims'][0]['three_d'], $hardware['sims'][0]['level']]);
        $this->assertTrue($catalogue[0]['sims'][0]['three_d']);

        // Visitors play it on the academy's website while the programme is in pilot, before any expert review.
        $this->publishSite();
        $try = $this->fresh()->getJson(self::TRY)->assertOk();
        $this->assertSame(['TS-S90', 'open', true], [$try->json('data.catalogue.0.sims.0.code'), $try->json('data.catalogue.0.sims.0.level'), $try->json('data.catalogue.0.sims.0.three_d')]);
        $this->fresh()->getJson(self::TRY.'&sim=TS-S90')->assertOk();
    }

    private function in(callable $fn): mixed
    {
        $r = app(TenantContext::class)->runAs($this->ubuntu, $fn);
        app(TenantContext::class)->clear();

        return $r;
    }

    /** @param list<string> $codes */
    private function validate(User $expert, array $codes): void
    {
        app(TenantContext::class)->runAs(null, function () use ($expert, $codes): void {
            foreach ($codes as $code) {
                app(SimulatorReviews::class)->validate(Activity::query()->findOrFail($this->ids[$code]), $expert);
            }
        }, platform: true);
        app(TenantContext::class)->clear();
    }

    /** The academy holds seats for the programme and publishes its website (the taster is on by default). */
    private function publishSite(): void
    {
        $programme = (string) DB::table('programmes')->where('code', 'technical-support')->value('id');
        app(TenantContext::class)->runAs($this->ubuntu, function () use ($programme): void {
            $package = Package::query()->firstOrCreate(['code' => 'ts-test'], ['name' => 'TS', 'programme_id' => $programme, 'includes_simulators' => true,
                'includes_courses' => true, 'billing' => 'term', 'term_months' => 12, 'min_seats' => 1]);
            LicencePool::query()->forceCreate(['package_id' => $package->id, 'programme_id' => $programme, 'billing' => 'term', 'term_months' => 12,
                'unit_price_cents' => 100000, 'seats' => 10, 'starts_on' => now()->subMonth()->toDateString(), 'ends_on' => now()->addYear()->toDateString(), 'status' => 'active']);
            Centre::query()->create(['name' => 'Main campus']);
        });
        app(TenantContext::class)->clear();
        [, $admin] = $this->fresh()->person($this->ubuntu, 'tp_admin', ['email' => 'admin@ubuntu.test']);
        $draft = $this->fresh()->getJson($this->url('/site'), $this->bearer($admin))->assertOk()->json('data.draft');
        $this->fresh()->putJson($this->url('/site'), ['draft' => $draft], $this->bearer($admin))->assertOk();
        $this->fresh()->postJson($this->url('/site/publish'), [], $this->bearer($admin))->assertOk();
    }
}
