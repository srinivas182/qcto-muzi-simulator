<?php

declare(strict_types=1);

namespace Tests\Feature\Learning;

use App\Learning\ScenarioContent;
use App\Models\Programme;
use App\Programmes\GuideImporter;
use Database\Seeders\Demo\Simulators;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Sprint C1: every programme's demo simulators are valid, playable end to end by an expert for every cause with
 * full marks, scored only against outcomes that exist in their programme, and make the dangerous moments critical.
 */
final class DemoSimulatorsTest extends TestCase
{
    use RefreshDatabase;

    /** The moments that must fail a real job if done wrong, per programme. */
    private const CRITICAL = [
        'systems-support' => ['SS-S01/backup', 'SS-S01/pull', 'SS-S02/priority'],
        'data-analytics' => ['DA-S01/blank', 'DA-S01/share'],
        'systems-development' => ['SD-S02/secret', 'SD-S02/inject'],
        'cybersecurity-defender' => ['CYD-S01/isolate', 'CYD-S02/contain'],
        'business-process-outsourcing' => ['BPO-S01/verdob', 'BPO-S01/veraddr'],
        'end-user-computing-intermediate' => ['EUC-I-S01/phish', 'EUC-I-S01/share', 'EUC-I-S02/request'],
        'end-user-computing-advanced' => ['EUC-A-S01/share'],
        'drone-piloting-repairs' => ['DRN-S01/puffy', 'DRN-S01/chip'],
        'robotics' => ['ROB-S01/isolate', 'ROB-S01/lock', 'ROB-S01/test', 'ROB-S01/unlock', 'ROB-S02/safe'],
        'laptop-pc-repair' => ['LPR-S01/unplug', 'LPR-S01/battery', 'LPR-S02/copy', 'LPR-S02/battery', 'LPR-S03/poweroff'],
    ];

    public function test_every_scenario_is_clean_and_an_expert_scores_100_on_every_cause(): void
    {
        foreach (Simulators::all() as $programme => $set) {
            $this->assertNotEmpty($set['scenarios'], $programme);
            foreach ($set['scenarios'] as $s) {
                [$content, $problems] = ScenarioContent::clean($s['content']);
                $this->assertSame([], $problems, $s['code']);
                // Step ids must survive cleaning (4–12 letters or digits), or they would change on every seed.
                $this->assertSame(array_column($s['content']['steps'], 'id'), array_column($content['steps'], 'id'), "{$s['code']}: step ids");
                foreach (array_column($content['variants'], 'id') ?: [null] as $variant) {
                    $events = [];
                    foreach ($content['steps'] as $step) {
                        if ($step['only'] !== [] && ! in_array($variant, $step['only'], true)) {
                            continue;
                        }
                        $events[] = ['step' => $step['id'], ...match ($step['type']) {
                            'choose' => ['action' => 'choose', 'value' => (string) $step['answer']],
                            'place' => ['action' => 'place', 'value' => $step['target'].'>'.$step['slot']],
                            'type' => ['action' => 'type', 'value' => $step['target'].'='.$step['answers'][0]],
                            default => ['action' => 'tap', 'value' => $step['target']],
                        }];
                    }
                    $score = ScenarioContent::score($content, $events, 'job', $variant);
                    $this->assertTrue($score['completed'] && $score['passed'] && $score['score'] === 100, "{$s['code']} ({$variant}) is not playable end to end");
                }
            }
        }
    }

    public function test_every_step_is_scored_against_a_real_outcome_of_its_programme(): void
    {
        app(GuideImporter::class)->import(publish: true);
        foreach (Simulators::all() as $programme => $set) {
            $version = Programme::query()->where('code', $programme)->firstOrFail()->versions()->where('status', 'published')->firstOrFail();
            $real = DB::table('outcomes')->where('programme_version_id', $version->id)->pluck('code')->all();
            $codes = [];
            foreach ($set['scenarios'] as $s) {
                $codes[] = $s['code'];
                $this->assertSame([], array_diff($s['outcomes'], $real), $s['code']);
                foreach ($s['content']['steps'] as $step) {
                    $this->assertContains($step['outcome'], $s['outcomes'], "{$s['code']}/{$step['id']}: its outcome must be one the activity covers");
                }
            }
            foreach ($set['tasks'] as [, , $scenario]) {
                $this->assertContains($scenario, $codes, "{$programme}: a practical task must point at one of its scenarios");
            }
        }
    }

    public function test_every_programme_has_a_hands_on_simulator_and_a_conversation(): void
    {
        app(GuideImporter::class)->import(publish: true);
        $kits = ScenarioContent::sceneKits();
        $codes = Programme::query()->pluck('code')->all();
        foreach ($codes as $code) {
            if ($code === 'technical-support') {
                continue; // its demo content lives in DemoSeeder (Sprint 4)
            }
            $set = Simulators::all()[$code] ?? null;
            $this->assertNotNull($set, "{$code} has no demo simulators");
            $used = array_map(fn ($s) => $kits[$s['content']['scene']] ?? 'bench', $set['scenarios']);
            $this->assertNotEmpty(array_diff($used, ['talk']), "{$code}: needs a hands-on simulator");
            $this->assertContains('talk', $used, "{$code}: needs a conversation");
        }
    }

    public function test_the_dangerous_moments_are_critical(): void
    {
        $steps = [];
        foreach (Simulators::all() as $set) {
            foreach ($set['scenarios'] as $s) {
                foreach ($s['content']['steps'] as $step) {
                    $steps[$s['code'].'/'.$step['id']] = $step;
                }
            }
        }
        foreach (self::CRITICAL as $programme => $ids) {
            foreach ($ids as $id) {
                $this->assertTrue($steps[$id]['critical'] ?? false, "{$programme}: {$id} must be critical");
            }
        }
    }
}
