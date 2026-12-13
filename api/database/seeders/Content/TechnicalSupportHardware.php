<?php

declare(strict_types=1);

namespace Database\Seeders\Content;

/**
 * Sprint C3b: two Hardware jobs on the PC bench, each with two possible causes, so learners diagnose before they
 * replace. Written by Mayura Consultancy Services; published for the pilot with no subject-expert review on record
 * (the experts validate them with the V1 review tools).
 *
 * Choice steps: the right answer is written first (index 0); the app shuffles the order for learners.
 */
final class TechnicalSupportHardware
{
    public const FAMILIES = [];

    public const LESSONS = [];

    public const TESTS = [];

    /** Opening the PC safely (both jobs). */
    private const OPEN = [
        ['id' => 'wall', 'type' => 'tap', 'target' => 'wall-switch', 'critical' => true, 'prompt' => 'Shut down, then switch off at the wall.', 'sets' => ['wall-switch' => 'off', 'monitor' => 'off'], 'outcome' => 'TS-2.3',
            'hints' => ['The red switch on the socket.'], 'why' => 'Never open a PC that has power.'],
        ['id' => 'unplug', 'type' => 'tap', 'target' => 'psu-cable', 'prompt' => 'Unplug the power cable at the back.', 'sets' => ['psu-cable' => 'loose'], 'outcome' => 'TS-2.3',
            'hints' => ['The thick black cable at the back.'], 'why' => 'A plugged-in power supply still holds mains power.'],
        ['id' => 'strap', 'type' => 'tap', 'target' => 'strap', 'prompt' => 'Put on the antistatic wrist strap and clip it to the case.', 'sets' => ['strap' => 'on'], 'outcome' => 'TS-2.3',
            'hints' => ['The strap with the green coiled lead.'], 'why' => 'Static you cannot feel can kill a graphics card or memory.'],
        ['id' => 'panel', 'type' => 'place', 'target' => 'screwdriver', 'slot' => 'case-panel', 'prompt' => 'Take the screwdriver, undo the thumb screws and slide off the side panel.', 'sets' => ['case-panel' => 'open'], 'outcome' => 'TS-2.3',
            'hints' => ['The screwdriver, then the side of the case.'], 'why' => 'Screws go on the mat so none are lost inside the case.'],
    ];

    /** Closing up and powering on (both jobs). */
    private const CLOSE = [
        ['id' => 'close', 'type' => 'tap', 'target' => 'case-panel', 'prompt' => 'Slide the side panel back on.', 'sets' => ['case-panel' => 'closed'], 'outcome' => 'TS-2.3',
            'hints' => ['The panel on the desk.'], 'why' => 'Airflow needs the panel on, and fingers stay out of the fans.'],
        ['id' => 'replug', 'type' => 'tap', 'target' => 'psu-cable', 'prompt' => 'Plug the power cable back in.', 'sets' => ['psu-cable' => 'in'], 'outcome' => 'TS-2.3',
            'hints' => ['The cable at the back.'], 'why' => 'Power only once the case is closed.'],
        ['id' => 'on', 'type' => 'tap', 'target' => 'wall-switch', 'prompt' => 'Switch on at the wall.', 'sets' => ['wall-switch' => 'on'], 'outcome' => 'TS-2.3',
            'hints' => ['The socket switch.'], 'why' => 'Now it is safe to power up.'],
    ];

    /** @return list<array<string, mixed>> */
    public static function scenarios(): array
    {
        return [self::diesUnderLoad(), self::upgrade(), self::laptopMemory()];
    }

