<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Learning\ScenarioContent;
use Database\Seeders\Content\CyberLogs;
use Database\Seeders\Content\TechnicalSupportBuild;
use Database\Seeders\Content\TechnicalSupportCli;
use Database\Seeders\Content\TechnicalSupportSafety;
use Database\Seeders\Content\TechnicalSupportShift;
use Database\Seeders\Content\TechnicalSupportWindows;
use Database\Seeders\Content\TechnopreneurNumbers;
use Tests\TestCase;

/**
 * P4-1: the stored log investigations are complete, each case is a variant with its own six steps, the answers stay
 * on the server, and a run with the engine's answers passes.
 */
final class SocJobsTest extends TestCase
{
    public function test_every_job_is_complete_and_scores_with_the_engines_answers(): void
    {
        $jobs = CyberLogs::scenarios();
        $this->assertCount(6, $jobs);
        foreach ($jobs as $job) {
            [$content, $problems] = ScenarioContent::clean($job['content']);
            $this->assertSame([], $problems, $job['code']);
            $this->assertMatchesRegularExpression('/^CYD-PM02-PA\d{4}$/', $content['outcome']);
            $this->assertCount(count($content['soc']['cases']), $content['variants']);
            $this->assertCount(6 * count($content['variants']), $content['steps']);

            $case = $content['soc']['cases'][0];
            $events = [];
            foreach (['ip', 'technique', 'first', 'detail', 'action'] as $target) {
                $events[] = ['step' => "c1{$this->sid($target)}", 'action' => 'type', 'value' => "{$target}=".$case['answers'][$target]];
            }
            $events[] = ['step' => 'c1why', 'action' => 'type', 'value' => 'why=Blocked it because the logs show the attack clearly.'];
            $this->assertTrue(ScenarioContent::score($content, $events, 'job', 'c1')['passed'], $job['code']);
            $this->assertFalse(ScenarioContent::score($content, $events, 'job', 'c2')['passed'], $job['code']); // another case's answers

            $learner = ScenarioContent::localise($content, 'en');
            $this->assertArrayNotHasKey('answers', $learner['soc']['cases'][0]);
            $this->assertSame(['id', 'attack', 'seed'], array_keys($learner['soc']['cases'][0]));
        }
    }

    public function test_a_case_without_the_engines_answers_is_refused(): void
    {
        [, $problems] = ScenarioContent::clean(['scene' => 'soc-logs', 'soc' => ['task' => ['title' => 'Find it.'], 'cases' => [['attack' => 'sqli', 'seed' => 3, 'answers' => ['ip' => '1.2.3.4']], ['attack' => 'virus', 'seed' => 1]]]]);
        $this->assertSame(['Case 1 needs an attack, a seed and the answers the log engine worked out.', 'Case 2 needs an attack, a seed and the answers the log engine worked out.', 'Add at least one case (an attack and its seed).'], $problems);
    }

    public function test_p4_2_every_business_job_is_complete_and_scores_with_the_engines_answers(): void
    {
        $jobs = TechnopreneurNumbers::scenarios();
        $this->assertCount(6, $jobs);
        foreach ($jobs as $job) {
            [$content, $problems] = ScenarioContent::clean($job['content']);
            $this->assertSame([], $problems, $job['code']);
            $this->assertMatchesRegularExpression('/^TPR-PM0[13]-PA\d{4}$/', $content['outcome']);
            $this->assertCount(7 * count($content['variants']), $content['steps']);
            $case = $content['biz']['cases'][1];
            $events = [];
            foreach (ScenarioContent::BIZ_STEPS as $target => [$sid]) {
                $events[] = ['step' => "c2{$sid}", 'action' => 'type', 'value' => "{$target}=".$case['answers'][$target]];
            }
            $events[] = ['step' => 'c2why', 'action' => 'type', 'value' => 'why=The numbers show the worst case clearly.'];
            $this->assertTrue(ScenarioContent::score($content, $events, 'job', 'c2')['passed'], $job['code']);
            $this->assertArrayNotHasKey('answers', ScenarioContent::localise($content, 'en')['biz']['cases'][0]);
        }
    }

