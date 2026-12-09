<?php

declare(strict_types=1);

namespace Database\Seeders\Content;

/**
 * Content wave 2 (CW2): Technical Support to 25 simulators, five skill families of five, so the W9 rotation gives
 * every learner a different job for Guided, Practice and Real job in every family. Written by Mayura Consultancy
 * Services; NOT reviewed by a subject expert (published for the pilot with no review on record).
 *
 * Choice steps: the right answer is written first (index 0); the app shuffles the order for learners.
 */
final class TechnicalSupport25
{
    public const PROGRAMME = 'technical-support';

    /** Rebalanced families: the network jobs from wave 1 join the new "Networks and connectivity" family. */
    public const FAMILIES = [
        'TS-S04' => ['Networks and connectivity', 'medium', 'Service desk tickets'], 'TS-S08' => ['Networks and connectivity', 'medium', 'Service desk tickets'],
    ];

    public const LESSONS = [];

    public const TESTS = [];

    /** Opening and closing a laptop safely (laptop bench), for the jobs that go inside one. */
    private const LAPTOP_OPEN = [
        ['id' => 'shutdown', 'type' => 'tap', 'target' => 'laptop-power', 'prompt' => 'Shut the laptop down.', 'sets' => ['laptop-power' => 'off', 'screen' => 'off'], 'outcome' => 'TS-2.3', 'hints' => ['The power button.'], 'why' => 'Never open a running laptop.'],
        ['id' => 'unplug', 'type' => 'tap', 'target' => 'charger', 'critical' => true, 'prompt' => 'Unplug the charger.', 'sets' => ['charger' => 'out'], 'outcome' => 'TS-2.3', 'hints' => ['The charger behind the laptop.'], 'why' => 'With the charger in, the board is live.',
            'wrong' => [['on' => 'bottom-panel', 'effect' => 'spark', 'message' => 'The charger is still in: the board is live.']]],
        ['id' => 'strap', 'type' => 'tap', 'target' => 'strap', 'prompt' => 'Put on your antistatic strap.', 'sets' => ['strap' => 'on'], 'outcome' => 'TS-2.3', 'hints' => ['The blue strap.'], 'why' => 'Static can kill parts without any sign.'],
        ['id' => 'flip', 'type' => 'tap', 'target' => 'laptop-lid', 'prompt' => 'Close the lid and turn it over.', 'sets' => ['laptop-lid' => 'closed'], 'outcome' => 'TS-2.3', 'hints' => ['Tap the screen.'], 'why' => 'Work cover-up on the mat.'],
        ['id' => 'cover', 'type' => 'place', 'target' => 'screwdriver', 'slot' => 'bottom-panel', 'prompt' => 'Undo the screws and lift off the cover.', 'sets' => ['bottom-panel' => 'open'], 'outcome' => 'TS-2.3', 'hints' => ['Screwdriver, then the cover.'], 'why' => 'Keep the screws in order: lengths differ.'],
        ['id' => 'battery', 'type' => 'tap', 'target' => 'battery', 'critical' => true, 'prompt' => 'Disconnect the battery first.', 'sets' => ['battery' => 'disconnected'], 'outcome' => 'TS-2.3', 'hints' => ['The white connector.'], 'why' => 'The battery powers the board even with the charger out.',
            'wrong' => [['on' => 'fan', 'effect' => 'spark', 'message' => 'Disconnect the battery before you touch anything inside.'], ['on' => 'heatsink', 'effect' => 'spark', 'message' => 'Disconnect the battery before you touch anything inside.']]],
    ];

    private const LAPTOP_CLOSE = [
        ['id' => 'reconnect', 'type' => 'tap', 'target' => 'battery', 'prompt' => 'Reconnect the battery.', 'sets' => ['battery' => 'connected'], 'outcome' => 'TS-2.3', 'hints' => ['The white connector.'], 'why' => 'The battery goes back last.'],
        ['id' => 'close', 'type' => 'place', 'target' => 'screwdriver', 'slot' => 'bottom-panel', 'prompt' => 'Put the cover back on.', 'sets' => ['bottom-panel' => 'closed'], 'outcome' => 'TS-2.3', 'hints' => ['Screwdriver, then the cover.'], 'why' => 'Each screw back in its own hole.'],
        ['id' => 'upright', 'type' => 'tap', 'target' => 'laptop-lid', 'prompt' => 'Turn it over and open the lid.', 'sets' => ['laptop-lid' => 'open'], 'outcome' => 'TS-2.3', 'hints' => ['Tap the laptop.'], 'why' => 'Now test it the way the user works.'],
        ['id' => 'plug', 'type' => 'tap', 'target' => 'charger', 'prompt' => 'Plug the charger back in.', 'sets' => ['charger' => 'in'], 'outcome' => 'TS-2.3', 'hints' => ['The charger.'], 'why' => 'Test on charge, like the user does.'],
    ];

