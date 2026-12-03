<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

/**
 * Laptop and PC Repair (Sprint C1.3): three scenarios across a workshop day. Written by Mayura Consultancy Services
 * from the programme's duty areas (LPR-1 to LPR-7) and common repair-shop practice.
 *
 * Published for the demo with NO expert review on record: they wait for Muzi's Laptop and PC Repair subject expert.
 */
final class LaptopRepairScenarios
{
    /** Opening the laptop safely: the same five moves in every repair, so they are written once. */
    private const OPEN_UP = [
        ['id' => 'shutdown', 'type' => 'tap', 'target' => 'laptop-power', 'prompt' => 'Shut the laptop down.', 'sets' => ['laptop-power' => 'off', 'screen' => 'off'], 'outcome' => 'LPR-2.4',
            'hints' => ['The power button above the keyboard.'], 'why' => 'Never open a laptop that is running.'],
        ['id' => 'unplug', 'type' => 'tap', 'target' => 'charger', 'critical' => true, 'prompt' => 'Unplug the charger.', 'sets' => ['charger' => 'out'], 'outcome' => 'LPR-2.4',
            'hints' => ['The black brick behind the laptop.'], 'why' => 'With the charger in, the board is live even when the laptop is off.',
            'wrong' => [['on' => 'laptop-lid', 'effect' => 'none', 'message' => 'Unplug it before you turn it over.'], ['on' => 'bottom-panel', 'effect' => 'spark', 'message' => 'You opened a laptop with the charger still in: the board is live.']]],
        ['id' => 'strap', 'type' => 'tap', 'target' => 'strap', 'prompt' => 'Put on your antistatic strap.', 'sets' => ['strap' => 'on'], 'outcome' => 'LPR-2.4',
            'hints' => ['The blue strap on the mat.'], 'why' => 'Static from your body can kill memory and chips without any sign.',
            'wrong' => [['on' => 'bottom-panel', 'effect' => 'static', 'message' => 'Strap on before you open anything.']]],
        ['id' => 'flip', 'type' => 'tap', 'target' => 'laptop-lid', 'prompt' => 'Close the lid and turn the laptop over.', 'sets' => ['laptop-lid' => 'closed'], 'outcome' => 'LPR-2.2',
            'hints' => ['Tap the screen to close it.'], 'why' => 'Work on the mat with the cover facing up, so no screws roll away.'],
        ['id' => 'cover', 'type' => 'place', 'target' => 'screwdriver', 'slot' => 'bottom-panel', 'prompt' => 'Undo the screws and lift off the bottom cover.', 'sets' => ['bottom-panel' => 'open'], 'outcome' => 'LPR-2.2',
            'hints' => ['Pick up the precision screwdriver, then tap the cover.'], 'why' => 'Keep the screws in the order they came out: they are often different lengths.'],
        ['id' => 'battery', 'type' => 'tap', 'target' => 'battery', 'critical' => true, 'prompt' => 'Disconnect the battery before you touch anything else.', 'sets' => ['battery' => 'disconnected'], 'outcome' => 'LPR-2.4',
            'hints' => ['The white connector at the edge of the battery.'], 'why' => 'The battery still powers the board with the charger out. A slip can short it.',
            'wrong' => [['on' => 'heatsink', 'effect' => 'spark', 'message' => 'The battery is still connected. Disconnect it before you take anything out.'], ['on' => 'ssd-old', 'effect' => 'spark', 'message' => 'The battery is still connected. Disconnect it before you take anything out.'], ['on' => 'fan', 'effect' => 'spark', 'message' => 'The battery is still connected. Disconnect it before you touch the fan.']]],
    ];

