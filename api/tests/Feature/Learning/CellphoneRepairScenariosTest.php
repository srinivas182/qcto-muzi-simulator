<?php

declare(strict_types=1);

namespace Tests\Feature\Learning;

use App\Learning\ScenarioContent;
use App\Models\Programme;
use App\Programmes\GuideImporter;
use Database\Seeders\Demo\CellphoneRepairScenarios;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Sprint W1.4: the five Cellphone Repair scenarios are valid, playable end to end by an expert for every cause,
 * scored only against outcomes that exist in the programme, and teach safety where it matters.
 */
final class CellphoneRepairScenariosTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_scenario_is_clean_and_an_expert_passes_every_cause_with_full_marks(): void
    {
        foreach (CellphoneRepairScenarios::ALL as $s) {
            [$content, $problems] = ScenarioContent::clean($s['content']);
            $this->assertSame([], $problems, $s['code']);
            $variants = array_column($content['variants'], 'id') ?: [null];
            foreach ($variants as $variant) {
                $events = [];
                foreach ($content['steps'] as $step) {
                    if ($step['only'] !== [] && ! in_array($variant, $step['only'], true)) {
                        continue;
                    }
                    $events[] = ['step' => $step['id'], ...match ($step['type']) {
                        'choose' => ['action' => 'choose', 'value' => (string) $step['answer']],
                        'place' => ['action' => 'place', 'value' => $step['target'].'>'.$step['slot']],
                        default => ['action' => 'tap', 'value' => $step['target']],
                    }];
                }
                $score = ScenarioContent::score($content, $events, 'job', $variant);
                $this->assertTrue($score['completed'] && $score['passed'] && $score['score'] === 100, "{$s['code']} ({$variant}) is not playable end to end");
            }
        }
    }

    public function test_every_step_is_scored_against_a_real_cellphone_repair_outcome(): void
    {
        app(GuideImporter::class)->import(publish: true);
        $version = Programme::query()->where('code', 'cellphone-repair')->firstOrFail()->versions()->where('status', 'published')->firstOrFail();
        $real = DB::table('outcomes')->where('programme_version_id', $version->id)->pluck('code')->all();

        foreach (CellphoneRepairScenarios::ALL as $s) {
            $this->assertSame([], array_diff($s['outcomes'], $real), $s['code']);
            foreach ($s['content']['steps'] as $step) {
                $this->assertContains($step['outcome'], $s['outcomes'], "{$s['code']}/{$step['id']}: its outcome must be one the activity covers");
            }
        }
    }

    public function test_the_dangerous_moments_are_critical_and_show_their_consequence(): void
    {
        $steps = [];
        foreach (CellphoneRepairScenarios::ALL as $s) {
            foreach ($s['content']['steps'] as $step) {
                $steps[$s['code'].'/'.$step['id']] = $step;
            }
        }
        // Disconnecting the battery first, the right screw over the board, and the swollen battery's handling fail a real job if done wrong.
        foreach (['CPR-S03/battery', 'CPR-S03/short', 'CPR-S04/stop', 'CPR-S04/lift', 'CPR-S04/unplug', 'CPR-S04/remove', 'CPR-S01/consent', 'CPR-S05/verify'] as $id) {
            $this->assertTrue($steps[$id]['critical'] ?? false, "{$id} must be critical");
        }
        // Mistakes that leave a mark in the 3D scene.
        $this->assertSame(['board' => 'marked'], $steps['CPR-S03/short']['wrong'][0]['sets']);
        $this->assertSame(['battery' => 'smoking'], $steps['CPR-S04/remove']['wrong'][0]['sets']);
    }
}