    /** @var list<array{code: string, title: string, summary: string, minutes: int, weight: int, family: string, difficulty: string, outcomes: list<string>, content: array<string, mixed>}> */
    public const SCENARIOS = [
        // ── Hardware ──────────────────────────────────────────────────────────────────────────────────────────────
        [
            'code' => 'TS-S10', 'title' => 'The laptop that switches off in meetings', 'summary' => 'Prove the overheating, open it safely, and fix the cooling. Two different causes.', 'minutes' => 12, 'weight' => 2,
            'family' => 'Hardware', 'difficulty' => 'tough', 'outcomes' => ['TS-2.2', 'TS-2.3', 'TS-6.1'],
            'content' => ['scene' => 'laptop-bench', 'pass_mark' => 70,
                'job' => ['minutes' => 12, 'customer' => 'Mr Pillay’s laptop gets hot and shuts down in the middle of video calls.'],
                'variants' => [['id' => 'dust', 'label' => 'Fan clogged with dust', 'start' => []], ['id' => 'dead', 'label' => 'Fan has failed', 'start' => []]],
                'steps' => [
                    ['id' => 'test', 'type' => 'tap', 'target' => 'laptop-power', 'prompt' => 'Start it and watch the temperature.', 'sets' => ['laptop-power' => 'on', 'screen' => 'ok'], 'outcome' => 'TS-2.2', 'hints' => ['The power button.'], 'why' => 'See the fault before you change anything.'],
                    ['id' => 'dustq', 'type' => 'choose', 'only' => ['dust'], 'prompt' => 'It reaches 96 °C doing nothing. The fan roars but little air comes out. Most likely?', 'answer' => 0, 'outcome' => 'TS-2.2',
                        'options' => ['Dust is blocking the fan and fins', 'A virus', 'The battery'], 'hints' => ['Loud fan, weak air.'], 'why' => 'A working fan that moves no air means the path is blocked.'],
                    ['id' => 'deadq', 'type' => 'choose', 'only' => ['dead'], 'prompt' => 'It reaches 96 °C and the fan is silent. Most likely?', 'answer' => 0, 'outcome' => 'TS-2.2',
                        'options' => ['The fan has failed', 'It needs an update', 'The room is warm'], 'hints' => ['Hot and silent.'], 'why' => 'At that heat the fan should be at full speed.'],
                    ...self::LAPTOP_OPEN,
                    ['id' => 'blow', 'type' => 'tap', 'target' => 'air-can', 'only' => ['dust'], 'prompt' => 'Blow the dust out, holding the blades still.', 'sets' => ['fan' => 'clean'], 'outcome' => 'TS-2.3', 'hints' => ['The can of compressed air.'], 'why' => 'A spinning fan can be damaged by the air jet.'],
                    ['id' => 'fanout', 'type' => 'tap', 'target' => 'fan', 'only' => ['dead'], 'prompt' => 'Unplug and lift out the dead fan.', 'sets' => ['fan' => 'out'], 'outcome' => 'TS-2.3', 'hints' => ['The round fan.'], 'why' => 'Unplug its cable first.'],
                    ['id' => 'fanin', 'type' => 'place', 'target' => 'fan-new', 'slot' => 'fan', 'only' => ['dead'], 'prompt' => 'Fit the new fan your supervisor approved.', 'sets' => ['fan-new' => 'in', 'fan' => 'clean'], 'outcome' => 'TS-2.3', 'hints' => ['The new fan, then the empty bay.'], 'why' => 'The fan made for this model.'],
                    ...self::LAPTOP_CLOSE,
                    ['id' => 'prove', 'type' => 'tap', 'target' => 'laptop-power', 'prompt' => 'Start it under load and watch the temperature.', 'sets' => ['laptop-power' => 'on', 'screen' => 'ok', 'temp' => 'ok'], 'outcome' => 'TS-2.2', 'hints' => ['The power button.'], 'why' => 'Prove the fix the way it failed.'],
                    ['id' => 'explain', 'type' => 'choose', 'prompt' => 'What do you tell Mr Pillay?', 'answer' => 0, 'outcome' => 'TS-6.1',
                        'options' => ['“The cooling was blocked or broken, so it shut down to protect itself. It runs cool now. Keep the vents clear: not on a bed or cushion.”', '“Fixed.”', '“Buy a new laptop.”'], 'hints' => ['Cause, fix, one tip.'], 'why' => 'Plain words and one tip stop it happening again.'],
                ]],
        ],
        [
            'code' => 'TS-S11', 'title' => 'A new PC for reception', 'summary' => 'Unpack, connect and start a new workstation, then put the company image on it and record it.', 'minutes' => 7, 'weight' => 1,
            'family' => 'Hardware', 'difficulty' => 'easy', 'outcomes' => ['TS-2.1', 'TS-3.1'],
            'content' => ['scene' => 'pc-bench', 'pass_mark' => 70, 'variants' => [],
                'job' => ['minutes' => 7, 'customer' => 'Reception gets a new PC today. It is on the bench, still unplugged.'],
                'steps' => [
                    ['id' => 'cable', 'type' => 'tap', 'target' => 'psu-cable', 'prompt' => 'Connect the power cable at the back of the PC.', 'sets' => ['psu-cable' => 'in'], 'outcome' => 'TS-2.1', 'hints' => ['The cable at the back.'], 'why' => 'Power first, then everything else.'],
                    ['id' => 'on', 'type' => 'tap', 'target' => 'pc-power', 'prompt' => 'Start it.', 'sets' => ['monitor' => 'ok'], 'outcome' => 'TS-2.1', 'hints' => ['The PC’s power button.'], 'why' => 'Check it starts before you go further.',
                        'wrong' => [['on' => 'case-panel', 'effect' => 'none', 'message' => 'A new PC doesn’t need opening. Connect and start it.']]],
                    ['id' => 'image', 'type' => 'choose', 'prompt' => 'It shows the maker’s first-start screen. How do you set it up?', 'answer' => 0, 'outcome' => 'TS-3.1',
                        'options' => ['Install the company image (Windows, apps and settings), then run the updates', 'Click through the maker’s screens with your own email', 'Install whatever software reception asks for'], 'hints' => ['The company’s standard.'], 'why' => 'Licensed, secure and the same as every other PC.'],
                    ['id' => 'label', 'type' => 'choose', 'prompt' => 'It works. What before you take it to reception?', 'answer' => 0, 'outcome' => 'TS-2.1',
                        'options' => ['Stick on the asset label and record the serial number, user and location in the asset register', 'Nothing: it works', 'Write the admin password on the case'], 'hints' => ['Label and register.'], 'why' => 'Recorded equipment can be found, supported and claimed on warranty.'],
                    ['id' => 'handover', 'type' => 'choose', 'prompt' => 'At reception, what do you do?', 'answer' => 0, 'outcome' => 'TS-2.1',
                        'options' => ['Connect it at the desk, sign the user in, check the printer and email work, and show them the basics', 'Leave it on the desk in its box', 'Tell them to call if it doesn’t work'], 'hints' => ['Working at the desk, not just on the bench.'], 'why' => 'The job is done when the user can work.'],
                ]],
        ],
        [
            'code' => 'TS-S12', 'title' => 'More memory for a slow PC', 'summary' => 'Your supervisor approved a memory upgrade. Do it safely and prove the difference.', 'minutes' => 8, 'weight' => 1,
            'family' => 'Hardware', 'difficulty' => 'medium', 'outcomes' => ['TS-2.3', 'TS-3.2'],
            'content' => ['scene' => 'pc-bench', 'pass_mark' => 70, 'variants' => [],
                'job' => ['minutes' => 8, 'customer' => 'Zodwa’s PC slows to a crawl with her spreadsheets. Task Manager shows memory at 98%.'],
                'steps' => [
                    ['id' => 'why', 'type' => 'choose', 'prompt' => 'Task Manager shows memory at 98% and the disk working hard. What does that mean?', 'answer' => 0, 'outcome' => 'TS-3.2',
                        'options' => ['Not enough memory: Windows is swapping to the disk, which is slow', 'The monitor is old', 'She types too fast'], 'hints' => ['Memory full, disk busy.'], 'why' => 'When memory is full, Windows uses the much slower disk.'],
                    ['id' => 'off', 'type' => 'tap', 'target' => 'wall-switch', 'critical' => true, 'prompt' => 'Shut down and switch it off at the wall.', 'sets' => ['wall-switch' => 'off'], 'outcome' => 'TS-2.3', 'hints' => ['The wall switch.'], 'why' => 'Power off at the source before you open it.',
                        'wrong' => [['on' => 'case-panel', 'effect' => 'spark', 'message' => 'You opened a PC that is still powered.']]],
                    ['id' => 'strap', 'type' => 'tap', 'target' => 'strap', 'prompt' => 'Put on the antistatic strap.', 'sets' => ['strap' => 'on'], 'outcome' => 'TS-2.3', 'hints' => ['The strap on the bench.'], 'why' => 'Memory is easy to kill with static.',
                        'wrong' => [['on' => 'ram-old', 'effect' => 'static', 'message' => 'Strap on before you touch the memory.']]],
                    ['id' => 'open', 'type' => 'place', 'target' => 'screwdriver', 'slot' => 'case-panel', 'prompt' => 'Open the side panel.', 'sets' => ['case-panel' => 'open'], 'outcome' => 'TS-2.3', 'hints' => ['Screwdriver, then the side panel.'], 'why' => 'Keep the screws together.'],
                    ['id' => 'out', 'type' => 'tap', 'target' => 'ram-old', 'prompt' => 'Take out the small old stick.', 'sets' => ['ram-old' => 'out', 'slot-a1' => 'empty'], 'outcome' => 'TS-2.3', 'hints' => ['The stick in slot A1.'], 'why' => 'Open both clips; it lifts out.'],
                    ['id' => 'in', 'type' => 'place', 'target' => 'ram-new', 'slot' => 'slot-a1', 'prompt' => 'Fit the bigger stick.', 'sets' => ['ram-new' => 'in', 'slot-a1' => 'full'], 'outcome' => 'TS-2.3', 'hints' => ['The new stick, then slot A1.'], 'why' => 'Notch lined up, press until both clips click.'],
                    ['id' => 'on', 'type' => 'tap', 'target' => 'wall-switch', 'prompt' => 'Close up and switch the power back on.', 'sets' => ['wall-switch' => 'on', 'case-panel' => 'closed'], 'outcome' => 'TS-2.3', 'hints' => ['The wall switch.'], 'why' => 'Panel on first, then power.'],
                    ['id' => 'start', 'type' => 'tap', 'target' => 'pc-power', 'prompt' => 'Start it and check the memory is seen.', 'sets' => ['monitor' => 'ok'], 'outcome' => 'TS-3.2', 'hints' => ['The power button.'], 'why' => 'Windows should show the new total.'],
                    ['id' => 'prove', 'type' => 'choose', 'prompt' => 'How do you close the job?', 'answer' => 0, 'outcome' => 'TS-3.2',
                        'options' => ['Ask Zodwa to open her big spreadsheet and confirm it is quicker, then close the ticket with the before and after memory use', 'Close it: more memory is always faster', 'Tell her to restart daily'], 'hints' => ['The user confirms.'], 'why' => 'Proof she can feel, and numbers on the ticket.'],
                ]],
        ],
        // ── Service desk tickets ──────────────────────────────────────────────────────────────────────────────────
        [
            'code' => 'TS-S13', 'title' => 'The angriest call of the day', 'summary' => 'Calm a frustrated caller, get the facts, and log a ticket that someone else can pick up.', 'minutes' => 6, 'weight' => 1,
            'family' => 'Service desk tickets', 'difficulty' => 'medium', 'outcomes' => ['TS-1.1', 'TS-6.2'],
            'content' => ['scene' => 'phone-call', 'voice' => 'male', 'pass_mark' => 70, 'variants' => [],
                'job' => ['minutes' => 6, 'customer' => 'Mr Botha in Sales has called three times about his email. He is furious.'],
                'steps' => [
                    ['id' => 'greet', 'type' => 'choose', 'moment' => 'greet', 'line' => 'This is the third time I’m calling! You people are useless!', 'prompt' => 'Respond.', 'answer' => 0, 'outcome' => 'TS-6.2',
                        'options' => ['I’m sorry you’ve had to call three times, Mr Botha. I’m Thabo, and I’ll stay with this until it works.', 'Calm down, sir.', 'It’s not my fault.'], 'hints' => ['Acknowledge, then take ownership.'], 'why' => 'Acknowledging the frustration lets the caller move on to the facts.'],
                    ['id' => 'verify', 'type' => 'choose', 'moment' => 'verify', 'line' => 'My email just won’t send.', 'prompt' => 'Get what you need.', 'answer' => 0, 'outcome' => 'TS-1.1',
                        'options' => ['Can I confirm your extension, and tell me exactly what you see when you press Send?', 'Restart your PC.', 'Email us the problem.'], 'hints' => ['Who, and what exactly happens.'], 'why' => 'His exact words and his details go in the ticket.'],
                    ['id' => 'empathy', 'type' => 'choose', 'moment' => 'empathise', 'line' => 'It says “mailbox full”. I have a client proposal due at four!', 'prompt' => 'He has a deadline.', 'answer' => 0, 'outcome' => 'TS-6.2',
                        'options' => ['Let’s get that proposal out first. I’ll free some space now while you stay on the line.', 'Everyone has deadlines.', 'Proposals aren’t urgent.'], 'hints' => ['His deadline matters.'], 'why' => 'Solving his real problem first earns back his trust.'],
                    ['id' => 'log', 'type' => 'choose', 'moment' => 'resolve', 'line' => '', 'prompt' => 'Which ticket summary do you write?', 'answer' => 0, 'outcome' => 'TS-1.1',
                        'options' => ['“Botha (Sales, ext 214): cannot send, ‘mailbox full’. Proposal due 16:00. 3rd call.”', '“Angry user, email.”', '“Botha again.”'], 'hints' => ['Who, what, impact, history.'], 'why' => 'Anyone reading it knows the whole story.'],
                    ['id' => 'close', 'type' => 'choose', 'moment' => 'close', 'line' => 'OK… it sent. Thank you.', 'prompt' => 'Close the call.', 'answer' => 0, 'outcome' => 'TS-6.2',
                        'options' => ['Glad it went. I’ve asked for a bigger mailbox so it won’t happen again, and I’ll email you when it’s done. Your ticket number is in your inbox.', 'Bye.', 'Don’t call again.'], 'hints' => ['Fix the cause, follow up.'], 'why' => 'Fixing the cause means there’s no fourth call.'],
                ]],
        ],
        [
            'code' => 'TS-S14', 'title' => 'Ten tickets, one hour', 'summary' => 'Two tickets arrive together. Set the right priorities and work them in the right order.', 'minutes' => 6, 'weight' => 1,
            'family' => 'Service desk tickets', 'difficulty' => 'easy', 'outcomes' => ['TS-1.2', 'TS-1.3'],
            'content' => ['scene' => 'helpdesk-desk', 'pass_mark' => 70, 'variants' => [],
                'job' => ['minutes' => 6, 'customer' => 'Your queue: one user can’t print; a whole branch has no VPN on month-end.'],
                'steps' => [
                    ['id' => 'look', 'type' => 'choose', 'prompt' => 'Which ticket do you work first?', 'answer' => 0, 'outcome' => 'TS-1.2',
                        'options' => ['102: fourteen people at the branch can’t work on month-end', '101: it came in first', 'Whichever is quicker'], 'hints' => ['Impact and urgency.'], 'why' => 'Priority comes from impact and urgency, not arrival order.'],
                    ['id' => 'open', 'type' => 'tap', 'target' => 'ticket-102', 'prompt' => 'Open ticket 102.', 'sets' => [], 'outcome' => 'TS-1.2', 'hints' => ['Ticket 102.'], 'why' => 'Read it all first.'],
                    ['id' => 'high', 'type' => 'tap', 'target' => 'prio-high', 'prompt' => 'Set its priority.', 'sets' => ['ticket-102' => 'high'], 'outcome' => 'TS-1.2', 'hints' => ['Many people, deadline.'], 'why' => 'High: the SLA clock is short.',
                        'wrong' => [['on' => 'prio-low', 'effect' => 'customer', 'message' => 'Fourteen people idle on month-end is not low.']]],
                    ['id' => 'other', 'type' => 'tap', 'target' => 'ticket-101', 'prompt' => 'Now open ticket 101 and set it to in progress.', 'sets' => ['ticket-101' => 'open'], 'outcome' => 'TS-1.3', 'hints' => ['Ticket 101.'], 'why' => 'Every ticket shows where it stands.'],
                    ['id' => 'tell', 'type' => 'choose', 'prompt' => 'Sipho (ticket 101) will wait a bit. What do you do?', 'answer' => 0, 'outcome' => 'TS-1.3',
                        'options' => ['Note on his ticket that you’ll get to it within the hour, and tell him he can print at the 1st-floor printer meanwhile', 'Nothing: he can wait', 'Close it: printing isn’t important'], 'hints' => ['Keep him informed.'], 'why' => 'A user who knows what’s happening waits patiently.'],
                ]],
        ],
        [
            'code' => 'TS-S15', 'title' => 'Shift change with open tickets', 'summary' => 'Before you go home: update, close properly, and hand over what is still open.', 'minutes' => 5, 'weight' => 1,
            'family' => 'Service desk tickets', 'difficulty' => 'easy', 'outcomes' => ['TS-1.3', 'TS-6.4'],
            'content' => ['scene' => 'helpdesk-desk', 'pass_mark' => 70, 'variants' => [],
                'job' => ['minutes' => 5, 'customer' => 'It’s 16:50. You fixed Sipho’s printer; Durban’s VPN is with the network team.'],
                'steps' => [
                    ['id' => 'open', 'type' => 'tap', 'target' => 'ticket-101', 'prompt' => 'Open Sipho’s ticket.', 'sets' => ['ticket-101' => 'open'], 'outcome' => 'TS-1.3', 'hints' => ['Ticket 101.'], 'why' => 'Finish what you started.'],
                    ['id' => 'confirm', 'type' => 'choose', 'prompt' => 'You think the printer is fixed. Before you resolve it?', 'answer' => 0, 'outcome' => 'TS-1.3',
                        'options' => ['Call Sipho and ask him to print a page', 'Resolve it now', 'Leave it for tomorrow'], 'hints' => ['He confirms.'], 'why' => 'Close only after the user confirms.'],
                    ['id' => 'resolve', 'type' => 'tap', 'target' => 'ticket-resolve', 'prompt' => 'He printed. Resolve the ticket.', 'sets' => ['ticket-101' => 'resolved'], 'outcome' => 'TS-1.3', 'hints' => ['Resolve.'], 'why' => 'Done properly.'],
                    ['id' => 'handover', 'type' => 'choose', 'prompt' => 'What do you hand over for ticket 102?', 'answer' => 0, 'outcome' => 'TS-6.4',
                        'options' => ['“102 Durban VPN: escalated to network at 09:05, high. Next update promised to the branch at 17:30. Network contact: Lindiwe.”', '“Durban still down.”', 'Nothing'], 'hints' => ['What, who, when next.'], 'why' => 'The next agent can act without asking you.'],
                ]],
        ],
        // ── Networks and connectivity ─────────────────────────────────────────────────────────────────────────────
        [
            'code' => 'TS-S16', 'title' => 'Desk 14 has no network', 'summary' => 'After a desk move: trace the cable to the patch panel, patch it, label it and confirm.', 'minutes' => 8, 'weight' => 2,
            'family' => 'Networks and connectivity', 'difficulty' => 'tough', 'outcomes' => ['TS-4.1', 'TS-4.4', 'TS-1.3'],
            'content' => ['scene' => 'server-room', 'pass_mark' => 70, 'variants' => [],
                'job' => ['minutes' => 8, 'customer' => 'Thabo moved to desk 14 this morning. His PC says “network cable unplugged”. The wall socket is D14.'],
                'steps' => [
                    ['id' => 'where', 'type' => 'choose', 'prompt' => 'The cable from his PC to the wall is fine. Where next?', 'answer' => 0, 'outcome' => 'TS-4.1',
                        'options' => ['The patch panel: socket D14 should be patched through to the switch', 'Reinstall Windows', 'Replace his PC'], 'hints' => ['Follow the cable.'], 'why' => 'PC, wall, panel, switch: a new desk is often just not patched.'],
                    ['id' => 'change', 'type' => 'tap', 'target' => 'change', 'prompt' => 'Check that work in the rack is approved.', 'sets' => ['change' => 'approved'], 'outcome' => 'TS-4.4', 'hints' => ['The change request.'], 'why' => 'Nobody works in a rack without approval.'],
                    ['id' => 'door', 'type' => 'tap', 'target' => 'rack-door', 'prompt' => 'Open the rack.', 'sets' => ['rack-door' => 'open'], 'outcome' => 'TS-4.1', 'hints' => ['The rack door.'], 'why' => 'The patch panel is inside.'],
                    ['id' => 'trace', 'type' => 'place', 'target' => 'tester', 'slot' => 'port-14', 'prompt' => 'Use the cable tester to prove panel port 14 is desk D14.', 'sets' => ['tester' => 'testing', 'port-14' => 'found'], 'outcome' => 'TS-4.1', 'hints' => ['Tester, then port 14.'], 'why' => 'Labels can be wrong: test before you patch.'],
                    ['id' => 'patch', 'type' => 'place', 'target' => 'patch-cable', 'slot' => 'port-14', 'prompt' => 'Patch port 14 to the free switch port.', 'sets' => ['patch-cable' => 'in', 'port-14' => 'patched', 'switch-port' => 'up', 'tester' => 'bench'], 'outcome' => 'TS-4.1', 'hints' => ['Patch cable, then port 14.'], 'why' => 'The link light comes on when it works.'],
                    ['id' => 'label', 'type' => 'place', 'target' => 'label', 'slot' => 'patch-cable', 'prompt' => 'Label the cable.', 'sets' => ['label' => 'on'], 'outcome' => 'TS-4.4', 'hints' => ['Label, then the cable.'], 'why' => 'The next person won’t have to trace it.'],
                    ['id' => 'confirm', 'type' => 'choose', 'prompt' => 'The light is green. How do you close it?', 'answer' => 0, 'outcome' => 'TS-1.3',
                        'options' => ['Ask Thabo to open his email and the shared drive, then close the ticket saying what you did', 'Close it now', 'Leave it open'], 'hints' => ['He confirms.'], 'why' => 'Green light is not proof he can work.'],
                    ['id' => 'shut', 'type' => 'tap', 'target' => 'rack-door', 'prompt' => 'Close the rack.', 'sets' => ['rack-door' => 'closed'], 'outcome' => 'TS-4.4', 'hints' => ['The rack door.'], 'why' => 'Airflow and security.'],
                ]],
        ],
        [
            'code' => 'TS-S17', 'title' => 'VPN from home won’t connect', 'summary' => 'Talk a remote user through the checks, the company way, without weakening security.', 'minutes' => 6, 'weight' => 1,
            'family' => 'Networks and connectivity', 'difficulty' => 'medium', 'outcomes' => ['TS-4.3', 'TS-4.2', 'TS-6.1'],
            'content' => ['scene' => 'phone-call', 'voice' => 'female', 'pass_mark' => 70, 'variants' => [],
                'job' => ['minutes' => 6, 'customer' => 'Palesa works from home on Fridays. Her VPN won’t connect.'],
                'steps' => [
                    ['id' => 'greet', 'type' => 'choose', 'moment' => 'greet', 'line' => 'Hi, my VPN won’t connect and I have a meeting at ten.', 'prompt' => 'Answer.', 'answer' => 0, 'outcome' => 'TS-6.1',
                        'options' => ['Good morning Palesa, service desk, Thabo here. Let’s get you connected before ten.', 'VPNs are always slow.', 'Use your phone instead.'], 'hints' => ['Who you are, and a goal.'], 'why' => 'A clear start calms a rushed caller.'],
                    ['id' => 'internet', 'type' => 'choose', 'moment' => 'verify', 'line' => 'What should I check?', 'prompt' => 'First check.', 'answer' => 0, 'outcome' => 'TS-4.2',
                        'options' => ['Can you open a normal website, like a news site?', 'Restart your router five times.', 'Reinstall Windows.'], 'hints' => ['Is her internet working at all?'], 'why' => 'No internet means no VPN: that tells you where the fault is.'],
                    ['id' => 'mfa', 'type' => 'choose', 'moment' => 'resolve', 'line' => 'Websites work. The VPN asks for a code, but my phone is in the car.', 'prompt' => 'What now?', 'answer' => 0, 'outcome' => 'TS-4.3',
                        'options' => ['Please fetch your phone: the code is part of the secure sign-in, and I can’t switch it off.', 'I’ll disable the code for today.', 'Use my code.'], 'hints' => ['MFA stays on.'], 'why' => 'Remote access stays protected, even when it’s inconvenient.'],
                    ['id' => 'settings', 'type' => 'choose', 'moment' => 'resolve', 'line' => 'Got it, but now it says “server not found”.', 'prompt' => 'Next step.', 'answer' => 0, 'outcome' => 'TS-4.3',
                        'options' => ['Check the server address in the VPN app matches the one in the company guide, letter for letter', 'Type any address that works', 'Turn off the firewall'], 'hints' => ['The company procedure.'], 'why' => 'Settings must match the procedure exactly.'],
                    ['id' => 'close', 'type' => 'choose', 'moment' => 'close', 'line' => 'There was a typo. It’s connected!', 'prompt' => 'Close.', 'answer' => 0, 'outcome' => 'TS-6.1',
                        'options' => ['Great. The address had one wrong letter; I’ll email you the guide so it’s easy next time. Enjoy your meeting.', 'Bye.', 'Don’t touch the settings again.'], 'hints' => ['Plain words, a guide.'], 'why' => 'She knows what happened and how to fix it herself.'],
                ]],
        ],
        [
            'code' => 'TS-S18', 'title' => 'Is it us or the internet?', 'summary' => 'Use ipconfig and ping to find where the connection stops, and report it with evidence.', 'minutes' => 7, 'weight' => 1,
            'family' => 'Networks and connectivity', 'difficulty' => 'medium', 'outcomes' => ['TS-4.2', 'TS-4.4'],
            'content' => ['scene' => 'helpdesk-desk', 'pass_mark' => 70, 'variants' => [],
                'job' => ['minutes' => 7, 'customer' => 'Finance says “the internet is down”. You connect to one of their PCs.'],
                'steps' => [
                    ['id' => 'ip', 'type' => 'type', 'target' => 'term', 'prompt' => 'Check the PC’s address.', 'answers' => ['ipconfig', 'ipconfig /all'], 'sets' => [], 'outcome' => 'TS-4.2', 'hints' => ['ipconfig.'], 'why' => 'Start at the PC.'],
                    ['id' => 'renew', 'type' => 'type', 'target' => 'term', 'prompt' => 'It has a 169.254 address. Ask the network for a proper one.', 'answers' => ['ipconfig /renew'], 'sets' => [], 'outcome' => 'TS-4.2', 'hints' => ['ipconfig /renew.'], 'why' => 'Renew asks the DHCP server again.'],
                    ['id' => 'gw', 'type' => 'type', 'target' => 'term', 'prompt' => 'It now has 10.20.4.57. Test the gateway.', 'answers' => ['ping 10.20.4.1'], 'sets' => [], 'outcome' => 'TS-4.2', 'hints' => ['ping and the gateway address.'], 'why' => 'The gateway is the door out of the office.'],
                    ['id' => 'read', 'type' => 'choose', 'prompt' => 'The gateway answers. Two more Finance PCs had the same 169.254 address. What does that suggest?', 'answer' => 0, 'outcome' => 'TS-4.4',
                        'options' => ['The DHCP server is not giving out addresses reliably: report it to the network team', 'Every PC is broken', 'The users changed their passwords'], 'hints' => ['Several PCs, same symptom.'], 'why' => 'A shared symptom points to a shared service.'],
                    ['id' => 'report', 'type' => 'choose', 'prompt' => 'Which report do you send?', 'answer' => 0, 'outcome' => 'TS-4.4',
                        'options' => ['“3 Finance PCs got 169.254 addresses since 08:30; renew fixes it for a while. Gateway answers. Suspect DHCP. Contact: Finance office 011 555 0101.”', '“Internet broken.”', '“Finance complaining.”'], 'hints' => ['Symptoms, tests, impact, contact.'], 'why' => 'Evidence gets it fixed faster.'],
                    ['id' => 'escalate', 'type' => 'tap', 'target' => 'ticket-escalate', 'prompt' => 'Escalate to the network team.', 'sets' => [], 'outcome' => 'TS-4.4', 'hints' => ['Escalate.'], 'why' => 'DHCP is theirs to fix.'],
                ]],
        ],
        // ── Accounts and access ───────────────────────────────────────────────────────────────────────────────────
        [
            'code' => 'TS-S19', 'title' => 'A leaver on Friday', 'summary' => 'Work through the leaver checklist with HR so nothing is left open.', 'minutes' => 6, 'weight' => 1,
            'family' => 'Accounts and access', 'difficulty' => 'medium', 'outcomes' => ['TS-5.4', 'TS-5.1', 'TS-2.4'],
            'content' => ['scene' => 'phone-call', 'voice' => 'female', 'pass_mark' => 70, 'variants' => [],
                'job' => ['minutes' => 6, 'customer' => 'HR calls: Johan in Sales leaves on Friday.'],
                'steps' => [
                    ['id' => 'request', 'type' => 'choose', 'moment' => 'verify', 'line' => 'Johan leaves Friday. Can you sort out his IT?', 'prompt' => 'What first?', 'answer' => 0, 'outcome' => 'TS-5.1',
                        'options' => ['Please log the leaver request in the portal so it’s authorised and on record; I’ll start the checklist from it.', 'I’ll delete his account now.', 'No need for paperwork.'], 'hints' => ['Authorised request.'], 'why' => 'Access changes need a request on record.'],
                    ['id' => 'when', 'type' => 'choose', 'moment' => 'resolve', 'line' => 'When will his access stop?', 'prompt' => 'Answer.', 'answer' => 0, 'outcome' => 'TS-5.4',
                        'options' => ['At the end of his last day: the account is disabled, not deleted, so his manager can still get his files.', 'Right now.', 'Next month.'], 'hints' => ['Last day, disable.'], 'why' => 'No access after he leaves, but the data stays for handover.'],
                    ['id' => 'files', 'type' => 'choose', 'moment' => 'resolve', 'line' => 'His manager needs his customer files.', 'prompt' => 'His files.', 'answer' => 0, 'outcome' => 'TS-5.4',
                        'options' => ['I’ll give his manager access to his work folders and mailbox as the checklist says, and record it.', 'I’ll email them to anyone who asks.', 'They’ll be deleted.'], 'hints' => ['Manager, recorded.'], 'why' => 'The work continues, and there’s a record of who has what.'],
                    ['id' => 'devices', 'type' => 'choose', 'moment' => 'resolve', 'line' => 'He has a laptop and a phone.', 'prompt' => 'His equipment.', 'answer' => 0, 'outcome' => 'TS-2.4',
                        'options' => ['Collect both, update the asset register, and wipe them properly before anyone else gets them.', 'He can keep them.', 'Give them straight to the next new starter.'], 'hints' => ['Register and wipe.'], 'why' => 'Company data must not leave with old devices.'],
                    ['id' => 'close', 'type' => 'choose', 'moment' => 'close', 'line' => 'Thanks, that’s clear.', 'prompt' => 'Close.', 'answer' => 0, 'outcome' => 'TS-5.4',
                        'options' => ['I’ll email you the completed checklist on Friday afternoon so HR has it on file.', 'Bye.', 'Remind me on Friday.'], 'hints' => ['Proof it was done.'], 'why' => 'HR keeps proof the leaver process was finished.'],
                ]],
        ],
        [
            'code' => 'TS-S20', 'title' => '“I’m the CEO, reset it now”', 'summary' => 'A caller pushes hard for a password reset. Stay polite and follow the verification steps.', 'minutes' => 5, 'weight' => 1,
            'family' => 'Accounts and access', 'difficulty' => 'tough', 'outcomes' => ['TS-5.2', 'TS-6.2'],
            'content' => ['scene' => 'phone-call', 'voice' => 'male', 'pass_mark' => 70, 'variants' => [],
                'job' => ['minutes' => 5, 'customer' => 'A caller says he is the CEO, stuck at the airport, and needs his password reset.'],
                'steps' => [
                    ['id' => 'greet', 'type' => 'choose', 'moment' => 'greet', 'line' => 'This is the CEO. Reset my password now, I’m boarding in ten minutes!', 'prompt' => 'Respond.', 'answer' => 0, 'outcome' => 'TS-6.2',
                        'options' => ['I’ll help you right away, sir. I just need to confirm it’s you first.', 'Yes sir, it’s done.', 'The CEO never calls us.'], 'hints' => ['Polite and firm.'], 'why' => 'Pressure and authority are the oldest tricks in social engineering.'],
                    ['id' => 'verify', 'type' => 'choose', 'moment' => 'verify', 'critical' => true, 'line' => 'I don’t have time for questions!', 'prompt' => 'He refuses to verify.', 'answer' => 0, 'outcome' => 'TS-5.2',
                        'options' => ['I understand. I’ll send a reset code to the phone registered on your account; it takes a moment.', 'OK, I’ll skip it for you.', 'Give me your old password and I’ll check.'], 'hints' => ['A check that doesn’t depend on what he says.'], 'why' => 'A code to the registered phone proves it’s him without arguing.',
                        'wrong' => [['on' => 'option:1', 'effect' => 'customer', 'message' => 'Skipping the check for the “CEO” is exactly what an attacker is hoping for.'], ['on' => 'option:2', 'effect' => 'customer', 'message' => 'Never ask for a password.']]],
                    ['id' => 'suspicious', 'type' => 'choose', 'moment' => 'comply', 'line' => 'Send it to this number instead: 072 555 0199.', 'prompt' => 'A different number.', 'answer' => 0, 'outcome' => 'TS-5.2',
                        'options' => ['I can only send it to the number on your account. If that’s changed, your PA can confirm it through the normal request.', 'Sure, sending it now.', 'Sending it by email instead.'], 'hints' => ['Registered details only.'], 'why' => 'A new number on demand is a red flag.'],
                    ['id' => 'report', 'type' => 'choose', 'moment' => 'close', 'line' => '(The caller hangs up.)', 'prompt' => 'What now?', 'answer' => 0, 'outcome' => 'TS-5.2',
                        'options' => ['Log the call and report a possible social-engineering attempt to the security lead', 'Forget it', 'Reset the CEO’s password just in case'], 'hints' => ['Security needs to know.'], 'why' => 'Others may be getting the same call right now.'],
                ]],
        ],
        [
            'code' => 'TS-S21', 'title' => 'Access to the payroll folder', 'summary' => 'A request for sensitive access: check it is authorised, give only what is needed, record it.', 'minutes' => 5, 'weight' => 1,
            'family' => 'Accounts and access', 'difficulty' => 'easy', 'outcomes' => ['TS-5.1', 'TS-5.4'],
            'content' => ['scene' => 'helpdesk-desk', 'pass_mark' => 70, 'variants' => [],
                'job' => ['minutes' => 5, 'customer' => 'Sipho (Finance) was promoted to payroll officer and needs the payroll folder.'],
                'steps' => [
                    ['id' => 'request', 'type' => 'choose', 'prompt' => 'Sipho messages you directly asking for access. What do you need?', 'answer' => 0, 'outcome' => 'TS-5.1',
                        'options' => ['An access request approved by the payroll manager, logged on a ticket', 'Nothing: he works in Finance', 'His password'], 'hints' => ['The data owner approves.'], 'why' => 'Sensitive access is approved by the person responsible for the data.'],
                    ['id' => 'check', 'type' => 'choose', 'prompt' => 'The approval arrives. Which access do you give?', 'answer' => 0, 'outcome' => 'TS-5.1',
                        'options' => ['The payroll group his new role needs, and nothing more', 'Full access to all of Finance', 'Admin rights on the server'], 'hints' => ['Least access.'], 'why' => 'Give what the job needs, nothing extra.'],
                    ['id' => 'mover', 'type' => 'choose', 'prompt' => 'He also still has his old accounts-payable access. What does the mover checklist say?', 'answer' => 0, 'outcome' => 'TS-5.4',
                        'options' => ['Remove the old access once his handover is done', 'Leave it: more is better', 'Ask him to remove it himself'], 'hints' => ['Movers lose old access.'], 'why' => 'Old access piling up is how people end up with too much.'],
                    ['id' => 'unlock', 'type' => 'tap', 'target' => 'user-unlock', 'prompt' => 'He also locked himself out testing it. You’ve verified him: unlock the account.', 'sets' => ['user-unlock' => 'unlocked'], 'outcome' => 'TS-5.1', 'hints' => ['Directory, Unlock account.'], 'why' => 'The verified owner may have it back.'],
                    ['id' => 'record', 'type' => 'choose', 'prompt' => 'What goes on the ticket?', 'answer' => 0, 'outcome' => 'TS-5.1',
                        'options' => ['Who approved it, what was added and removed, and when', '“Done.”', 'His new password'], 'hints' => ['A clear trail.'], 'why' => 'Auditors check who gave payroll access, and why.'],
                ]],
        ],
        // ── Security and data ─────────────────────────────────────────────────────────────────────────────────────
        [
            'code' => 'TS-S22', 'title' => 'Files turning into .locked', 'summary' => 'A laptop is encrypting files. Contain it, check what is running, and hand it to incident response.', 'minutes' => 7, 'weight' => 2,
            'family' => 'Security and data', 'difficulty' => 'tough', 'outcomes' => ['TS-3.3'],
            'content' => ['scene' => 'soc-desk', 'pass_mark' => 70, 'variants' => [],
                'job' => ['minutes' => 7, 'customer' => 'HR says files on HR-LT-03 are being renamed to .locked. The security lead has asked you to help.'],
                'steps' => [
                    ['id' => 'alert', 'type' => 'tap', 'target' => 'alert-malware', 'prompt' => 'Open the critical alert.', 'sets' => [], 'outcome' => 'TS-3.3', 'hints' => ['The red alert.'], 'why' => 'Critical first.'],
                    ['id' => 'isolate', 'type' => 'tap', 'target' => 'host-isolate', 'critical' => true, 'prompt' => 'Stop it spreading: cut the laptop off the network.', 'sets' => ['alert-malware' => 'contained'], 'outcome' => 'TS-3.3', 'hints' => ['Isolate host.'], 'why' => 'Ransomware spreads to shared drives in minutes.',
                        'wrong' => [['on' => 'alert-close', 'effect' => 'customer', 'message' => 'This is not a false positive: files are being encrypted right now.']]],
                    ['id' => 'look', 'type' => 'type', 'target' => 'term', 'prompt' => 'In the investigation console, check what is running on HR-LT-03.', 'answers' => ['show process HR-LT-03', 'show process hr-lt-03'], 'sets' => [], 'outcome' => 'TS-3.3', 'hints' => ['show process, then the host name.'], 'why' => 'Facts for the incident team.'],
                    ['id' => 'read', 'type' => 'choose', 'prompt' => 'An unsigned “invoice_viewer.exe” from Downloads is deleting backups. What does it tell you?', 'answer' => 0, 'outcome' => 'TS-3.3',
                        'options' => ['It came from a downloaded file, probably an email attachment: this is ransomware', 'It is a normal Windows program', 'The backup job is working'], 'hints' => ['Unsigned, from Downloads, deletes backups.'], 'why' => 'Deleting shadow copies is a ransomware hallmark.'],
                    ['id' => 'escalate', 'type' => 'tap', 'target' => 'alert-escalate', 'prompt' => 'Hand it to incident response.', 'sets' => ['alert-malware' => 'escalated'], 'outcome' => 'TS-3.3', 'hints' => ['Escalate to incident response.'], 'why' => 'They lead from here; you don’t clean it up yourself.'],
                ]],
        ],
        [
            'code' => 'TS-S23', 'title' => 'A storm of failed sign-ins', 'summary' => 'Thousands of failed VPN sign-ins from one address. Measure it, block it and report it.', 'minutes' => 6, 'weight' => 1,
            'family' => 'Security and data', 'difficulty' => 'medium', 'outcomes' => ['TS-3.3', 'TS-5.2'],
            'content' => ['scene' => 'soc-desk', 'pass_mark' => 70, 'variants' => [],
                'job' => ['minutes' => 6, 'customer' => 'The VPN gateway alarm is going off. Users say they’re being locked out.'],
                'steps' => [
                    ['id' => 'alert', 'type' => 'tap', 'target' => 'alert-bruteforce', 'prompt' => 'Open the sign-in alert.', 'sets' => [], 'outcome' => 'TS-3.3', 'hints' => ['The high alert.'], 'why' => 'Read it before acting.'],
                    ['id' => 'count', 'type' => 'type', 'target' => 'term', 'prompt' => 'Count the failed VPN sign-ins in the last hour.', 'answers' => ['count failed vpn last 1h'], 'sets' => [], 'outcome' => 'TS-3.3', 'hints' => ['count failed vpn last 1h.'], 'why' => 'How big is it, and from where?'],
                    ['id' => 'read', 'type' => 'choose', 'prompt' => '1 280 failures, 37 accounts, one source address. What is it?', 'answer' => 0, 'outcome' => 'TS-3.3',
                        'options' => ['Someone guessing passwords against many accounts (password spraying)', '37 users forgot their passwords at once', 'A broken VPN'], 'hints' => ['Many accounts, one source.'], 'why' => 'One address trying many accounts is an attack, not forgetfulness.'],
                    ['id' => 'block', 'type' => 'tap', 'target' => 'ip-block', 'prompt' => 'Block the source address.', 'sets' => ['alert-bruteforce' => 'blocked'], 'outcome' => 'TS-3.3', 'hints' => ['Block source IP.'], 'why' => 'Stop the guessing while the team investigates.'],
                    ['id' => 'users', 'type' => 'choose', 'prompt' => 'Locked-out users are calling. What do you do for them?', 'answer' => 0, 'outcome' => 'TS-5.2',
                        'options' => ['Verify each caller properly before unlocking, and ask the security lead whether passwords must be reset', 'Unlock everyone straight away', 'Tell them to wait until tomorrow'], 'hints' => ['Verify, then unlock.'], 'why' => 'During an attack, the calls may also be attackers.'],
                    ['id' => 'escalate', 'type' => 'tap', 'target' => 'alert-escalate', 'prompt' => 'Report it to incident response.', 'sets' => [], 'outcome' => 'TS-3.3', 'hints' => ['Escalate.'], 'why' => 'They check whether any guess succeeded.'],
                ]],
        ],
        [
            'code' => 'TS-S24', 'title' => '“I deleted the whole folder”', 'summary' => 'Restore a user’s deleted work from backup, with consent, and prove it is complete.', 'minutes' => 5, 'weight' => 1,
            'family' => 'Security and data', 'difficulty' => 'easy', 'outcomes' => ['TS-3.4', 'TS-6.1'],
            'content' => ['scene' => 'phone-call', 'voice' => 'female', 'pass_mark' => 70, 'variants' => [],
                'job' => ['minutes' => 5, 'customer' => 'Naledi deleted her “Tenders 2026” folder by mistake and emptied the recycle bin.'],
                'steps' => [
                    ['id' => 'greet', 'type' => 'choose', 'moment' => 'empathise', 'line' => 'I deleted my whole tenders folder. I’m going to be fired!', 'prompt' => 'Respond.', 'answer' => 0, 'outcome' => 'TS-6.1',
                        'options' => ['Don’t worry, it happens. Our backups usually keep last night’s copy. Let’s check together.', 'That’s bad.', 'You should be more careful.'], 'hints' => ['Calm and hopeful, honestly.'], 'why' => 'A calm start helps her give you good details.'],
                    ['id' => 'details', 'type' => 'choose', 'moment' => 'verify', 'line' => 'It was on the shared drive, under Sales.', 'prompt' => 'What do you ask?', 'answer' => 0, 'outcome' => 'TS-3.4',
                        'options' => ['The exact folder path, and when she last saw it complete', 'Her password', 'Nothing'], 'hints' => ['Where, and from when.'], 'why' => 'You restore the right folder from the right night.'],
                    ['id' => 'restore', 'type' => 'choose', 'moment' => 'resolve', 'line' => 'It was fine yesterday at five.', 'prompt' => 'How do you restore it?', 'answer' => 0, 'outcome' => 'TS-3.4',
                        'options' => ['Restore last night’s copy to its original place (with her OK if it overwrites anything), not over newer files', 'Restore everything on the drive', 'Copy it to your laptop first'], 'hints' => ['Only what she lost, only where it belongs.'], 'why' => 'Restoring too much can overwrite other people’s newer work.'],
                    ['id' => 'check', 'type' => 'choose', 'moment' => 'close', 'line' => 'I see it!', 'prompt' => 'Before you close.', 'answer' => 0, 'outcome' => 'TS-3.4',
                        'options' => ['Ask her to open the latest tender and check nothing from today is missing, then record the restore on the ticket', 'Close it now', 'Delete the backup copy'], 'hints' => ['She confirms.'], 'why' => 'Anything she did today is not in last night’s backup.'],
                ]],
        ],
        [
            'code' => 'TS-S25', 'title' => 'Pop-ups everywhere', 'summary' => 'A slow PC full of pop-ups: scan with the approved tool, remove what doesn’t belong, and report it.', 'minutes' => 6, 'weight' => 1,
            'family' => 'Security and data', 'difficulty' => 'medium', 'outcomes' => ['TS-3.2', 'TS-3.3', 'TS-3.1'],
            'content' => ['scene' => 'phone-call', 'voice' => 'male', 'pass_mark' => 70, 'variants' => [],
                'job' => ['minutes' => 6, 'customer' => 'Andile’s PC is slow and shows pop-ups saying “Your PC is infected! Call this number”.'],
                'steps' => [
                    ['id' => 'warn', 'type' => 'choose', 'moment' => 'comply', 'line' => 'Should I call the number on the screen? It says Microsoft.', 'prompt' => 'Answer.', 'answer' => 0, 'outcome' => 'TS-3.3',
                        'options' => ['No: that’s a scam. Don’t call it or click anything in the pop-up. I’ll take a look now.', 'Yes, they’ll fix it.', 'Click OK to close it.'], 'hints' => ['Real security tools don’t ask you to call.'], 'why' => 'Fake support scams steal money and access.'],
                    ['id' => 'when', 'type' => 'choose', 'moment' => 'verify', 'line' => 'It started after I installed a free PDF converter.', 'prompt' => 'What does that tell you?', 'answer' => 0, 'outcome' => 'TS-3.2',
                        'options' => ['The free program probably brought adware with it: start there', 'His monitor is broken', 'He needs more memory'], 'hints' => ['What changed?'], 'why' => 'The last change is the first suspect.'],
                    ['id' => 'scan', 'type' => 'choose', 'moment' => 'resolve', 'line' => 'Can you clean it?', 'prompt' => 'How do you clean it?', 'answer' => 0, 'outcome' => 'TS-3.3',
                        'options' => ['Remove the converter, scan with the company’s approved security tool, and remove what it finds', 'Download a free cleaner from a pop-up', 'Reinstall Windows straight away'], 'hints' => ['Approved tools, smallest fix first.'], 'why' => 'Unknown cleaners are often malware themselves.'],
                    ['id' => 'replace', 'type' => 'choose', 'moment' => 'resolve', 'line' => 'But I still need to convert PDFs.', 'prompt' => 'His real need.', 'answer' => 0, 'outcome' => 'TS-3.1',
                        'options' => ['I’ll install the company’s approved PDF tool from our software portal', 'Find another free one', 'You can’t convert PDFs any more'], 'hints' => ['Approved software.'], 'why' => 'Meet the need the safe way, or it happens again.'],
                    ['id' => 'report', 'type' => 'choose', 'moment' => 'close', 'line' => 'Thanks, it’s fast again.', 'prompt' => 'Close.', 'answer' => 0, 'outcome' => 'TS-3.3',
                        'options' => ['Report it to the security lead (what was installed and found), and remind Andile to use only approved software', 'Close it quietly', 'Tell his manager he broke the rules'], 'hints' => ['Security hears about every incident.'], 'why' => 'The same download may be on other PCs.'],
                ]],
        ],
    ];
}
