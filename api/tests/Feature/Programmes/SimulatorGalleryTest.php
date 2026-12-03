<?php

declare(strict_types=1);

namespace Tests\Feature\Programmes;

use App\Learning\ActivityCatalogue;
use App\Learning\ScenarioContent;
use App\Models\ProgrammeVersion;
use App\Programmes\GuideImporter;
use App\Tenancy\TenantContext;
use Database\Seeders\Demo\CellphoneRepairScenarios;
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
}