    /**
     * 13 Dec 2026: a laptop memory upgrade on the laptop bench, with the MCS-made SO-DIMM model. Two cases: a free slot
     * (add a stick), or both slots full (swap the small stick for the bigger one). Checking compatibility comes first.
     *
     * @return array<string, mixed>
     */
    private static function laptopMemory(): array
    {
        return [
            'code' => 'TS-S34', 'title' => 'More memory for a slow laptop', 'summary' => 'A field laptop crawls with only 8 GB. Check what memory it takes, then fit an 8 GB SO-DIMM safely and prove the upgrade worked.', 'minutes' => 10, 'weight' => 1,
            'family' => Showcase3d::FAMILY, 'difficulty' => 'medium', 'outcomes' => ['TS-2.1', 'TS-2.3', 'TS-2.4'],
            'content' => ['scene' => 'laptop-bench', 'pass_mark' => 70,
                'variants' => [
                    ['id' => 'free', 'label' => 'One memory slot free', 'start' => ['ram-b' => 'empty', 'ram-new' => 'bench']],
                    ['id' => 'full', 'label' => 'Both slots full with 4 GB sticks', 'start' => ['ram-new' => 'bench']],
                ],
                'job' => ['minutes' => 10, 'customer' => 'Sizwe, a field technician: his laptop freezes when he has the job app, maps and email open. The spares shelf has an 8 GB DDR4-3200 SO-DIMM.'],
                'steps' => [
                    ['id' => 'look', 'type' => 'tap', 'target' => 'laptop-power', 'prompt' => 'Switch the laptop on and open Task Manager to see the memory in use.', 'sets' => ['laptop-power' => 'on', 'screen' => 'ok'], 'outcome' => 'TS-2.1',
                        'hints' => ['The power button above the keyboard.'], 'why' => 'Prove the cause before you open anything.'],
                    ['id' => 'cause', 'type' => 'choose', 'prompt' => 'Memory shows 94% in use with his three apps open, and the disk light flickers non-stop. What does that tell you?', 'answer' => 0, 'outcome' => 'TS-2.1',
                        'options' => ['It has run out of memory and is swapping to the disk: more RAM will help', 'The screen is faulty', 'It has a virus, so reinstall Windows', 'The battery is weak'],
                        'hints' => ['Nearly all memory in use, and the disk working hard.'], 'why' => 'When memory is full, Windows uses the much slower disk instead.'],
                    ['id' => 'fits', 'type' => 'choose', 'prompt' => 'Before opening it, how do you know the 8 GB stick on the shelf will work in this laptop?', 'answer' => 0, 'outcome' => 'TS-2.4',
                        'options' => ['Check the laptop’s model specs: DDR4 SO-DIMM, 3200 MHz, and the most memory it supports', 'Any memory stick will fit', 'Desktop memory is the same, just longer'],
                        'hints' => ['Laptops take the short SO-DIMM, and each model has limits.'], 'why' => 'The wrong type won’t fit or won’t start; the specs tell you before you waste a part.'],
                    ['id' => 'off', 'type' => 'tap', 'target' => 'laptop-power', 'prompt' => 'Shut the laptop down properly.', 'sets' => ['laptop-power' => 'off', 'screen' => 'off'], 'outcome' => 'TS-2.3',
                        'hints' => ['The power button.'], 'why' => 'Never open a laptop that is on or asleep.'],
                    ['id' => 'unplug', 'type' => 'tap', 'target' => 'charger', 'prompt' => 'Unplug the charger.', 'sets' => ['charger' => 'out'], 'outcome' => 'TS-2.3',
                        'hints' => ['The black charger brick.'], 'why' => 'No power in, while you work inside.'],
                    ['id' => 'flip', 'type' => 'tap', 'target' => 'laptop-lid', 'prompt' => 'Close the lid and turn the laptop over on the mat.', 'sets' => ['laptop-lid' => 'closed'], 'outcome' => 'TS-2.3',
                        'hints' => ['The lid.'], 'why' => 'The memory is under the bottom cover.'],
                    ['id' => 'strap', 'type' => 'tap', 'target' => 'strap', 'prompt' => 'Put on the antistatic strap.', 'sets' => ['strap' => 'on'], 'outcome' => 'TS-2.3',
                        'hints' => ['The strap on the mat.'], 'why' => 'Memory chips are easily killed by static you can’t feel.'],
                    ['id' => 'cover', 'type' => 'place', 'target' => 'screwdriver', 'slot' => 'bottom-panel', 'prompt' => 'Take the Phillips screwdriver, undo the cover screws and lift the bottom cover off.', 'sets' => ['bottom-panel' => 'open'], 'outcome' => 'TS-2.3',
                        'hints' => ['The blue screwdriver, then the cover.'], 'why' => 'Keep the screws in order on the mat.'],
                    ['id' => 'disc', 'type' => 'tap', 'target' => 'battery', 'critical' => true, 'prompt' => 'Disconnect the battery connector first.', 'sets' => ['battery' => 'disconnected'], 'outcome' => 'TS-2.3',
                        'hints' => ['The white connector at the edge of the battery.'], 'why' => 'The battery still powers the board, even when the laptop is off.'],
                    // Both slots full: take the 4 GB stick out of slot B first.
                    ['id' => 'release', 'type' => 'tap', 'target' => 'ram-b', 'only' => ['full'], 'prompt' => 'Both slots are full with 4 GB sticks. Spread the two clips on slot B and lift that stick out at an angle.', 'sets' => ['ram-b' => 'empty'], 'outcome' => 'TS-2.3',
                        'hints' => ['The second memory stick.'], 'why' => 'Swapping a 4 GB for the 8 GB gives 12 GB; keep the old stick in an antistatic bag.'],
                    ['id' => 'fit', 'type' => 'place', 'target' => 'ram-new', 'slot' => 'ram-b', 'prompt' => 'Hold the new stick by its edges, line its notch up with the slot, push it in at an angle, then press it down until both clips click.', 'sets' => ['ram-b' => 'in', 'ram-new' => 'in'], 'outcome' => 'TS-2.3',
                        'hints' => ['The green stick on the mat, then the empty slot.'], 'why' => 'The notch only lines up one way; a stick that is not clipped in won’t be seen.'],
                    ['id' => 'reconnect', 'type' => 'tap', 'target' => 'battery', 'prompt' => 'Reconnect the battery.', 'sets' => ['battery' => 'connected'], 'outcome' => 'TS-2.3',
                        'hints' => ['The connector.'], 'why' => 'Straight in, no angle.'],
                    ['id' => 'shut', 'type' => 'tap', 'target' => 'bottom-panel', 'prompt' => 'Refit the bottom cover and every screw.', 'sets' => ['bottom-panel' => 'closed'], 'outcome' => 'TS-2.3',
                        'hints' => ['The cover on the mat.'], 'why' => 'Each screw back in its own hole.'],
                    ['id' => 'open', 'type' => 'tap', 'target' => 'laptop-lid', 'prompt' => 'Turn it back over and open the lid.', 'sets' => ['laptop-lid' => 'open'], 'outcome' => 'TS-2.3',
                        'hints' => ['The laptop.'], 'why' => 'Now prove it.'],
                    ['id' => 'charge', 'type' => 'tap', 'target' => 'charger', 'prompt' => 'Plug the charger back in.', 'sets' => ['charger' => 'in'], 'outcome' => 'TS-2.3',
                        'hints' => ['The charger brick.'], 'why' => 'The first start after new memory can take longer; don’t let it die.'],
                    ['id' => 'test', 'type' => 'tap', 'target' => 'laptop-power', 'prompt' => 'Switch on and open Task Manager again.', 'sets' => ['laptop-power' => 'on', 'screen' => 'ok'], 'outcome' => 'TS-2.1',
                        'hints' => ['The power button.'], 'why' => 'The proof is in what Windows sees.'],
                    ['id' => 'prove', 'type' => 'choose', 'prompt' => 'What do you check before you hand it back to Sizwe?', 'answer' => 0, 'outcome' => 'TS-2.1',
                        'options' => ['Task Manager shows the new total, his three apps run together without freezing, and you record the upgrade on the ticket and asset register', 'That the laptop switches on', 'Nothing: new memory always works'],
                        'hints' => ['Check what he complained about, and write it down.'], 'why' => 'Test against the original problem, and keep the asset record true.'],
                ]],
        ];
    }

