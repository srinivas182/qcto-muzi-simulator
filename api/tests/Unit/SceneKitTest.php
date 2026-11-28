<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Learning\ScenarioContent;
use Tests\TestCase;

/** Sprint 6.1: the server knows every kit scene, and scenarios on the new scenes are accepted and scored. */
final class SceneKitTest extends TestCase
{
    public function test_the_server_knows_all_kit_scenes_and_their_objects(): void
    {
        $scenes = ScenarioContent::scenes();
        $this->assertSame(['agent-desk', 'drone-bench', 'helpdesk-desk', 'laptop-bench', 'office-desk', 'pc-bench', 'phone-bench', 'robot-cell', 'soc-desk'], (function (array $k) {
            sort($k);

            return $k;
        })(array_keys($scenes)));
        $this->assertContains('padlock', $scenes['robot-cell']);
        $this->assertContains('battery-plug', $scenes['phone-bench']);
    }

    public function test_a_lock_out_tag_out_run_in_the_robot_cell_is_accepted_and_scored(): void
    {
        [$content, $problems] = ScenarioContent::clean([
            'scene' => 'robot-cell', 'pass_mark' => 70, 'steps' => [
                ['id' => 'stop', 'type' => 'tap', 'target' => 'estop', 'critical' => true, 'prompt' => 'Stop the robot.', 'sets' => ['estop' => 'pressed', 'arm' => 'stopped', 'lamp' => 'red']],
                ['id' => 'isolate', 'type' => 'tap', 'target' => 'isolator', 'critical' => true, 'prompt' => 'Isolate the power.', 'sets' => ['isolator' => 'off']],
                ['id' => 'lock', 'type' => 'place', 'target' => 'padlock', 'slot' => 'isolator', 'critical' => true, 'prompt' => 'Lock it out.', 'sets' => ['padlock' => 'on']],
                ['id' => 'tagout', 'type' => 'place', 'target' => 'tag', 'slot' => 'isolator', 'prompt' => 'Tag it.', 'sets' => ['tag' => 'on']],
                ['id' => 'nope', 'type' => 'tap', 'target' => 'not-a-thing', 'prompt' => 'Bad step.'],
            ],
        ]);
        $this->assertContains('Step 5: choose the object to touch.', $problems); // not an object of this scene
        array_pop($content['steps']);
        $score = ScenarioContent::score($content, [
            ['step' => 'stop', 'action' => 'tap', 'value' => 'estop', 't' => 2],
            ['step' => 'isolate', 'action' => 'tap', 'value' => 'guard-door', 't' => 5], // opening the guard before isolating: a critical mistake
            ['step' => 'isolate', 'action' => 'tap', 'value' => 'isolator', 't' => 7],
            ['step' => 'lock', 'action' => 'place', 'value' => 'padlock>isolator', 't' => 12],
            ['step' => 'tagout', 'action' => 'place', 'value' => 'tag>isolator', 't' => 15],
        ], 'job');
        $this->assertTrue($score['completed']);
        $this->assertTrue($score['critical']);
        $this->assertFalse($score['passed']); // in a real job, a critical mistake fails the run
    }

    public function test_typing_steps_on_desktop_scenes_are_checked_without_case_or_spaces(): void
    {
        $this->assertSame('desk', ScenarioContent::sceneKits()['soc-desk']);
        [$content, $problems] = ScenarioContent::clean(['scene' => 'helpdesk-desk', 'steps' => [
            ['id' => 'renew', 'type' => 'type', 'target' => 'term', 'prompt' => 'Get a new address.', 'answers' => ['ipconfig /renew', '  ', 'ipconfig /renew']],
            ['id' => 'empty', 'type' => 'type', 'target' => 'term', 'prompt' => 'No answers.', 'answers' => []],
        ]]);
        $this->assertSame(['ipconfig /renew'], $content['steps'][0]['answers']);
        $this->assertContains('Step 2: give at least one accepted answer.', $problems);
        [, $bench] = ScenarioContent::clean(['scene' => 'pc-bench', 'steps' => [['id' => 'typed', 'type' => 'type', 'target' => 'monitor', 'prompt' => 'x', 'answers' => ['a']]]]);
        $this->assertContains('Step 1: typing steps are for desktop scenes.', $bench);

        $step = $content['steps'][0];
        $this->assertTrue(ScenarioContent::isRight($step, 'type', 'term=  IPCONFIG   /Renew '));
        $this->assertFalse(ScenarioContent::isRight($step, 'type', 'term=ipconfig/renew')); // spaces separate commands
        $this->assertFalse(ScenarioContent::isRight($step, 'type', 'ticket-note=ipconfig /renew')); // right words, wrong place
        $formula = ['type' => 'type', 'target' => 'cell-b6', 'answers' => ['=SUM(B2:B5)']];
        $this->assertTrue(ScenarioContent::isRight($formula, 'type', 'cell-b6= = sum( b2 : b5 )'));
        $this->assertFalse(ScenarioContent::isRight($formula, 'type', 'cell-b6=124000')); // the number alone is not a formula
    }
}
