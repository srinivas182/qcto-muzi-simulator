<?php

declare(strict_types=1);

namespace Database\Seeders\Content;

/**
 * R1 "Real workshop": three showcase jobs, one per bench, that use the new hands-on 3D: a Phillips screwdriver that
 * turns screws out, latches that open, a multimeter with a knob, probes and a live reading. Written by Mayura
 * Consultancy Services from common workshop practice; NOT reviewed by a subject expert (published for the pilot).
 *
 * Choice steps: the right answer is written first (index 0); the app shuffles the order for learners.
 */
final class Showcase3d
{
    public const FAMILY = 'Real 3D repairs';

    public const FAMILIES = [];

    public const LESSONS = [];

    public const TESTS = [];

    /** @return list<array<string, mixed>> */
    public static function cellphone(): array
    {
        return [[
            'code' => 'CPR-S26', 'title' => 'The phone with a lifting back', 'summary' => 'Measure a swollen battery with the multimeter, open the phone safely and fit a new battery.', 'minutes' => 12, 'weight' => 1,
            'family' => self::FAMILY, 'difficulty' => 'medium', 'outcomes' => ['CPR-1.1', 'CPR-2.2', 'CPR-3.1', 'CPR-3.3'],
            'content' => ['scene' => 'phone-bench', 'pass_mark' => 70, 'variants' => [],
                'job' => ['minutes' => 12, 'customer' => 'Thabo, a taxi driver, says his phone gets very hot when it charges and the screen is lifting at one corner.'],
                'steps' => [
                    ['id' => 'first', 'type' => 'choose', 'prompt' => 'The screen is lifting and the phone is warm. What do you do first?', 'answer' => 0, 'outcome' => 'CPR-1.1', 'critical' => true,
                        'options' => ['Unplug it, don’t press on the screen, and tell Thabo it is probably a swollen battery', 'Press the screen back down so it closes', 'Charge it to see if it gets hotter'],
                        'hints' => ['A lifting screen usually means something is pushing it up from inside.'], 'why' => 'A swollen lithium battery can catch fire if it is pressed, punctured or charged.'],
                    ['id' => 'poweroff', 'type' => 'tap', 'target' => 'phone-power', 'prompt' => 'Switch the phone off.', 'sets' => ['phone-power' => 'off', 'display' => 'off'], 'outcome' => 'CPR-3.1',
                        'hints' => ['The power button on the side.'], 'why' => 'Never open a phone that is on.'],
                    ['id' => 'strap', 'type' => 'tap', 'target' => 'strap', 'prompt' => 'Put on your antistatic wrist strap.', 'sets' => ['strap' => 'on'], 'outcome' => 'CPR-3.1',
                        'hints' => ['The strap on the mat.'], 'why' => 'Static can kill chips without leaving a mark.'],
                    ['id' => 'warm', 'type' => 'tap', 'target' => 'heat-pad', 'prompt' => 'Warm the screen glue on the heat pad.', 'sets' => ['heat-pad' => 'on'], 'outcome' => 'CPR-3.1',
                        'hints' => ['The pad under the phone.'], 'why' => 'Warm glue lets go without cracking the glass.'],
                    ['id' => 'cup', 'type' => 'place', 'target' => 'suction-cup', 'slot' => 'screen-old', 'prompt' => 'Pick up the suction cup and press it onto the screen near the bottom edge.', 'sets' => ['suction-cup' => 'on'], 'outcome' => 'CPR-3.1',
                        'hints' => ['The blue cup, then the screen.'], 'why' => 'The cup lifts the glass evenly, so you can get a pick under it.'],
                    ['id' => 'pry', 'type' => 'tap', 'target' => 'spudger', 'prompt' => 'Slide the plastic spudger round the edge to cut the glue and lift the screen.', 'sets' => ['screen-old' => 'lifted', 'suction-cup' => 'bench'], 'outcome' => 'CPR-3.1',
                        'hints' => ['The black plastic tool.'], 'why' => 'Plastic can’t short anything; metal near a battery can.',
                        'wrong' => [['on' => 'tweezers', 'effect' => 'spark', 'message' => 'Metal tweezers under the screen can short the battery. Use the plastic spudger.']]],
                    ['id' => 'screwa', 'type' => 'place', 'target' => 'screwdriver', 'slot' => 'screw-short', 'prompt' => 'Take the Phillips screwdriver and turn out the short screw on the shield. It goes in well 1 on the mat.', 'sets' => ['screw-short' => 'tray'], 'outcome' => 'CPR-3.3',
                        'hints' => ['The red screwdriver, then the left screw.'], 'why' => 'Screws go onto the mat in order, so each goes back in its own hole.'],
                    ['id' => 'screwb', 'type' => 'place', 'target' => 'screwdriver', 'slot' => 'screw-long', 'prompt' => 'Now the long screw. Keep it apart from the short one.', 'sets' => ['screw-long' => 'tray'], 'outcome' => 'CPR-3.3',
                        'hints' => ['The right screw.'], 'why' => 'A long screw in the wrong hole goes through the board and kills the phone.'],
                    ['id' => 'shield', 'type' => 'tap', 'target' => 'shield', 'prompt' => 'Lift off the metal connector shield.', 'sets' => ['shield' => 'off'], 'outcome' => 'CPR-3.3',
                        'hints' => ['The silver plate over the connectors.'], 'why' => 'The shield covers the battery and screen connectors.'],
                    ['id' => 'unplug', 'type' => 'tap', 'target' => 'battery-plug', 'critical' => true, 'prompt' => 'Disconnect the battery connector first.', 'sets' => ['battery-plug' => 'disconnected'], 'outcome' => 'CPR-3.1',
                        'hints' => ['The connector marked BATT.'], 'why' => 'Battery off first, every time, before you touch anything else.',
                        'wrong' => [['on' => 'flex-display', 'effect' => 'spark', 'message' => 'Battery first: unplugging the screen on a live board can kill it.']]],
                    ['id' => 'range', 'type' => 'choose', 'prompt' => 'You will measure the battery’s voltage. Which range do you turn the multimeter knob to?', 'answer' => 0, 'outcome' => 'CPR-2.2', 'sets' => ['multimeter' => 'dcv'],
                        'options' => ['V⎓ (DC volts): a battery gives direct current', 'V~ (AC volts)', 'Ω (resistance)', 'A (current)'],
                        'hints' => ['Batteries make DC.'], 'why' => 'On the wrong range you read nonsense, and on amps the probes short the battery.'],
                    ['id' => 'red', 'type' => 'place', 'target' => 'probe-red', 'slot' => 'tp-vbat', 'prompt' => 'Put the red probe on the battery’s + pad (VBAT).', 'sets' => ['probe-red' => 'vbat'], 'outcome' => 'CPR-2.2',
                        'hints' => ['Red probe, then the left gold pad on the battery’s orange flex.'], 'why' => 'Red is +, in the VΩ jack.'],
                    ['id' => 'black', 'type' => 'place', 'target' => 'probe-black', 'slot' => 'tp-gnd', 'prompt' => 'Put the black probe on the − pad (GND) and read the display.', 'sets' => ['probe-black' => 'gnd', 'meter-lcd' => 'high'], 'outcome' => 'CPR-2.2',
                        'hints' => ['Black probe, then the right gold pad.'], 'why' => 'Black is common (ground). Now the meter shows the battery’s voltage.'],
                    ['id' => 'read', 'type' => 'choose', 'prompt' => 'The meter reads 4.46 V. The label says 3.85 V, charge limit 4.40 V. What does it tell you?', 'answer' => 0, 'outcome' => 'CPR-2.2', 'critical' => true,
                        'sets' => ['probe-red' => 'bench', 'probe-black' => 'bench', 'meter-lcd' => 'off', 'multimeter' => 'off'],
                        'options' => ['It is overcharged and swollen: the charging circuit is suspect and the battery must be replaced, not charged again', 'It is fine: higher is better', 'It is flat and needs charging'],
                        'hints' => ['Compare it with the charge limit on the label.'], 'why' => 'Above the charge limit a lithium cell swells and can catch fire.'],
                    ['id' => 'tabs', 'type' => 'tap', 'target' => 'battery-tabs', 'prompt' => 'Pull the yellow stretch tabs slowly to release the battery’s glue.', 'sets' => ['battery-tabs' => 'pulled'], 'outcome' => 'CPR-3.1',
                        'hints' => ['The yellow tabs at the end of the battery.'], 'why' => 'Prying a swollen battery can puncture it; the tabs release it without force.'],
                    ['id' => 'out', 'type' => 'tap', 'target' => 'battery', 'prompt' => 'Lift the battery out without bending it.', 'sets' => ['battery' => 'out'], 'outcome' => 'CPR-3.1',
                        'hints' => ['The battery with the warning label.'], 'why' => 'Bending a lithium battery can start a fire.'],
                    ['id' => 'bin', 'type' => 'place', 'target' => 'battery', 'slot' => 'fire-bin', 'prompt' => 'Put it straight into the fire-safe bin.', 'sets' => ['battery' => 'bin', 'fire-bin' => 'full'], 'outcome' => 'CPR-3.1',
                        'hints' => ['The red bin with sand.'], 'why' => 'A damaged battery can catch fire hours later; the sand smothers it.'],
                    ['id' => 'fit', 'type' => 'tap', 'target' => 'battery-new', 'prompt' => 'Fit the new battery. Check its label says 3.85 V first.', 'sets' => ['battery-new' => 'in'], 'outcome' => 'CPR-3.3',
                        'hints' => ['The new battery on the mat.'], 'why' => 'The wrong voltage can damage the phone or overheat the new battery.'],
                    ['id' => 'replug', 'type' => 'tap', 'target' => 'battery-plug', 'prompt' => 'Press the battery connector back on.', 'sets' => ['battery-plug' => 'connected'], 'outcome' => 'CPR-3.3',
                        'hints' => ['The connector marked BATT.'], 'why' => 'Press straight down until it clicks, never at an angle.'],
                    ['id' => 'close', 'type' => 'tap', 'target' => 'shield', 'prompt' => 'Put the shield back and drive each screw into its own hole.', 'sets' => ['shield' => 'on', 'screw-short' => 'in', 'screw-long' => 'in'], 'outcome' => 'CPR-3.3',
                        'hints' => ['The shield on the mat.'], 'why' => 'Short screw over the board, long screw into the frame.'],
                    ['id' => 'test', 'type' => 'tap', 'target' => 'phone-power', 'prompt' => 'Close the screen and switch the phone on to test it.', 'sets' => ['screen-old' => 'in', 'heat-pad' => 'off', 'phone-power' => 'on', 'display' => 'ok', 'battery' => 'in'], 'outcome' => 'CPR-3.3',
                        'hints' => ['The power button.'], 'why' => 'Test before you hand it back: screen, charging and calls.'],
                ]],
        ]];
    }

