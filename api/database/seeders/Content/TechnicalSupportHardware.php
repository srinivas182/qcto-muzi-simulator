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
        return [self::diesUnderLoad(), self::upgrade()];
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