    /** @return array<string, mixed> */
    private static function diesUnderLoad(): array
    {
        return [
            'code' => 'TS-S28', 'title' => 'The PC that dies under load', 'summary' => 'It switches off the moment a design job starts. Find out why before you buy anything: check the leads, then test with a known-good power supply.', 'minutes' => 12, 'weight' => 2,
            'family' => Showcase3d::FAMILY, 'difficulty' => 'tough', 'outcomes' => ['TS-2.2', 'TS-2.3', 'TS-1.3'],
            'content' => ['scene' => 'pc-bench', 'pass_mark' => 70,
                'variants' => [
                    ['id' => 'weak', 'label' => 'Power supply too weak for the graphics card', 'start' => ['psu-new' => 'bench']],
                    ['id' => 'lead', 'label' => 'Graphics card power lead half out', 'start' => ['psu-new' => 'bench', 'gpu-power' => 'loose']],
                ],
                'job' => ['minutes' => 12, 'customer' => 'Thabo in the design office: his PC switches itself off as soon as he renders a 3D drawing. Word and email are fine. The IT spares shelf has a tested 650 W power supply.'],
                'steps' => [
                    ['id' => 'start', 'type' => 'tap', 'target' => 'pc-power', 'prompt' => 'Start the PC.', 'sets' => ['monitor' => 'ok'], 'outcome' => 'TS-2.2',
                        'hints' => ['The round button on the front of the case.'], 'why' => 'See it work normally first.'],
                    ['id' => 'load', 'type' => 'tap', 'target' => 'monitor', 'prompt' => 'Start the graphics stress test on the screen, as Thabo’s render would.', 'sets' => ['monitor' => 'stress'], 'outcome' => 'TS-2.2',
                        'hints' => ['Tap the screen.'], 'why' => 'Reproduce the fault under the same load before you change anything.'],
                    ['id' => 'dies', 'type' => 'choose', 'prompt' => 'Ten seconds in, the screen goes black and the PC switches off: no blue screen, no beeps. What is most likely?', 'answer' => 0, 'outcome' => 'TS-2.2', 'sets' => ['monitor' => 'off'],
                        'options' => ['Power: the graphics card draws far more under load, and the supply or its lead can’t deliver it', 'Windows needs updating', 'The monitor cable is loose', 'The memory is faulty'],
                        'hints' => ['It only fails when the graphics card works hard.'], 'why' => 'A sudden switch-off under load, with no error, points at power, not software.'],
                    ...self::OPEN,
                    ['id' => 'look', 'type' => 'choose', 'prompt' => 'Before you swap anything, what do you check first inside the case?', 'answer' => 0, 'outcome' => 'TS-2.2',
                        'options' => ['That the graphics card’s 8-pin power lead is pushed fully home', 'The CPU temperature', 'The colour of the cables'],
                        'hints' => ['The simple, free things first.'], 'why' => 'A half-seated lead makes the same fault as a weak supply, and costs nothing to fix.'],
                    // Cause 1: the lead is fine; the 400 W supply is too small for the card: substitute a known-good one.
                    ['id' => 'seated', 'type' => 'choose', 'only' => ['weak'], 'prompt' => 'The 8-pin lead is fully home. The supply’s label says 400 W; the graphics card asks for at least 550 W. What now?', 'answer' => 0, 'outcome' => 'TS-2.2',
                        'options' => ['Swap in the tested 650 W supply from the spares shelf and test under load before ordering anything', 'Order a new graphics card', 'Lower the screen brightness'],
                        'hints' => ['Substitution: prove the cause with a part you know is good.'], 'why' => 'A known-good part proves the cause before money is spent.'],
                    ['id' => 'out', 'type' => 'tap', 'target' => 'psu', 'only' => ['weak'], 'prompt' => 'Unplug the supply’s leads from the board, the card and the drive, undo its four screws at the back and lift it out.', 'sets' => ['psu' => 'out'], 'outcome' => 'TS-2.3',
                        'hints' => ['The power supply at the bottom of the case.'], 'why' => 'Unplug every lead first; never pull a supply out by its cables.'],
                    ['id' => 'fit', 'type' => 'place', 'target' => 'psu-new', 'slot' => 'psu-bay', 'only' => ['weak'], 'prompt' => 'Put the 650 W supply in the bay, fan down, screw it in and reconnect the board, card and drive leads.', 'sets' => ['psu-new' => 'in', 'gpu-power' => 'in'], 'outcome' => 'TS-2.3',
                        'hints' => ['The tested supply beside the monitor, then the empty bay.'], 'why' => 'Fan down, so it breathes through the case floor.'],
                    // Cause 2: the lead was half out: reseat it; no new part.
                    ['id' => 'loose', 'type' => 'tap', 'target' => 'gpu-power', 'only' => ['lead'], 'prompt' => 'The 8-pin lead is half out of the card. Push it in until the clip clicks.', 'sets' => ['gpu-power' => 'in'], 'outcome' => 'TS-2.3',
                        'hints' => ['The black plug at the end of the graphics card.'], 'why' => 'Under load a half-seated lead can’t carry the current, and the PC protects itself by switching off.'],
                    ...self::CLOSE,
                    ['id' => 'retest', 'type' => 'tap', 'target' => 'pc-power', 'prompt' => 'Start the PC and run the stress test again for ten minutes.', 'sets' => ['monitor' => 'stress'], 'outcome' => 'TS-2.2',
                        'hints' => ['The power button, then watch the screen.'], 'why' => 'Prove the fix under the same load that broke it.'],
                    ['id' => 'notes', 'type' => 'choose', 'only' => ['weak'], 'prompt' => 'It runs for ten minutes without switching off. What goes on the ticket?', 'answer' => 0, 'outcome' => 'TS-1.3',
                        'options' => ['Fault: switched off under load. Cause: 400 W supply too small for the card. Fix: fitted tested 650 W unit, stress-tested 10 min. Old unit labelled for e-waste. Order a 650 W replacement for the spares shelf.', 'Fixed PC.', 'Replaced power supply, all good.'],
                        'hints' => ['Fault, cause, fix, test, and what happens next.'], 'why' => 'The next technician, and the asset register, need the whole story.'],
                    ['id' => 'notesl', 'type' => 'choose', 'only' => ['lead'], 'prompt' => 'It runs for ten minutes without switching off. What goes on the ticket?', 'answer' => 0, 'outcome' => 'TS-1.3',
                        'options' => ['Fault: switched off under load. Cause: graphics card 8-pin lead half out. Fix: reseated until it clicked; stress-tested 10 min. No parts used.', 'Replaced power supply.', 'Fixed PC.'],
                        'hints' => ['Say what you found, not what you expected.'], 'why' => 'No part was used, so none is recorded or charged.'],
                ]],
        ];
    }