    private function sid(string $target): string
    {
        return ['ip' => 'ip', 'technique' => 'tech', 'first' => 'first', 'detail' => 'det', 'action' => 'act'][$target];
    }

    public function test_u2_4a_every_network_job_is_complete_and_scores_with_the_engines_answers(): void
    {
        $jobs = TechnicalSupportCli::scenarios();
        $this->assertCount(6, $jobs);
        $this->assertSame(['easy', 'medium', 'medium', 'tough', 'tough', 'expert'], array_column($jobs, 'difficulty'));
        foreach ($jobs as $job) {
            [$content, $problems] = ScenarioContent::clean($job['content']);
            $this->assertSame([], $problems, $job['code']);
            $this->assertCount(5 * count($content['variants']), $content['steps']);
            $case = $content['net']['cases'][0];
            $events = [
                ['step' => 'c1fault', 'action' => 'type', 'value' => 'fault='.$case['answers']['fault']],
                ['step' => 'c1evidence', 'action' => 'type', 'value' => 'evidence='.$case['answers']['evidence'][0]],
                ['step' => 'c1fix', 'action' => 'type', 'value' => 'fix=fixed'],
                ['step' => 'c1test', 'action' => 'type', 'value' => 'test=ok'],
                ['step' => 'c1note', 'action' => 'type', 'value' => 'note=Renewed the address, pinged the file server and a website by name.'],
            ];
            $this->assertTrue(ScenarioContent::score($content, $events, 'job', 'c1')['passed'], $job['code']);
            $wrong = $events;
            $wrong[0]['value'] = 'fault=The printer is out of paper';
            $this->assertFalse(ScenarioContent::score($content, $wrong, 'job', 'c1')['passed'], $job['code']);
            $learner = ScenarioContent::localise($content, 'en');
            $this->assertSame(['id', 'fault', 'seed'], array_keys($learner['net']['cases'][0]));
        }
    }

    public function test_u2_4b_every_network_builder_job_is_complete_and_scores(): void
    {
        $jobs = TechnicalSupportBuild::scenarios();
        $this->assertCount(6, $jobs);
        foreach ($jobs as $job) {
            [$content, $problems] = ScenarioContent::clean($job['content']);
            $this->assertSame([], $problems, $job['code']);
            $this->assertCount(4 * count($content['variants']), $content['steps']);
            $case = $content['netbuild']['cases'][0];
            $first = $case['kind'] === 'build' ? ['connect' => 'wired', 'address' => 'ok'] : ['fault' => $case['answers']['fault'], 'fix' => 'fixed'];
            $events = [];
            foreach ($first + ['test' => 'ok', 'note' => 'Set up the network and kept the printer on a fixed address.'] as $target => $value) {
                $events[] = ['step' => "c1{$target}", 'action' => 'type', 'value' => "{$target}={$value}"];
            }
            $this->assertTrue(ScenarioContent::score($content, $events, 'job', 'c1')['passed'], $job['code']);
            $this->assertArrayNotHasKey('answers', ScenarioContent::localise($content, 'en')['netbuild']['cases'][0]);
        }
        [, $problems] = ScenarioContent::clean(['scene' => 'net-build', 'netbuild' => ['cases' => [['kind' => 'fix', 'level' => 3, 'seed' => 1, 'fault' => 'loop'], ['kind' => 'build', 'level' => 9, 'seed' => 1]]]]);
        $this->assertCount(3, $problems);
    }