    /** Closing up and proving it works. */
    private const CLOSE_UP = [
        ['id' => 'reconnect', 'type' => 'tap', 'target' => 'battery', 'prompt' => 'Reconnect the battery.', 'sets' => ['battery' => 'connected'], 'outcome' => 'LPR-2.2', 'hints' => ['The white connector.'], 'why' => 'The battery goes back last, once every part is in.'],
        ['id' => 'close', 'type' => 'place', 'target' => 'screwdriver', 'slot' => 'bottom-panel', 'prompt' => 'Put the cover back and screw it down.', 'sets' => ['bottom-panel' => 'closed'], 'outcome' => 'LPR-2.2', 'hints' => ['Screwdriver, then the cover.'], 'why' => 'Every screw back in its own hole: a long screw in a short hole can pierce the battery.'],
        ['id' => 'upright', 'type' => 'tap', 'target' => 'laptop-lid', 'prompt' => 'Turn it the right way up and open the lid.', 'sets' => ['laptop-lid' => 'open'], 'outcome' => 'LPR-2.2', 'hints' => ['Tap the laptop.'], 'why' => 'Now test it as the customer will use it.'],
        ['id' => 'plug', 'type' => 'tap', 'target' => 'charger', 'prompt' => 'Plug the charger back in.', 'sets' => ['charger' => 'in'], 'outcome' => 'LPR-7.3', 'hints' => ['The charger brick.'], 'why' => 'Test on charge, the way most people use it.'],
    ];