    /** @return array<string, mixed> */
    private static function upgrade(): array
    {
        return [
            'code' => 'TS-S29', 'title' => 'A faster PC for the design team', 'summary' => 'Back up with consent, fit a new SSD and graphics card, and prove Windows sees both before you hand it back.', 'minutes' => 14, 'weight' => 2,
            'family' => Showcase3d::FAMILY, 'difficulty' => 'medium', 'outcomes' => ['TS-2.1', 'TS-2.3', 'TS-3.4'],
            'content' => ['scene' => 'pc-bench', 'pass_mark' => 70,
                'variants' => [
                    ['id' => 'clean', 'label' => 'Both parts seen first time', 'start' => ['gpu-new' => 'bench', 'ssd-new' => 'bench', 'drive-bay' => 'empty']],
                    ['id' => 'sata', 'label' => 'SSD missing until its data cable is reseated', 'start' => ['gpu-new' => 'bench', 'ssd-new' => 'bench', 'drive-bay' => 'empty']],
                ],
                'job' => ['minutes' => 14, 'customer' => 'Ms Naidoo, design team lead: the upgrade for her PC is approved: a 1 TB SSD and a GX 4060 graphics card. Her drawings are on the old drive.'],
                'steps' => [
                    ['id' => 'consent', 'type' => 'choose', 'prompt' => 'Before you touch the PC, what do you do about Ms Naidoo’s files?', 'answer' => 0, 'outcome' => 'TS-3.4',
                        'options' => ['Ask her permission, back up her files to the team share, and check the backup opens before you start', 'Nothing: you are not touching the old drive', 'Copy everything to your own USB stick'],
                        'hints' => ['Her data, her consent; and prove the backup works.'], 'why' => 'Upgrades can go wrong; a tested backup made with consent protects her work and you.'],
                    ...self::OPEN,
                    ['id' => 'ssd', 'type' => 'place', 'target' => 'ssd-new', 'slot' => 'drive-bay', 'prompt' => 'Slide the new SSD into the drive cage, label up, and fix it with its four small screws.', 'sets' => ['ssd-new' => 'in', 'drive-bay' => 'full', 'sata-cable' => 'loose'], 'outcome' => 'TS-2.3',
                        'hints' => ['The SSD beside the spares, then the drive cage at the front.'], 'why' => 'A loose drive vibrates and its connectors work free.'],
                    ['id' => 'cables', 'type' => 'tap', 'target' => 'sata-cable', 'prompt' => 'Connect the red SATA data cable to the SSD and to SATA port 1 on the board, then the black SATA power lead from the supply.', 'sets' => ['sata-cable' => 'in'], 'outcome' => 'TS-2.3',
                        'hints' => ['The red and black cables on the drive cage.'], 'why' => 'Data and power: the drive needs both, and each plug fits only one way.'],
                    ['id' => 'lead', 'type' => 'tap', 'target' => 'gpu-power', 'prompt' => 'Unplug the 8-pin power lead from the old graphics card.', 'sets' => ['gpu-power' => 'loose'], 'outcome' => 'TS-2.3',
                        'hints' => ['The black plug at the end of the card.'], 'why' => 'Press the clip; never pull a lead by its wires.'],
                    ['id' => 'oldcard', 'type' => 'tap', 'target' => 'gpu', 'prompt' => 'Undo the bracket screw, press the PCIe slot latch and lift the old card out.', 'sets' => ['gpu' => 'out'], 'outcome' => 'TS-2.3',
                        'hints' => ['The graphics card above the power supply.'], 'why' => 'The latch holds the card; pulling without pressing it breaks the slot.',
                        'wrong' => [['on' => 'pcie-x16', 'effect' => 'none', 'message' => 'Take the old card out first: the slot is still full.']]],
                    ['id' => 'newcard', 'type' => 'place', 'target' => 'gpu-new', 'slot' => 'pcie-x16', 'prompt' => 'Line up the new card with the long PCIe x16 slot and press it in until the latch clicks; screw the bracket.', 'sets' => ['gpu-new' => 'in'], 'outcome' => 'TS-2.3',
                        'hints' => ['The new card on the desk, then the long slot on the board.'], 'why' => 'Fully seated, or the PC won’t see it.'],
                    ['id' => 'power', 'type' => 'tap', 'target' => 'gpu-power', 'prompt' => 'Plug the 8-pin power lead into the new card until the clip clicks.', 'sets' => ['gpu-power' => 'in'], 'outcome' => 'TS-2.3',
                        'hints' => ['The loose black plug.'], 'why' => 'Without its own power the card gives no picture.'],
                    ...self::CLOSE,
                    ['id' => 'boot', 'type' => 'tap', 'target' => 'pc-power', 'only' => ['clean'], 'prompt' => 'Start the PC and open Device Manager.', 'sets' => ['monitor' => 'devices'], 'outcome' => 'TS-2.1',
                        'hints' => ['The power button.'], 'why' => 'Prove Windows sees both new parts before anything else.'],
                    ['id' => 'boots', 'type' => 'tap', 'target' => 'pc-power', 'only' => ['sata'], 'prompt' => 'Start the PC and open Device Manager.', 'sets' => ['monitor' => 'devices-nossd'], 'outcome' => 'TS-2.1',
                        'hints' => ['The power button.'], 'why' => 'Prove Windows sees both new parts before anything else.'],
                    ['id' => 'missing', 'type' => 'choose', 'only' => ['sata'], 'prompt' => 'The graphics card is listed, but the new SSD is not. What first?', 'answer' => 0, 'outcome' => 'TS-2.2',
                        'options' => ['Shut down safely and reseat the SATA data cable at both ends', 'Send the SSD back as faulty', 'Reinstall Windows'],
                        'hints' => ['The cheapest, most likely cause first.'], 'why' => 'A data cable not fully home is the commonest reason a new drive is missing.'],
                    ['id' => 'off2', 'type' => 'tap', 'target' => 'wall-switch', 'only' => ['sata'], 'critical' => true, 'prompt' => 'Shut down and switch off at the wall again.', 'sets' => ['wall-switch' => 'off', 'monitor' => 'off'], 'outcome' => 'TS-2.3',
                        'hints' => ['The socket switch.'], 'why' => 'Power off again before you reach inside.'],
                    ['id' => 'reseat', 'type' => 'tap', 'target' => 'sata-cable', 'only' => ['sata'], 'prompt' => 'Open the side panel and press the red SATA data cable firmly home at the SSD and at the board.', 'sets' => ['sata-cable' => 'in', 'case-panel' => 'open'], 'outcome' => 'TS-2.3',
                        'hints' => ['The red cable at the drive cage.'], 'why' => 'Listen for the small click at each end.'],
                    ['id' => 'again', 'type' => 'tap', 'target' => 'case-panel', 'only' => ['sata'], 'prompt' => 'Close the panel, switch on and check Device Manager again.', 'sets' => ['case-panel' => 'closed', 'wall-switch' => 'on', 'monitor' => 'devices'], 'outcome' => 'TS-2.1',
                        'hints' => ['The side panel.'], 'why' => 'Prove it is fixed, not just changed.'],
                    ['id' => 'data', 'type' => 'choose', 'prompt' => 'Both parts are listed and working. What happens with Ms Naidoo’s files?', 'answer' => 0, 'outcome' => 'TS-3.4',
                        'options' => ['Copy them to the new SSD, open a few with her to check, and keep the old drive untouched until she confirms', 'Format the old drive straight away to save space', 'Leave her files where they are and tell her to move them'],
                        'hints' => ['Nothing is deleted until she says her work is all there.'], 'why' => 'Her confirmation is the only proof the move is complete.'],
                    ['id' => 'record', 'type' => 'choose', 'prompt' => 'Last step before you hand it back?', 'answer' => 0, 'outcome' => 'TS-2.1',
                        'options' => ['Update the asset register (new SSD and card serials; old card to the spares shelf) and close the ticket after she confirms', 'Close the ticket now', 'Nothing: it works'],
                        'hints' => ['The record must match what is in the machine.'], 'why' => 'Audits, warranties and the next technician depend on the register.'],
                ]],
        ];
    }
}