    public function test_u2_4c_every_windows_job_is_complete_and_scores_and_harm_fails_a_real_job(): void
    {
        $jobs = TechnicalSupportWindows::scenarios();
        $this->assertCount(7, $jobs);
        foreach ($jobs as $job) {
            [$content, $problems] = ScenarioContent::clean($job['content']);
            $this->assertSame([], $problems, $job['code']);
            $this->assertCount(5 * count($content['variants']), $content['steps']);
            $a = $content['win']['cases'][0]['answers'];
            $good = ['fault' => $a['fault'], 'evidence' => $a['evidence'][0], 'fix' => 'fixed', 'verify' => 'ok', 'note' => 'Started the service again and printed a test page.'];
            $events = [];
            foreach ($good as $target => $value) {
                $events[] = ['step' => "c1{$target}", 'action' => 'type', 'value' => "{$target}={$value}"];
            }
            $this->assertTrue(ScenarioContent::score($content, $events, 'job', 'c1')['passed'], $job['code']);
            // A dangerous move on the fix (ending a system process) fails a real job, even after the PC is fixed.
            $harm = $events;
            array_splice($harm, 2, 0, [['step' => 'c1fix', 'action' => 'type', 'value' => 'fix=harm:ended csrss.exe']]);
            $this->assertFalse(ScenarioContent::score($content, $harm, 'job', 'c1')['passed'], $job['code']);
            $this->assertSame(['id', 'fault', 'seed'], array_keys(ScenarioContent::localise($content, 'en')['win']['cases'][0]));
        }
        [, $problems] = ScenarioContent::clean(['scene' => 'win-desk', 'win' => ['cases' => [['fault' => 'virus', 'seed' => 1], ['fault' => 'disk', 'seed' => 2, 'answers' => ['fault' => 'x', 'evidence' => ['Regedit']]]]]]);
        $this->assertCount(3, $problems);
    }

    public function test_u2_4d_every_help_desk_shift_is_complete_and_scores(): void
    {
        $jobs = TechnicalSupportShift::scenarios();
        $this->assertCount(4, $jobs);
        foreach ($jobs as $job) {
            [$content, $problems] = ScenarioContent::clean($job['content']);
            $this->assertSame([], $problems, $job['code']);
            $a = $content['shift']['cases'][0]['answers'];
            $n = count($a['priorities']);
            $this->assertSame($content['shift']['cases'][0]['level'] + 2, $n);
            $events = [];
            foreach ($a['priorities'] as $k => $p) {
                $events[] = ['step' => 'c1prio'.($k + 1), 'action' => 'type', 'value' => 'prio'.($k + 1)."={$p}"];
            }
            $events[] = ['step' => 'c1first', 'action' => 'type', 'value' => "first={$a['order'][0]}"];
            for ($k = 1; $k <= $n; $k++) {
                $events[] = ['step' => "c1fix{$k}", 'action' => 'type', 'value' => "fix{$k}=fixed"];
            }
            $events[] = ['step' => 'c1handover', 'action' => 'type', 'value' => 'handover=All fixed; nothing open for the next shift.'];
            $this->assertTrue(ScenarioContent::score($content, $events, 'job', 'c1')['passed'], $job['code']);
            $this->assertSame(['id', 'level', 'seed'], array_keys(ScenarioContent::localise($content, 'en')['shift']['cases'][0]));
        }
        [, $problems] = ScenarioContent::clean(['scene' => 'helpdesk-shift', 'shift' => ['cases' => [['level' => 2, 'seed' => 1, 'answers' => ['priorities' => ['P1'], 'order' => ['T-1040']]]]]]);
        $this->assertCount(2, $problems);
    }

    public function test_u2_4e_every_safety_walk_is_complete_and_a_dangerous_choice_fails_a_real_job(): void
    {
        $jobs = TechnicalSupportSafety::scenarios();
        $this->assertCount(4, $jobs);
        foreach ($jobs as $job) {
            [$content, $problems] = ScenarioContent::clean($job['content']);
            $this->assertSame([], $problems, $job['code']);
            $this->assertCount(4 * count($content['variants']), $content['steps']);
            $events = [];
            foreach (['spot' => 'found', 'act' => 'safe', 'maint' => 'done', 'log' => 'Tagged out the frayed cable and cleaned the PC.'] as $target => $value) {
                $events[] = ['step' => "c1{$target}", 'action' => 'type', 'value' => "{$target}={$value}"];
            }
            $this->assertTrue(ScenarioContent::score($content, $events, 'job', 'c1')['passed'], $job['code']);
            $harm = $events;
            array_splice($harm, 1, 0, [['step' => 'c1act', 'action' => 'type', 'value' => 'act=harm:battery']]);
            $this->assertFalse(ScenarioContent::score($content, $harm, 'job', 'c1')['passed'], $job['code']);
        }
        [, $problems] = ScenarioContent::clean(['scene' => 'safety-walk', 'safety' => ['cases' => [['level' => 7, 'seed' => 1]]]]);
        $this->assertCount(2, $problems);
    }
}
