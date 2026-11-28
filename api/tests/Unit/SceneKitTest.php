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
        $this->assertSame(['drone-bench', 'laptop-bench', 'pc-bench', 'phone-bench', 'robot-cell'], (function (array $k) {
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
}
