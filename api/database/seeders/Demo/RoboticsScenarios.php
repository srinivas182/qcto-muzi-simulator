<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

/**
 * Robotics (Sprint C1.4): lock-out/tag-out and a repair in a live pick-and-place cell, and reporting a near miss.
 * Written by Mayura Consultancy Services from the programme's duty areas (ROB-1 to ROB-7) and common industrial
 * practice (lock-out/tag-out, reduced-speed testing after maintenance).
 *
 * Published for the demo with NO expert review on record: they wait for Muzi's Robotics subject expert.
 */
final class RoboticsScenarios
{
    /** @var list<array{code: string, title: string, summary: string, minutes: int, weight: int, outcomes: list<string>, content: array<string, mixed>}> */
    public const ALL = [
        [
            'code' => 'ROB-S01', 'title' => 'The robot keeps dropping parts', 'minutes' => 12, 'weight' => 2, 'outcomes' => ['ROB-1.1', 'ROB-1.2', 'ROB-1.4', 'ROB-2.4', 'ROB-3.1', 'ROB-4.2', 'ROB-5.3', 'ROB-5.4'],
            'summary' => 'Lock out and tag out a running cell, prove it dead, fix the cause (worn fingers or a knocked sensor), test at reduced speed and hand it back.',
            'content' => ['scene' => 'robot-cell', 'pass_mark' => 70,
                'job' => ['minutes' => 12, 'customer' => 'The cell on line 2 keeps dropping parts. The operator says the HMI shows “part not gripped” every few minutes.'],
                'variants' => [['id' => 'fingers', 'label' => 'Worn gripper fingers', 'start' => []], ['id' => 'sensor', 'label' => 'Part sensor knocked out of line', 'start' => ['sensor' => 'misaligned', 'gripper' => 'new']]],
                'steps' => [
                    ['id' => 'look', 'type' => 'choose', 'prompt' => 'Before you go near the cell, watch it from outside the fence for a minute. What do you look for?', 'answer' => 0, 'outcome' => 'ROB-5.3',
                        'options' => ['When the drop happens: during the grip, the lift or the move, and what the sensor and fingers are doing.', 'Nothing: open the guard and look closely.', 'Restart the robot to clear the fault.'],
                        'hints' => ['Learn as much as you can while it runs, from a safe place.'], 'why' => 'Watching first tells you where to look once it is locked out, and keeps you outside the fence.',
                        'wrong' => [['on' => 'option:1', 'effect' => 'beep', 'message' => 'Never enter a running cell. Opening the guard stops it and you lose what you came to see.'], ['on' => 'option:2', 'effect' => 'none', 'message' => 'Clearing the fault does not fix the cause. It will drop parts again.']]],
                    ['id' => 'glasses', 'type' => 'tap', 'target' => 'ppe', 'prompt' => 'Put on your safety glasses.', 'sets' => ['ppe' => 'on'], 'outcome' => 'ROB-1.4',
                        'hints' => ['On the work table.'], 'why' => 'Springs, fingers and fixings can fly when you work on a gripper.'],
                    ['id' => 'stop', 'type' => 'tap', 'target' => 'estop', 'prompt' => 'Stop the robot.', 'sets' => ['estop' => 'pressed', 'arm' => 'stopped', 'lamp' => 'red'], 'outcome' => 'ROB-1.1',
                        'hints' => ['The red mushroom button on the control cabinet.'], 'why' => 'Stop the motion first, then isolate the energy.',
                        'wrong' => [['on' => 'guard-door', 'effect' => 'beep', 'message' => 'The robot is still running. Stop it, then lock it out, before you open the guard.']]],
                    ['id' => 'isolate', 'type' => 'tap', 'target' => 'isolator', 'critical' => true, 'prompt' => 'Switch off the main isolator.', 'sets' => ['isolator' => 'off'], 'outcome' => 'ROB-1.1',
                        'hints' => ['The red handle on the yellow plate.'], 'why' => 'A stopped robot can still move: the program can restart it, or someone can. The isolator cuts the power.',
                        'wrong' => [['on' => 'guard-door', 'effect' => 'spark', 'message' => 'The cell still has power. Isolate it before anyone goes inside.']]],
                    ['id' => 'lock', 'type' => 'place', 'target' => 'padlock', 'slot' => 'isolator', 'critical' => true, 'prompt' => 'Lock the isolator off with your own padlock.', 'sets' => ['padlock' => 'on'], 'outcome' => 'ROB-1.1',
                        'hints' => ['Your red padlock on the table, then the isolator.'], 'why' => 'Your lock, your key: nobody can switch it on while you are inside.',
                        'wrong' => [['on' => 'guard-door', 'effect' => 'beep', 'message' => 'Not locked: anyone could switch the isolator back on while you are inside.']]],
                    ['id' => 'tagit', 'type' => 'place', 'target' => 'tag', 'slot' => 'isolator', 'prompt' => 'Hang your danger tag: your name, the date and why.', 'sets' => ['tag' => 'on'], 'outcome' => 'ROB-1.1',
                        'hints' => ['The red tag on the table, then the isolator.'], 'why' => 'The tag tells everyone who is working, so nobody cuts your lock thinking it was left behind.'],
                    ['id' => 'tryit', 'type' => 'tap', 'target' => 'pendant', 'prompt' => 'Prove it is dead: try to start it from the pendant.', 'sets' => ['pendant' => 'tried'], 'outcome' => 'ROB-1.1',
                        'hints' => ['The teach pendant on the table.'], 'why' => 'Lock-out is only proven once you have tried to start it and nothing happens.'],
                    ['id' => 'test', 'type' => 'tap', 'target' => 'tester', 'critical' => true, 'prompt' => 'Test for voltage at the cabinet terminals.', 'sets' => ['tester' => 'dead'], 'outcome' => 'ROB-2.4',
                        'hints' => ['The yellow voltage tester.'], 'why' => 'Test before you touch: another supply or stored energy can still be live.'],
                    ['id' => 'enter', 'type' => 'tap', 'target' => 'guard-door', 'prompt' => 'Open the guard door and go in.', 'sets' => ['guard-door' => 'open'], 'outcome' => 'ROB-1.2',
                        'hints' => ['The door at the front right of the fence.'], 'why' => 'Only now, with the cell locked out and proven dead.'],
                    ['id' => 'fingers', 'type' => 'place', 'target' => 'gripper-new', 'slot' => 'gripper', 'only' => ['fingers'], 'prompt' => 'The fingers are worn smooth. Fit the new gripper fingers.', 'sets' => ['gripper-new' => 'in', 'gripper' => 'new'], 'outcome' => 'ROB-5.3',
                        'hints' => ['The new fingers on the table, then the gripper on the robot.'], 'why' => 'Worn pads lose their grip on parts. Replace both fingers together, so they close evenly.'],
                    ['id' => 'torque', 'type' => 'choose', 'only' => ['fingers'], 'prompt' => 'How do you tighten the finger screws?', 'answer' => 0, 'outcome' => 'ROB-5.3',
                        'options' => ['With a torque wrench, to the value in the gripper manual, then check both fingers close square.', 'As tight as you can.', 'Finger-tight: they are only small screws.'],
                        'hints' => ['There is a number in the manual.'], 'why' => 'Too tight strips the threads, too loose and a finger flies off at speed.',
                        'wrong' => [['on' => '*', 'effect' => 'none', 'message' => 'Use the torque in the manual: guessing strips threads or lets a finger work loose.']]],
                    ['id' => 'align', 'type' => 'tap', 'target' => 'sensor', 'only' => ['sensor'], 'prompt' => 'The fingers are fine, but the part sensor’s bracket was knocked. Line it up with the pick point and tighten it.', 'sets' => ['sensor' => 'ok'], 'outcome' => 'ROB-3.1',
                        'hints' => ['The blue sensor on its bracket by the conveyor.'], 'why' => 'The robot grips when the sensor sees a part. Aimed wrong, it grips too early or too late.'],
                    ['id' => 'check', 'type' => 'choose', 'only' => ['sensor'], 'prompt' => 'How do you check the sensor is right before you leave the cell?', 'answer' => 0, 'outcome' => 'ROB-3.1',
                        'options' => ['Hold a part at the pick point and watch the sensor’s light come on, then take it away and watch it go off.', 'Trust that it looks straight.', 'Bend the bracket until it feels right.'],
                        'hints' => ['Use a real part.'], 'why' => 'The sensor’s own light shows it sees the part exactly where the robot picks it.',
                        'wrong' => [['on' => '*', 'effect' => 'none', 'message' => 'Check it with a real part and the sensor light.']]],
                    ['id' => 'leave', 'type' => 'tap', 'target' => 'guard-door', 'prompt' => 'Take your tools, check nobody is inside, and close the guard.', 'sets' => ['guard-door' => 'closed'], 'outcome' => 'ROB-1.2',
                        'hints' => ['The guard door.'], 'why' => 'Count your tools out and in: a spanner left in the cell becomes a missile.'],
                    ['id' => 'unlock', 'type' => 'tap', 'target' => 'padlock', 'critical' => true, 'prompt' => 'Remove your tag and your lock.', 'sets' => ['padlock' => 'bench', 'tag' => 'bench'], 'outcome' => 'ROB-1.1',
                        'hints' => ['Your padlock on the isolator.'], 'why' => 'Only the person who put the lock on takes it off, once everyone is out and the guard is closed.',
                        'wrong' => [['on' => 'isolator', 'effect' => 'none', 'message' => 'Your lock is still on it: remove your tag and lock first.']]],
                    ['id' => 'power', 'type' => 'tap', 'target' => 'isolator', 'prompt' => 'Switch the isolator back on and reset the emergency stop.', 'sets' => ['isolator' => 'on', 'estop' => 'released', 'lamp' => 'amber'], 'outcome' => 'ROB-1.1',
                        'hints' => ['The red handle.'], 'why' => 'Power back on with the guard closed and everyone outside.'],
                    ['id' => 'slow', 'type' => 'tap', 'target' => 'pendant', 'prompt' => 'Run the program at reduced speed in manual mode and watch several picks.', 'sets' => ['pendant' => 'manual', 'arm' => 'slow'], 'outcome' => 'ROB-4.2',
                        'hints' => ['The teach pendant.'], 'why' => 'Slow first: if something is wrong, you see it before it is dangerous.'],
                    ['id' => 'auto', 'type' => 'tap', 'target' => 'pendant', 'prompt' => 'All good: switch to automatic and hand the cell back to the operator.', 'sets' => ['pendant' => 'auto', 'arm' => 'running', 'lamp' => 'green'], 'outcome' => 'ROB-5.3',
                        'hints' => ['The pendant again.'], 'why' => 'Hand back with the operator watching the first cycles at full speed.'],
                    ['id' => 'logit', 'type' => 'tap', 'target' => 'logbook', 'prompt' => 'Write it up in the fault and repair log.', 'sets' => ['logbook' => 'written'], 'outcome' => 'ROB-5.4',
                        'hints' => ['The blue logbook on the table.'], 'why' => 'The fault, the cause, the parts and the test: the next technician will thank you.'],
                ]],
        ],
        [
            'code' => 'ROB-S02', 'title' => 'Reporting a near miss', 'minutes' => 6, 'weight' => 1, 'outcomes' => ['ROB-1.2', 'ROB-1.3', 'ROB-7.1', 'ROB-7.2'],
            'summary' => 'You saw an operator reach into a cell with the door switch taped over. Make it safe and report it to your supervisor the right way.',
            'content' => ['scene' => 'phone-call', 'voice' => 'female', 'pass_mark' => 70, 'variants' => [],
                'job' => ['minutes' => 6, 'customer' => 'You saw an operator reach into the line 3 cell to free a jammed part. The guard door switch had been taped over. Nobody was hurt. You phone your supervisor, Nomvula.'],
                'steps' => [
                    ['id' => 'greet', 'type' => 'choose', 'moment' => 'greet', 'line' => 'Hi, Nomvula speaking.', 'prompt' => 'Start the call.', 'answer' => 0, 'outcome' => 'ROB-7.2',
                        'options' => ['Hi Nomvula, it’s about a safety near miss on line 3. Do you have a minute now?', 'Hi, nothing serious, just a small thing.', 'Someone on line 3 is going to get you in trouble.'],
                        'why' => 'Say up front that it is about safety, so it gets the attention it needs.', 'hints' => ['Make it clear this is a safety matter.'],
                        'wrong' => [['on' => 'option:1', 'effect' => 'none', 'message' => 'A taped-over interlock is serious. Don’t play it down.'], ['on' => 'option:2', 'effect' => 'customer', 'message' => 'Near misses are about fixing the danger, not getting people into trouble.']]],
                    ['id' => 'safe', 'type' => 'choose', 'moment' => 'comply', 'critical' => true, 'line' => 'Go on. Is the cell running now?', 'prompt' => 'What have you already done?', 'answer' => 0, 'outcome' => 'ROB-1.2',
                        'options' => ['I stopped the cell, locked it out and tagged it. The tape is still on the switch so it can be seen.', 'Nothing, I came straight to the phone.', 'I took the tape off and restarted it.'],
                        'why' => 'Make it safe first, and leave the evidence for the investigation.', 'hints' => ['Safe first, evidence kept.'],
                        'wrong' => [['on' => 'option:1', 'effect' => 'beep', 'message' => 'The cell is still running with its interlock defeated. Someone could be hurt while you are on the phone.'], ['on' => 'option:2', 'effect' => 'none', 'message' => 'Restarting hides the evidence and nobody checks why it was taped.']]],
                    ['id' => 'facts', 'type' => 'choose', 'moment' => 'verify', 'line' => 'Good. What exactly did you see?', 'prompt' => 'Report the facts.', 'answer' => 0, 'outcome' => 'ROB-7.2',
                        'options' => ['At 10:40 the operator reached into the cell to free a jammed part. The door switch was taped over, so the robot did not stop.', 'The operator was being stupid.', 'I think it happens all the time.'],
                        'why' => 'Time, place, what happened and why it was dangerous: facts, not blame.', 'hints' => ['When, where, what, and what made it dangerous.'],
                        'wrong' => [['on' => '*', 'effect' => 'none', 'message' => 'Stick to what you saw: facts help the investigation; blame and guesses don’t.']]],
                    ['id' => 'cause', 'type' => 'choose', 'moment' => 'empathise', 'line' => 'Why would anyone tape the switch?', 'prompt' => 'What do you suggest?', 'answer' => 0, 'outcome' => 'ROB-1.3',
                        'options' => ['The jams are frequent and the restart takes long, so people bypass it. The jams are the real problem to fix, along with the bypass.', 'Fire the operator.', 'Put up a sign.'],
                        'why' => 'Most bypasses happen because the safe way is too slow. Fix that and the bypass stops.', 'hints' => ['Ask what made the shortcut tempting.'],
                        'wrong' => [['on' => 'option:1', 'effect' => 'customer', 'message' => 'Blaming one person leaves the jams in place, and the next person does the same.'], ['on' => 'option:2', 'effect' => 'none', 'message' => 'A sign alone will not stop a shortcut people take every shift.']]],
                    ['id' => 'record', 'type' => 'choose', 'moment' => 'resolve', 'line' => 'OK. What happens next on your side?', 'prompt' => 'Agree the next step.', 'answer' => 0, 'outcome' => 'ROB-7.1',
                        'options' => ['I’ll log it as a near miss in the safety system today, with photos, and help with the risk assessment for the jams.', 'Nothing: you know now.', 'I’ll mention it at the year-end meeting.'],
                        'why' => 'Logged near misses become fixes and trends. Unlogged ones become accidents.', 'hints' => ['Write it down, today.'],
                        'wrong' => [['on' => '*', 'effect' => 'none', 'message' => 'It must be recorded, today, so it is investigated and tracked.']]],
                    ['id' => 'close', 'type' => 'choose', 'moment' => 'close', 'line' => 'Thanks for reporting it.', 'prompt' => 'End the call.', 'answer' => 0, 'outcome' => 'ROB-7.2',
                        'options' => ['Thanks, Nomvula. The cell stays locked out until the switch is fixed and you’ve checked it. I’ll send the report in the next hour.', 'Bye.', 'Can I go back to work now?'],
                        'why' => 'Confirm the cell stays safe and when the report is coming.', 'hints' => ['What stays locked out, and when the report comes.'],
                        'wrong' => [['on' => '*', 'effect' => 'none', 'message' => 'Agree that the cell stays locked out until it is fixed and checked.']]],
                ]],
        ],
    ];

    public const TASKS = [['ROB-P01', 'Lock out a cell and replace a worn part', 'ROB-S01']];
}
