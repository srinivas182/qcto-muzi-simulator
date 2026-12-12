<?php

declare(strict_types=1);

namespace Tests\Feature\Programmes;

use App\Learning\ActivityCatalogue;
use App\Learning\ScenarioContent;
use App\Models\Activity;
use App\Models\ProgrammeVersion;
use App\Programmes\GuideImporter;
use App\Tenancy\TenantContext;
use Database\Seeders\Demo\CellphoneRepairScenarios;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Access\AccessTestCase;

/** Sprint C1.1: the Simulator gallery. Every programme, its published simulators, playable without enrolling. */
final class SimulatorGalleryTest extends AccessTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        app(GuideImporter::class)->import(publish: true);
        app(TenantContext::class)->runAs(null, function (): void {
            $version = ProgrammeVersion::query()->whereHas('programme', fn ($q) => $q->where('code', 'cellphone-repair'))->where('status', 'published')->firstOrFail();
            $catalogue = app(ActivityCatalogue::class);
            foreach (array_slice(CellphoneRepairScenarios::ALL, 0, 2) as $i => $s) {
                $a = $catalogue->create($version, ['kind' => 'scenario', 'code' => $s['code'], 'title' => $s['title'], 'summary' => $s['summary'], 'minutes' => $s['minutes'], 'weight' => $s['weight'],
                    'content' => ScenarioContent::clean($s['content'])[0] + ['i18n' => [], 'review' => []]], $s['outcomes']);
                if ($i === 0) {
                    $catalogue->publish($a); // the second stays a draft: never in the gallery
                }
            }
        }, platform: true);
        app(TenantContext::class)->clear();
    }

    public function test_provider_admins_browse_every_programme_and_play_a_published_simulator(): void
    {
        [, $token] = $this->person($this->ubuntu, 'tp_admin');
        $list = $this->getJson($this->url('/simulators'), $this->bearer($token))->assertOk()->json('data');
        $this->assertCount(13, $list);
        $cpr = collect($list)->firstWhere('code', 'cellphone-repair');
        $this->assertSame(['CPR-S01'], array_column($cpr['simulators'], 'code'));
        $this->assertSame('talk', $cpr['simulators'][0]['kit']);
        $this->assertContains('CPR-1.3', $cpr['simulators'][0]['outcomes']);
        $this->assertNull($cpr['simulators'][0]['reviewed_by']); // honest: no subject expert has signed it off yet

        $played = $this->fresh()->getJson($this->url('/simulators/'.$cpr['simulators'][0]['id'].'?locale=zu'), $this->bearer($token))->assertOk()->json('data');
        $this->assertSame('en', $played['locale']); // no reviewed isiZulu yet: served in English
        $this->assertSame('shop-counter', $played['content']['scene']);
        $this->assertSame('cellphone-repair', $played['programme']['code']);
    }

    public function test_hq_has_the_same_gallery_and_learners_do_not(): void
    {
        [, $hq] = $this->person(null, 'scenario_designer', ['email' => 'lwazi@mayuraconsultancy.com']);
        $this->getJson($this->url('/platform/simulators', self::HQ), $this->bearer($hq))->assertOk()->assertJsonCount(13, 'data');
        [, $learner] = $this->fresh()->person($this->ubuntu, 'learner');
        $this->fresh()->getJson($this->url('/simulators'), $this->bearer($learner))->assertForbidden();
    }

    public function test_v1_an_expert_reports_at_a_step_asks_for_changes_and_validates_once_the_reports_are_resolved(): void
    {
        Storage::fake('local');
        [, $sme] = $this->person(null, 'sme_reviewer', ['email' => 'nomsa@muzhi.test', 'name' => 'Nomsa Dube']);
        [, $designer] = $this->fresh()->person(null, 'scenario_designer', ['email' => 'lwazi@mayuraconsultancy.com']);
        $sim = collect($this->fresh()->getJson($this->url('/platform/simulators', self::HQ), $this->bearer($sme))->assertOk()->json('data'))
            ->firstWhere('code', 'cellphone-repair')['simulators'][0];
        $this->assertSame(['status' => 'not_reviewed', 'by' => null, 'at' => null, 'open' => 0], $sim['review']);
        $base = $this->url("/platform/simulators/{$sim['id']}", self::HQ);
        $step = app(TenantContext::class)->runAs(null, fn () => Activity::query()->findOrFail($sim['id'])->content['steps'][1]['id'], platform: true);

        // A report at a step, with a picture of the view; a step that isn't there, or a fake picture, is refused.
        $jpeg = 'data:image/jpeg;base64,'.base64_encode("\xFF\xD8\xFF\xE0".str_repeat('x', 64));
        $this->fresh()->postJson("{$base}/reports", ['step' => 'nope', 'body' => 'Wrong order'], $this->bearer($sme))->assertUnprocessable();
        $this->fresh()->postJson("{$base}/reports", ['step' => $step, 'body' => 'Wrong order', 'shot' => 'data:image/jpeg;base64,'.base64_encode('<svg/>')], $this->bearer($sme))->assertUnprocessable();
        $report = $this->fresh()->postJson("{$base}/reports", ['step' => $step, 'body' => 'Check the battery before the screen.', 'shot' => $jpeg], $this->bearer($sme))
            ->assertCreated()->assertJsonPath('data.ref', "step:{$step}")->assertJsonPath('data.shot', true)->json('data');
        $this->fresh()->get($this->url("/platform/review-shots/{$report['id']}", self::HQ), $this->bearer($designer))->assertOk();
        $this->assertSame('in_review', $this->fresh()->getJson("{$base}/review", $this->bearer($sme))->assertOk()->json('data.status'));

        // Validating with an open report is refused; the expert asks for changes; only an expert can decide.
        $this->fresh()->postJson("{$base}/validate", [], $this->bearer($sme))->assertUnprocessable();
        $this->fresh()->postJson("{$base}/request-changes", [], $this->bearer($designer))->assertForbidden();
        $this->fresh()->postJson("{$base}/request-changes", ['note' => 'One step out of order.'], $this->bearer($sme))->assertOk()
            ->assertJsonPath('data.status', 'changes')->assertJsonPath('data.by', 'Nomsa Dube');

        // MCS fixes it and resolves the report; the expert validates: their name on the live simulator.
        $this->fresh()->patchJson($this->url("/platform/content-comments/{$report['id']}", self::HQ), ['resolved' => true], $this->bearer($designer))->assertOk();
        $this->fresh()->postJson("{$base}/validate", [], $this->bearer($sme))->assertOk()->assertJsonPath('data.status', 'validated')->assertJsonPath('data.open', 0);
        [, $admin] = $this->fresh()->person($this->ubuntu, 'tp_admin');
        $provider = collect($this->fresh()->getJson($this->url('/simulators'), $this->bearer($admin))->assertOk()->json('data'))->firstWhere('code', 'cellphone-repair')['simulators'][0];
        $this->assertSame('Nomsa Dube', $provider['reviewed_by']);
        $this->assertArrayNotHasKey('review', $provider); // providers see the sign-off, not HQ's review workings
        $this->assertAudited('simulators.validated');

        // A new report reopens it.
        $this->fresh()->postJson("{$base}/reports", ['body' => 'The ending is abrupt.'], $this->bearer($sme))->assertCreated();
        $this->assertSame('in_review', $this->fresh()->getJson("{$base}/review", $this->bearer($sme))->json('data.status'));
    }
}