    /** @return list<array<string, mixed>> */
    public static function techSupport(): array
    {
        return [[
            'code' => 'TS-S26', 'title' => 'Three beeps and no picture', 'summary' => 'Read the error, open the PC, find the damaged memory stick, release its latches and fit a new one.', 'minutes' => 10, 'weight' => 1,
            'family' => self::FAMILY, 'difficulty' => 'medium', 'outcomes' => ['TS-2.1', 'TS-2.2', 'TS-2.3'],
            'content' => ['scene' => 'pc-bench', 'pass_mark' => 70, 'variants' => [],
                'job' => ['minutes' => 10, 'customer' => 'Ms Pillay at reception: her PC beeps three times when it starts and shows an error.'],
                'steps' => [
                    ['id' => 'start', 'type' => 'tap', 'target' => 'pc-power', 'prompt' => 'Press the power button and watch the screen.', 'sets' => ['monitor' => 'beeps'], 'outcome' => 'TS-2.1',
                        'hints' => ['The round button on the front of the case.'], 'why' => 'See the fault for yourself before you change anything.'],
                    ['id' => 'which', 'type' => 'choose', 'prompt' => 'The screen says “Memory test FAILED, DIMM_A1”. What is most likely faulty?', 'answer' => 0, 'outcome' => 'TS-2.1',
                        'options' => ['The memory stick in slot A1', 'The monitor', 'The power supply', 'Windows'],
                        'hints' => ['Read the line with DIMM in it.'], 'why' => 'The firmware tests memory before anything else and names the slot.'],
                    ['id' => 'wall', 'type' => 'tap', 'target' => 'wall-switch', 'critical' => true, 'prompt' => 'Switch off at the wall.', 'sets' => ['wall-switch' => 'off', 'monitor' => 'off'], 'outcome' => 'TS-2.2',
                        'hints' => ['The red switch on the socket.'], 'why' => 'Power off before you open a PC, always.'],
                    ['id' => 'unplug', 'type' => 'tap', 'target' => 'psu-cable', 'prompt' => 'Unplug the power cable at the back.', 'sets' => ['psu-cable' => 'loose'], 'outcome' => 'TS-2.2',
                        'hints' => ['The thick black cable at the back.'], 'why' => 'The power supply still holds power while it is plugged in.'],
                    ['id' => 'strap', 'type' => 'tap', 'target' => 'strap', 'prompt' => 'Put on the antistatic wrist strap.', 'sets' => ['strap' => 'on'], 'outcome' => 'TS-2.2',
                        'hints' => ['The strap on the desk.'], 'why' => 'Memory chips are killed by static you can’t even feel.'],
                    ['id' => 'panel', 'type' => 'place', 'target' => 'screwdriver', 'slot' => 'case-panel', 'prompt' => 'Take the screwdriver, undo the thumb screws and slide off the side panel.', 'sets' => ['case-panel' => 'open'], 'outcome' => 'TS-2.2',
                        'hints' => ['The screwdriver, then the side of the case.'], 'why' => 'The panel comes off backwards; screws go on the mat.'],
                    ['id' => 'latch', 'type' => 'tap', 'target' => 'slot-a1', 'prompt' => 'Push both white latches of slot A1 outwards to release the stick.', 'sets' => ['ram-old' => 'released'], 'outcome' => 'TS-2.3',
                        'hints' => ['The first memory slot, next to the CPU cooler.'], 'why' => 'The latches lift the stick; pulling it without opening them breaks the slot.',
                        'wrong' => [['on' => 'ram-old', 'effect' => 'none', 'message' => 'Don’t pull the stick while the latches are closed: open the latches first.']]],
                    ['id' => 'inspect', 'type' => 'choose', 'prompt' => 'Look at the released stick. What do you see?', 'answer' => 0, 'outcome' => 'TS-2.1',
                        'options' => ['A scorched brown chip: the stick is damaged and must be replaced', 'Nothing: put it back', 'Dust: blow on it and refit'],
                        'hints' => ['Look at the chips on the green board.'], 'why' => 'A burnt chip means the stick has failed; cleaning won’t fix it.'],
                    ['id' => 'remove', 'type' => 'tap', 'target' => 'ram-old', 'prompt' => 'Lift the faulty stick out by its edges.', 'sets' => ['ram-old' => 'out', 'slot-a1' => 'empty'], 'outcome' => 'TS-2.3',
                        'hints' => ['The stick with the scorched chip.'], 'why' => 'Hold memory by the edges, never the gold contacts.'],
                    ['id' => 'fit', 'type' => 'place', 'target' => 'ram-new', 'slot' => 'slot-a1', 'prompt' => 'Line up the notch and press the new stick into A1 until both latches click shut.', 'sets' => ['ram-new' => 'in', 'slot-a1' => 'full'], 'outcome' => 'TS-2.3',
                        'hints' => ['The new stick on the blue tray, then slot A1.'], 'why' => 'The notch only fits one way; forcing it the wrong way breaks the slot.'],
                    ['id' => 'close', 'type' => 'tap', 'target' => 'case-panel', 'prompt' => 'Slide the side panel back on.', 'sets' => ['case-panel' => 'closed'], 'outcome' => 'TS-2.2',
                        'hints' => ['The panel on the desk.'], 'why' => 'Airflow needs the panel on, and fingers stay out of the fans.'],
                    ['id' => 'replug', 'type' => 'tap', 'target' => 'psu-cable', 'prompt' => 'Plug the power cable back in.', 'sets' => ['psu-cable' => 'in'], 'outcome' => 'TS-2.2',
                        'hints' => ['The cable at the back.'], 'why' => 'Power back on only once the case is closed.'],
                    ['id' => 'on', 'type' => 'tap', 'target' => 'wall-switch', 'prompt' => 'Switch on at the wall.', 'sets' => ['wall-switch' => 'on'], 'outcome' => 'TS-2.2',
                        'hints' => ['The socket switch.'], 'why' => 'Now it is safe to power up.'],
                    ['id' => 'test', 'type' => 'tap', 'target' => 'pc-power', 'prompt' => 'Start the PC and check it boots to Windows with no beeps.', 'sets' => ['monitor' => 'ok'], 'outcome' => 'TS-2.1',
                        'hints' => ['The power button.'], 'why' => 'Prove the fix before you hand it back, and log it on the ticket.'],
                ]],
        ], [
            'code' => 'TS-S27', 'title' => 'Plugged in, not charging', 'summary' => 'Measure the charger with a multimeter before buying anything, then replace a swollen laptop battery.', 'minutes' => 12, 'weight' => 1,
            'family' => self::FAMILY, 'difficulty' => 'tough', 'outcomes' => ['TS-2.1', 'TS-2.2', 'TS-2.3', 'TS-2.4'],
            'content' => ['scene' => 'laptop-bench', 'pass_mark' => 70, 'variants' => [],
                'job' => ['minutes' => 12, 'customer' => 'Lindiwe, a sales rep: her laptop says “plugged in, not charging” and dies in 20 minutes. She needs it tomorrow.'],
                'steps' => [
                    ['id' => 'look', 'type' => 'tap', 'target' => 'laptop-power', 'prompt' => 'Switch the laptop on and read the battery message.', 'sets' => ['laptop-power' => 'on', 'screen' => 'notcharging'], 'outcome' => 'TS-2.1',
                        'hints' => ['The power button above the keyboard.'], 'why' => 'Start from what the customer sees.'],
                    ['id' => 'plan', 'type' => 'choose', 'prompt' => 'Lindiwe asks you to just sell her a new charger. What do you do?', 'answer' => 0, 'outcome' => 'TS-2.1',
                        'options' => ['Test the charger first with the multimeter: it takes two minutes and may save her money', 'Sell a new charger straight away', 'Replace the motherboard'],
                        'hints' => ['Measure before you replace.'], 'why' => 'Guessing costs the customer money and doesn’t find the fault.'],
                    ['id' => 'off', 'type' => 'tap', 'target' => 'laptop-power', 'prompt' => 'Shut the laptop down.', 'sets' => ['laptop-power' => 'off', 'screen' => 'off'], 'outcome' => 'TS-2.2',
                        'hints' => ['The power button.'], 'why' => 'You will open it later; it must be off.'],
                    ['id' => 'unplug', 'type' => 'tap', 'target' => 'charger', 'prompt' => 'Unplug the charger from the laptop.', 'sets' => ['charger' => 'out'], 'outcome' => 'TS-2.2',
                        'hints' => ['The black charger brick.'], 'why' => 'You measure the charger on its own, at its plug.'],
                    ['id' => 'range', 'type' => 'choose', 'prompt' => 'Which range do you set on the multimeter for a 19 V laptop charger?', 'answer' => 0, 'outcome' => 'TS-2.4', 'sets' => ['multimeter' => 'dcv'],
                        'options' => ['V⎓ (DC volts)', 'V~ (AC volts)', 'Ω (resistance)', 'A (current)'],
                        'hints' => ['The label says OUTPUT 19V ⎓.'], 'why' => 'The charger’s output is DC; the ⎓ symbol on its label says so.'],
                    ['id' => 'red', 'type' => 'place', 'target' => 'probe-red', 'slot' => 'tp-dc', 'prompt' => 'Put the red probe inside the plug, on the centre pin (+).', 'sets' => ['probe-red' => 'dc'], 'outcome' => 'TS-2.4',
                        'hints' => ['Red probe, then the gold pin in the middle of the plug.'], 'why' => 'Most laptop plugs are centre-positive.'],
                    ['id' => 'black', 'type' => 'place', 'target' => 'probe-black', 'slot' => 'tp-dcgnd', 'prompt' => 'Touch the black probe to the outer metal barrel (−) and read the display.', 'sets' => ['probe-black' => 'dcgnd', 'meter-lcd' => 'good'], 'outcome' => 'TS-2.4',
                        'hints' => ['Black probe, then the outside of the plug.'], 'why' => 'Now the meter shows what the charger really gives.'],
                    ['id' => 'read', 'type' => 'choose', 'prompt' => 'The meter reads 19.48 V. The charger’s label says 19 V. What does it tell you?', 'answer' => 0, 'outcome' => 'TS-2.4',
                        'sets' => ['probe-red' => 'bench', 'probe-black' => 'bench', 'meter-lcd' => 'off', 'multimeter' => 'off'],
                        'options' => ['The charger is fine; the fault is inside the laptop, probably the battery', 'The charger is broken', 'The reading is too high: throw it away'],
                        'hints' => ['Within about 5% of the label is normal.'], 'why' => 'A healthy charger reads close to its label; 0 V would mean a dead charger.'],
                    ['id' => 'flip', 'type' => 'tap', 'target' => 'laptop-lid', 'prompt' => 'Close the lid and turn the laptop over on the mat.', 'sets' => ['laptop-lid' => 'closed'], 'outcome' => 'TS-2.2',
                        'hints' => ['The lid.'], 'why' => 'The battery is reached from the bottom cover.'],
                    ['id' => 'strap', 'type' => 'tap', 'target' => 'strap', 'prompt' => 'Put on the antistatic strap.', 'sets' => ['strap' => 'on'], 'outcome' => 'TS-2.2',
                        'hints' => ['The strap on the mat.'], 'why' => 'Static can damage the board once the cover is off.'],
                    ['id' => 'cover', 'type' => 'place', 'target' => 'screwdriver', 'slot' => 'bottom-panel', 'prompt' => 'Take the Phillips screwdriver, undo the five cover screws and lift the bottom cover off.', 'sets' => ['bottom-panel' => 'open', 'battery-pack' => 'swollen'], 'outcome' => 'TS-2.2',
                        'hints' => ['The blue screwdriver, then the cover.'], 'why' => 'Keep the screws in order: the long ones go at the back.'],
                    ['id' => 'see', 'type' => 'choose', 'prompt' => 'The battery pack is bulging in the middle. What now?', 'answer' => 0, 'outcome' => 'TS-2.3', 'critical' => true,
                        'options' => ['Don’t press or puncture it: disconnect it, remove it gently and put it in the fire-safe bin', 'Push it flat so the cover closes', 'Leave it and charge it overnight'],
                        'hints' => ['Swollen lithium is a fire risk.'], 'why' => 'Pressed or punctured, a swollen battery can burst into flames.'],
                    ['id' => 'disc', 'type' => 'tap', 'target' => 'battery', 'critical' => true, 'prompt' => 'Disconnect the battery connector from the board.', 'sets' => ['battery' => 'disconnected'], 'outcome' => 'TS-2.2',
                        'hints' => ['The white connector at the edge of the battery.'], 'why' => 'Battery off first, before anything else.'],
                    ['id' => 'out', 'type' => 'tap', 'target' => 'battery-pack', 'prompt' => 'Lift the swollen pack out gently.', 'sets' => ['battery-pack' => 'out'], 'outcome' => 'TS-2.3',
                        'hints' => ['The big battery with the label.'], 'why' => 'Lift evenly; never bend it.'],
                    ['id' => 'fit', 'type' => 'tap', 'target' => 'battery-new', 'prompt' => 'Fit the new pack. Check the label says 11.4 V, model LT-15B.', 'sets' => ['battery-new' => 'in'], 'outcome' => 'TS-2.3',
                        'hints' => ['The new pack on the mat.'], 'why' => 'The same model and voltage, or the laptop won’t charge it safely.'],
                    ['id' => 'reconnect', 'type' => 'tap', 'target' => 'battery', 'prompt' => 'Reconnect the battery.', 'sets' => ['battery' => 'connected'], 'outcome' => 'TS-2.3',
                        'hints' => ['The connector.'], 'why' => 'Straight in, no angle.'],
                    ['id' => 'shut', 'type' => 'tap', 'target' => 'bottom-panel', 'prompt' => 'Refit the bottom cover and its screws.', 'sets' => ['bottom-panel' => 'closed'], 'outcome' => 'TS-2.2',
                        'hints' => ['The cover on the mat.'], 'why' => 'Every screw back in its own hole.'],
                    ['id' => 'open', 'type' => 'tap', 'target' => 'laptop-lid', 'prompt' => 'Turn it back over and open the lid.', 'sets' => ['laptop-lid' => 'open'], 'outcome' => 'TS-2.2',
                        'hints' => ['The laptop.'], 'why' => 'Now test it.'],
                    ['id' => 'charge', 'type' => 'tap', 'target' => 'charger', 'prompt' => 'Plug the charger in.', 'sets' => ['charger' => 'in'], 'outcome' => 'TS-2.3',
                        'hints' => ['The charger brick.'], 'why' => 'The test: does it charge now?'],
                    ['id' => 'test', 'type' => 'tap', 'target' => 'laptop-power', 'prompt' => 'Switch on and check the battery says “Charging”.', 'sets' => ['laptop-power' => 'on', 'screen' => 'charging'], 'outcome' => 'TS-2.1',
                        'hints' => ['The power button.'], 'why' => 'Prove the fix, then tell Lindiwe how to care for the new battery.'],
                ]],
        ]];
    }
}