    /** @var list<array{code: string, title: string, summary: string, minutes: int, weight: int, outcomes: list<string>, content: array<string, mixed>}> */
    public const ALL = [
        [
            'code' => 'LPR-S01', 'title' => 'A laptop that overheats and shuts down', 'minutes' => 12, 'weight' => 2, 'outcomes' => ['LPR-1.3', 'LPR-2.2', 'LPR-2.4', 'LPR-4.2', 'LPR-7.3'],
            'summary' => 'Prove the overheating, open the laptop safely, then clean or replace the fan and renew the thermal paste. Two different causes.',
            'content' => ['scene' => 'laptop-bench', 'pass_mark' => 70,
                'job' => ['minutes' => 12, 'customer' => 'Lerato’s laptop gets very hot and switches itself off in the middle of video calls.'],
                'variants' => [['id' => 'dust', 'label' => 'Fan clogged with dust', 'start' => []], ['id' => 'dead', 'label' => 'Fan bearing has failed', 'start' => []]],
                'steps' => [
                    ['id' => 'test', 'type' => 'tap', 'target' => 'laptop-power', 'prompt' => 'Start the laptop and watch the temperature.', 'sets' => ['laptop-power' => 'on', 'screen' => 'ok'], 'outcome' => 'LPR-1.3',
                        'hints' => ['The power button above the keyboard.'], 'why' => 'See the fault for yourself before you take anything apart.',
                        'wrong' => [['on' => '*', 'effect' => 'none', 'message' => 'Check the complaint first: switch it on and watch it.']]],
                    ['id' => 'listendust', 'type' => 'choose', 'only' => ['dust'], 'prompt' => 'It reaches 96 °C doing nothing. The fan roars, but hardly any air comes out of the vent. What is most likely?', 'answer' => 0, 'outcome' => 'LPR-4.2',
                        'options' => ['Dust is blocking the fan and the heat sink fins.', 'The battery is faulty.', 'It has a virus.'],
                        'hints' => ['The fan works hard but moves no air.'], 'why' => 'A loud fan with weak airflow means the path is blocked, usually by dust and pet hair.',
                        'wrong' => [['on' => '*', 'effect' => 'none', 'message' => 'The fan is trying hard and no air comes out. Something is blocking the air.']]],
                    ['id' => 'listendead', 'type' => 'choose', 'only' => ['dead'], 'prompt' => 'It reaches 96 °C doing nothing, and the fan makes no sound at all. What is most likely?', 'answer' => 0, 'outcome' => 'LPR-4.2',
                        'options' => ['The fan has failed and must be replaced.', 'It just needs a software update.', 'The room is too warm.'],
                        'hints' => ['Listen: a hot laptop with a silent fan.'], 'why' => 'A hot laptop with a silent fan means the fan is not turning.',
                        'wrong' => [['on' => '*', 'effect' => 'none', 'message' => 'At 96 °C the fan should be at full speed. Silence means it is not turning.']]],
                    ...self::OPEN_UP,
                    ['id' => 'blow', 'type' => 'tap', 'target' => 'air-can', 'only' => ['dust'], 'prompt' => 'Blow the dust out of the fan and fins, holding the blades still.', 'sets' => ['fan' => 'clean'], 'outcome' => 'LPR-4.2',
                        'hints' => ['The blue can of compressed air.'], 'why' => 'Hold the blades with a plastic tool: compressed air can spin a fan fast enough to damage it.'],
                    ['id' => 'fanout', 'type' => 'tap', 'target' => 'fan', 'only' => ['dead'], 'prompt' => 'Unplug and lift out the dead fan.', 'sets' => ['fan' => 'out'], 'outcome' => 'LPR-4.2',
                        'hints' => ['The round fan at the back corner.'], 'why' => 'Unplug its little cable first, then lift it out.'],
                    ['id' => 'fanin', 'type' => 'place', 'target' => 'fan-new', 'slot' => 'fan', 'only' => ['dead'], 'prompt' => 'Fit the new fan and plug it in.', 'sets' => ['fan-new' => 'in', 'fan' => 'clean'], 'outcome' => 'LPR-4.2',
                        'hints' => ['Pick up the new fan from the mat, then tap the empty fan bay.'], 'why' => 'Use the fan made for this model: the size and the plug must match.'],
                    ['id' => 'lift', 'type' => 'tap', 'target' => 'heatsink', 'prompt' => 'Lift off the copper heat pipe.', 'sets' => ['heatsink' => 'off'], 'outcome' => 'LPR-4.2',
                        'hints' => ['The copper pipe from the fan to the processor.'], 'why' => 'Old paste goes hard and stops heat getting from the processor to the pipe.'],
                    ['id' => 'clean', 'type' => 'tap', 'target' => 'iso', 'prompt' => 'Clean the old paste off the processor and the plate.', 'sets' => ['paste' => 'cleaned'], 'outcome' => 'LPR-4.2',
                        'hints' => ['Isopropyl alcohol on the lint-free cloth.'], 'why' => 'New paste on top of old leaves air gaps, and the laptop runs hot again.',
                        'wrong' => [['on' => 'paste-tube', 'effect' => 'none', 'message' => 'Never put new paste on top of old. Clean it off first.']]],
                    ['id' => 'paste', 'type' => 'tap', 'target' => 'paste-tube', 'prompt' => 'Put a small dot of new paste on the processor.', 'sets' => ['paste' => 'new'], 'outcome' => 'LPR-4.2',
                        'hints' => ['The grey syringe.'], 'why' => 'A pea-sized dot spreads thin when the pipe goes on. Too much paste insulates.'],
                    ['id' => 'refit', 'type' => 'tap', 'target' => 'heatsink', 'prompt' => 'Put the heat pipe back on and tighten its screws evenly.', 'sets' => ['heatsink' => 'on'], 'outcome' => 'LPR-2.2',
                        'hints' => ['The copper pipe on the mat.'], 'why' => 'Tighten crosswise, a little at a time, so the plate sits flat.'],
                    ...self::CLOSE_UP,
                    ['id' => 'prove', 'type' => 'tap', 'target' => 'laptop-power', 'prompt' => 'Start it and run a stress test. Watch the temperature.', 'sets' => ['laptop-power' => 'on', 'screen' => 'ok', 'temp' => 'ok'], 'outcome' => 'LPR-7.3',
                        'hints' => ['The power button.'], 'why' => 'Prove the fix under load: the temperature should stay well below the limit.'],
                    ['id' => 'advise', 'type' => 'choose', 'prompt' => 'Lerato collects it. What do you tell her?', 'answer' => 0, 'outcome' => 'LPR-7.3',
                        'options' => ['It was overheating because the cooling was blocked or failed. It now runs cool under load. Use it on a hard surface, not a bed or duvet, so the vents can breathe.', 'All fixed, bye.', 'Buy a new laptop next time.'],
                        'hints' => ['Explain the fix and how to stop it happening again.'], 'why' => 'Plain words and one useful tip stop the fault coming back, and bring her back to you.',
                        'wrong' => [['on' => '*', 'effect' => 'customer', 'message' => 'Lerato does not know what was wrong or how to avoid it.']]],
                ]],
        ],
        [
            'code' => 'LPR-S02', 'title' => 'A faster laptop without losing the thesis', 'minutes' => 12, 'weight' => 2, 'outcomes' => ['LPR-1.2', 'LPR-2.1', 'LPR-2.2', 'LPR-2.4', 'LPR-3.3', 'LPR-7.3', 'LPR-7.4'],
            'summary' => 'Back up and check the customer’s files first, swap the old drive for an SSD, bring the files back, and deal with the old drive safely.',
            'content' => ['scene' => 'laptop-bench', 'pass_mark' => 70, 'variants' => [],
                'job' => ['minutes' => 12, 'customer' => 'Sipho’s laptop takes five minutes to start. He wants it faster, and his thesis is on it: due next week.'],
                'steps' => [
                    ['id' => 'start', 'type' => 'tap', 'target' => 'laptop-power', 'prompt' => 'Start the laptop so you can back up his files.', 'sets' => ['laptop-power' => 'on', 'screen' => 'ok'], 'outcome' => 'LPR-1.2',
                        'hints' => ['The power button.'], 'why' => 'The files come off the old drive while it still works.',
                        'wrong' => [['on' => 'bottom-panel', 'effect' => 'none', 'message' => 'Back up first. Opening it comes later.'], ['on' => 'screwdriver', 'effect' => 'none', 'message' => 'Back up first. Opening it comes later.']]],
                    ['id' => 'copy', 'type' => 'tap', 'target' => 'backup', 'critical' => true, 'prompt' => 'Plug in the backup drive and copy his files (he agreed on the job card).', 'sets' => ['backup' => 'plugged'], 'outcome' => 'LPR-1.2',
                        'hints' => ['The black drive on the mat.'], 'why' => 'A drive swap wipes everything. His thesis must be safe before you touch the old drive.'],
                    ['id' => 'verify', 'type' => 'choose', 'prompt' => 'The copy says “complete”. How do you know the backup really worked?', 'answer' => 0, 'sets' => ['backup' => 'done'], 'outcome' => 'LPR-1.2',
                        'options' => ['Open a few files from the backup, including the thesis, and compare the folder sizes.', '“Complete” means it worked.', 'Ask Sipho to check it next week.'],
                        'hints' => ['Open something from the backup itself.'], 'why' => 'A backup is only real once you have opened files from it.',
                        'wrong' => [['on' => 'option:1', 'effect' => 'none', 'message' => 'Copies can finish with errors or miss open files. Check by opening files from the backup.'], ['on' => 'option:2', 'effect' => 'customer', 'message' => 'By next week the old drive is gone. Check it now.']]],
                    ...self::OPEN_UP,
                    ['id' => 'oldout', 'type' => 'tap', 'target' => 'ssd-old', 'prompt' => 'Undo the small screw and slide the old drive out of its slot.', 'sets' => ['ssd-old' => 'out', 'm2-slot' => 'empty'], 'outcome' => 'LPR-2.1',
                        'hints' => ['The red drive next to the memory.'], 'why' => 'Lift the end a little and slide it out at an angle: never force it.'],
                    ['id' => 'newin', 'type' => 'place', 'target' => 'ssd-new', 'slot' => 'm2-slot', 'prompt' => 'Fit the new SSD and screw it down.', 'sets' => ['ssd-new' => 'in', 'm2-slot' => 'full'], 'outcome' => 'LPR-2.1',
                        'hints' => ['Pick up the blue SSD from the mat, then tap the M.2 slot.'], 'why' => 'Check it is the right type and length (for example M.2 2280 NVMe) before you buy.'],
                    ...self::CLOSE_UP,
                    ['id' => 'boot', 'type' => 'tap', 'target' => 'laptop-power', 'prompt' => 'Start it from the new SSD (the operating system is already installed).', 'sets' => ['laptop-power' => 'on', 'screen' => 'ok'], 'outcome' => 'LPR-2.1',
                        'hints' => ['The power button.'], 'why' => 'It should now start in seconds, not minutes.'],
                    ['id' => 'restore', 'type' => 'choose', 'prompt' => 'Windows is running. What next?', 'answer' => 0, 'outcome' => 'LPR-3.3',
                        'options' => ['Copy his files back from the backup and ask Sipho to open his thesis before he leaves.', 'Give it back: he can copy his files himself.', 'Delete the backup to save space.'],
                        'hints' => ['He came in with his files; he leaves with them.'], 'why' => 'The job includes his data. He checks it, so there is no argument later.',
                        'wrong' => [['on' => 'option:2', 'effect' => 'customer', 'message' => 'Keep the backup until he has checked everything: it is the only other copy of his thesis.'], ['on' => 'option:1', 'effect' => 'customer', 'message' => 'Sipho paid for a working laptop with his files on it.']]],
                    ['id' => 'olddrive', 'type' => 'choose', 'prompt' => 'What happens to the old drive?', 'answer' => 0, 'outcome' => 'LPR-7.4',
                        'options' => ['Offer it back to Sipho, or with his signed consent wipe it securely or destroy it, and record which.', 'Sell it as second-hand.', 'Throw it in the general bin.'],
                        'hints' => ['His personal data is still on it.'], 'why' => 'POPIA: his personal data is still on that drive. It goes back to him or is destroyed properly, and e-waste goes to a registered recycler.',
                        'wrong' => [['on' => '*', 'effect' => 'none', 'message' => 'Sipho’s personal data is still on that drive.']]],
                ]],
        ],
        [
            'code' => 'LPR-S03', 'title' => 'A laptop with tea spilled on it', 'minutes' => 6, 'weight' => 1, 'outcomes' => ['LPR-1.1', 'LPR-1.2', 'LPR-7.1', 'LPR-7.2'],
            'summary' => 'Book in a laptop after a spill: what to do (and not do) straight away, the data risk, an honest repair or replace quote, and a job card.',
            'content' => ['scene' => 'shop-counter', 'voice' => 'female', 'pass_mark' => 70, 'variants' => [],
                'job' => ['minutes' => 6, 'customer' => 'Ayesha spilled sweet tea on her laptop an hour ago. It is still on, and she has a presentation tomorrow.'],
                'steps' => [
                    ['id' => 'greet', 'type' => 'choose', 'moment' => 'greet', 'line' => 'Please help! I spilled tea on my laptop. It’s still working… sort of.', 'prompt' => 'Greet Ayesha.', 'answer' => 0, 'outcome' => 'LPR-1.1',
                        'options' => ['Hi, welcome. Let’s act quickly: may I switch it off for you right now?', 'Ag, liquid damage is always bad news.', 'Leave it here and come back tomorrow.'],
                        'why' => 'Calm and quick: every minute it stays on, the sugar and current corrode the board.', 'hints' => ['Welcome her, and act fast.'],
                        'wrong' => [['on' => '*', 'effect' => 'customer', 'message' => 'Ayesha is upset, and the laptop is still running wet.']]],
                    ['id' => 'poweroff', 'type' => 'choose', 'moment' => 'comply', 'critical' => true, 'line' => 'Should I try to charge it? The battery is low.', 'prompt' => 'What do you do first?', 'answer' => 0, 'outcome' => 'LPR-1.1',
                        'options' => ['Switch it off, unplug it, and don’t charge or switch it on again until it has been opened, cleaned and dried.', 'Charge it so it doesn’t die.', 'Dry it with a hair dryer.'],
                        'why' => 'Power through a wet board causes shorts and corrosion. A hair dryer pushes liquid deeper and can melt parts.', 'hints' => ['No power until it is clean and dry.'],
                        'wrong' => [['on' => 'option:1', 'effect' => 'spark', 'message' => 'Charging a wet laptop can short the board and turn a cheap clean into a dead board.'], ['on' => 'option:2', 'effect' => 'none', 'message' => 'Heat pushes the liquid deeper and can warp parts.']]],
                    ['id' => 'record', 'type' => 'choose', 'moment' => 'verify', 'line' => 'OK. What happens now?', 'prompt' => 'Book it in.', 'answer' => 0, 'outcome' => 'LPR-1.1',
                        'options' => ['Record the make, model, serial number, the charger and bag she leaves, and what happened: sweet tea, about an hour ago, still on.', 'Write “laptop, wet”.', 'Nothing needs writing down.'],
                        'why' => 'What liquid and how long tell the technician what to look for. Accessories listed means nothing goes missing.', 'hints' => ['What, which one, and what she leaves with you.'],
                        'wrong' => [['on' => '*', 'effect' => 'none', 'message' => 'The technician needs the details, and so does the shop if there is a dispute.']]],
                    ['id' => 'data', 'type' => 'choose', 'moment' => 'empathise', 'line' => 'My presentation for tomorrow is on it. Will I lose it?', 'prompt' => 'Her data:', 'answer' => 0, 'outcome' => 'LPR-1.2',
                        'options' => ['The drive is usually fine. We can take your files off first, with your written permission, so you can work from another computer tomorrow.', 'Data is never lost.', 'It’s probably gone.'],
                        'why' => 'Honest about the risk, a practical plan for tomorrow, and her consent before you touch her files (POPIA).', 'hints' => ['Be honest, offer a plan, ask permission.'],
                        'wrong' => [['on' => 'option:1', 'effect' => 'customer', 'message' => 'You can’t promise that. If the drive is damaged, she will feel misled.'], ['on' => 'option:2', 'effect' => 'customer', 'message' => 'Guessing the worst frightens her for no reason.']]],
                    ['id' => 'quote', 'type' => 'choose', 'moment' => 'resolve', 'line' => 'How much will this cost?', 'prompt' => 'Agree the next step and the cost.', 'answer' => 0, 'outcome' => 'LPR-7.1',
                        'options' => ['A diagnosis and clean is R450, ready tomorrow at 10. If the board is damaged, I’ll call you with a repair price, or tell you honestly if replacing it makes more sense.', 'Probably a new laptop.', 'We’ll see.'],
                        'why' => 'A fixed first step, a time, and an honest repair-or-replace call: no surprise bill.', 'hints' => ['First step, price, time, and what happens if it is worse.'],
                        'wrong' => [['on' => '*', 'effect' => 'customer', 'message' => 'She can’t decide without a price and a plan.']]],
                    ['id' => 'card', 'type' => 'choose', 'moment' => 'close', 'line' => 'OK, please go ahead.', 'prompt' => 'Finish the booking.', 'answer' => 0, 'outcome' => 'LPR-7.2',
                        'options' => ['She signs the job card with her consent for the data copy, gets a copy with the job number, and we’ll message her with updates.', 'Thanks, bye.', 'Write her number on the laptop.'],
                        'why' => 'Her signature records what she agreed; updates keep her trust.', 'hints' => ['What does she take home?'],
                        'wrong' => [['on' => '*', 'effect' => 'customer', 'message' => 'Ayesha leaves with nothing to show the laptop is with you.']]],
                ]],
        ],
    ];

    public const TASKS = [['LPR-P01', 'Fix an overheating laptop', 'LPR-S01'], ['LPR-P02', 'Upgrade to an SSD and keep the data', 'LPR-S02']];
}
