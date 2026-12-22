<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Learning\PlainWords;
use App\Learning\ScenarioContent;
use Tests\TestCase;

/** SL-2: every simulator is readable for an early school leaver, and its actions fit the screen. */
final class PlainWordsTest extends TestCase
{
    public function test_a_long_sentence_and_a_bench_action_on_a_screen_are_problems(): void
    {
        [$scenario] = ScenarioContent::clean(['scene' => 'helpdesk-desk', 'pass_mark' => 70, 'job' => null, 'variants' => [], 'steps' => [
            ['id' => 'ping', 'type' => 'type', 'target' => 'term', 'answers' => ['ping 10.20.4.1'], 'prompt' => 'Test the branch network.', 'why' => 'If the router answers, the branch network works.'],
            ['id' => 'long', 'type' => 'tap', 'target' => 'prio-high', 'prompt' => 'In the command prompt, test whether a branch PC reaches its gateway so that you can decide whether the fault is in the branch or beyond it.'],
            ['id' => 'note', 'type' => 'place', 'target' => 'ticket-note', 'slot' => 'ticket-102', 'prompt' => 'Pick up the work note.'],
        ]]);
        $problems = PlainWords::problems($scenario);
        $this->assertCount(2, $problems);
        $this->assertStringContainsString('Step "long": the instruction has a sentence of 27 words', $problems[0]);
        $this->assertStringContainsString('Step "note": picking up and putting down only works on the 3D bench', $problems[1]);
        $this->assertSame(6, PlainWords::longest('Short one. Then these are six words here.'));
    }

    public function test_an_ai_draft_is_made_to_fit_the_screen(): void
    {
        $steps = PlainWords::fitScreen('helpdesk-desk', [
            ['id' => 'note', 'type' => 'place', 'target' => 'ticket-note', 'slot' => 'ticket-102', 'prompt' => 'Write the work note.'],
            ['id' => 'esc', 'type' => 'place', 'target' => 'ticket-102', 'slot' => 'ticket-escalate', 'prompt' => 'Escalate it.'],
            ['id' => 'prio', 'type' => 'tap', 'target' => 'prio-high', 'prompt' => 'Set the priority.'],
        ]);
        $this->assertSame(['type' => 'type', 'target' => 'ticket-note', 'answers' => ['*'], 'id' => 'note', 'prompt' => 'Write the work note.'], $steps[0]);
        $this->assertSame(['type' => 'tap', 'id' => 'esc', 'target' => 'ticket-102', 'prompt' => 'Escalate it.'], $steps[1]);
        $this->assertSame('tap', $steps[2]['type']);
        // On the 3D bench, moving parts is the job: nothing changes.
        $bench = [['id' => 'fit', 'type' => 'place', 'target' => 'ram-new', 'slot' => 'slot-a1', 'prompt' => 'Fit the RAM.']];
        $this->assertSame($bench, PlainWords::fitScreen('pc-bench', $bench));
    }

    public function test_every_ai_prompt_that_writes_for_learners_asks_for_plain_words(): void
    {
        foreach (['app/Learning/ScenarioStudio.php' => 4, 'app/Learning/LessonStudio.php' => 1, 'app/Programmes/ProgrammeBuild.php' => 1] as $file => $n) {
            $this->assertGreaterThanOrEqual($n, substr_count((string) file_get_contents(base_path($file)), 'PlainWords::AI_RULES'), $file);
        }
    }
}
