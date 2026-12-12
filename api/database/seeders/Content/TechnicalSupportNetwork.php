<?php

declare(strict_types=1);

namespace Database\Seeders\Content;

/**
 * Sprint C4: two network jobs in the office network corner (3D), each with two possible causes. Written by Mayura
 * Consultancy Services; published for the pilot with no subject-expert review on record (validated with V1).
 *
 * Choice steps: the right answer is written first (index 0); the app shuffles the order for learners.
 */
final class TechnicalSupportNetwork
{
    public const FAMILIES = [];

    public const LESSONS = [];

    public const TESTS = [];

    /** @return list<array<string, mixed>> */
    public static function scenarios(): array
    {
        return [self::printer(), self::wifi()];
    }

    /** @return array<string, mixed> */
    private static function printer(): array
    {
        return [
            'code' => 'TS-S30', 'title' => 'Put the new printer on the network', 'summary' => 'Connect the reception printer, prove the wall point works, give it a fixed address and add it for users, with a test page.', 'minutes' => 10, 'weight' => 2,
            'family' => Showcase3d::FAMILY, 'difficulty' => 'medium', 'outcomes' => ['TS-4.1', 'TS-4.4', 'TS-2.1'],
            'content' => ['scene' => 'net-corner', 'pass_mark' => 70,
                'variants' => [
                    ['id' => 'live', 'label' => 'Wall point D14-A works', 'start' => []],
                    ['id' => 'dead', 'label' => 'Wall point D14-A not patched in the comms room', 'start' => ['wall-port' => 'dead']],
                ],
                'job' => ['minutes' => 10, 'customer' => 'Reception’s new printer is unboxed by the network point. It must print for everyone on the 2nd floor, under the name PRN-2F-RECEPTION, with the address 10.20.4.50 from the IT address plan.'],
                'steps' => [
                    ['id' => 'cable', 'type' => 'place', 'target' => 'patch-cable', 'slot' => 'wall-port', 'prompt' => 'Plug the blue patch cable into the printer’s network port and into wall point D14-A.', 'sets' => ['patch-cable' => 'printer'], 'outcome' => 'TS-4.1',
                        'hints' => ['The blue cable on the desk, then port D14-A on the wall plate.'], 'why' => 'Each end clicks into place: a half-pushed plug gives no link.'],
                    ['id' => 'on', 'type' => 'tap', 'target' => 'printer-power', 'only' => ['live'], 'prompt' => 'Switch the printer on and read its display.', 'sets' => ['printer-power' => 'on', 'printer' => 'dhcp', 'wall-port' => 'linked'], 'outcome' => 'TS-4.1',
                        'hints' => ['The round button on the printer’s panel.'], 'why' => 'The display shows the address the network gave it.'],
                    ['id' => 'ond', 'type' => 'tap', 'target' => 'printer-power', 'only' => ['dead'], 'prompt' => 'Switch the printer on and read its display.', 'sets' => ['printer-power' => 'on', 'printer' => 'nolink'], 'outcome' => 'TS-4.1',
                        'hints' => ['The round button on the printer’s panel.'], 'why' => 'The display shows the address the network gave it, or why it got none.'],
                    // The wall point is dead: prove it with the tester, use the other port, and report it.
                    ['id' => 'why', 'type' => 'choose', 'only' => ['dead'], 'prompt' => 'The display says “No network cable”, but the cable is plugged in. What do you check first?', 'answer' => 0, 'outcome' => 'TS-4.4',
                        'options' => ['Test the wall point with the cable tester before blaming the printer', 'Return the printer as faulty', 'Restart the printer five times'],
                        'hints' => ['Prove where the fault is.'], 'why' => 'A tester shows in seconds whether the wall point has a link back to the switch.'],
                    ['id' => 'testa', 'type' => 'place', 'target' => 'tester', 'slot' => 'wall-port', 'only' => ['dead'], 'prompt' => 'Plug the cable tester into D14-A.', 'sets' => ['tester' => 'dead'], 'outcome' => 'TS-4.4',
                        'hints' => ['The orange tester, then port D14-A.'], 'why' => 'Red light: no link on this point.'],
                    ['id' => 'plan', 'type' => 'choose', 'only' => ['dead'], 'prompt' => 'D14-A has no link: it isn’t patched to the switch in the comms room. What now?', 'answer' => 0, 'outcome' => 'TS-4.4',
                        'options' => ['Test D14-B; if it works, use it today, and log a ticket for the network team to patch D14-A, with the test result', 'Pull a long cable across the floor to another office', 'Tell reception it can’t be done'],
                        'hints' => ['Get them printing safely, and report the fault with evidence.'], 'why' => 'Use what works now, and give the network team what they need to fix the rest.'],
                    ['id' => 'testb', 'type' => 'place', 'target' => 'tester', 'slot' => 'wall-port-b', 'only' => ['dead'], 'prompt' => 'Test D14-B.', 'sets' => ['tester' => 'live'], 'outcome' => 'TS-4.4',
                        'hints' => ['The tester, then port D14-B.'], 'why' => 'Green light: D14-B has a link.'],
                    ['id' => 'moveb', 'type' => 'tap', 'target' => 'wall-port-b', 'only' => ['dead'], 'prompt' => 'Put the tester away and move the patch cable to D14-B.', 'sets' => ['tester' => 'bench', 'printer' => 'dhcp', 'wall-port-b' => 'linked'], 'outcome' => 'TS-4.1',
                        'hints' => ['Port D14-B on the wall plate.'], 'why' => 'The printer gets an address as soon as the link comes up.'],
                    // Both: a fixed address, then add it for users and prove it prints.
                    ['id' => 'fixed', 'type' => 'choose', 'prompt' => 'The printer got 10.20.4.88 automatically. What do you do about its address?', 'answer' => 0, 'outcome' => 'TS-4.1', 'sets' => ['printer' => 'fixed'],
                        'options' => ['Reserve 10.20.4.50 for it on the router’s DHCP list, as the address plan says, and restart the printer', 'Leave it on .88: it works today', 'Type any free-looking address into the printer'],
                        'hints' => ['Shared printers keep the same address.'], 'why' => 'If the address changes, everyone’s print jobs fail; the plan stops two devices clashing.'],
                    ['id' => 'add', 'type' => 'tap', 'target' => 'laptop', 'prompt' => 'On the IT laptop, open Printers & scanners and add a printer by IP address.', 'sets' => ['laptop' => 'printers'], 'outcome' => 'TS-4.1',
                        'hints' => ['The laptop screen.'], 'why' => 'Adding by address is reliable on a busy network.'],
                    ['id' => 'driver', 'type' => 'choose', 'prompt' => 'Which driver do you install?', 'answer' => 0, 'outcome' => 'TS-4.1', 'sets' => ['laptop' => 'added'],
                        'options' => ['The Office Laser MFP driver from the company’s approved software list', 'Whatever a pop-up download site offers', 'No driver: Windows will guess'],
                        'hints' => ['Only approved software on company machines.'], 'why' => 'Unapproved downloads are a common way malware gets in.'],
                    ['id' => 'test', 'type' => 'tap', 'target' => 'laptop', 'prompt' => 'Print a test page from the laptop.', 'sets' => ['laptop' => 'testpage', 'printer' => 'printing'], 'outcome' => 'TS-4.1',
                        'hints' => ['The laptop screen.'], 'why' => 'Prove it prints before you tell reception.'],
                    ['id' => 'close', 'type' => 'choose', 'only' => ['live'], 'prompt' => 'The test page prints. What do you finish with?', 'answer' => 0, 'outcome' => 'TS-2.1',
                        'options' => ['Label it PRN-2F-RECEPTION with its address, add it to the asset register, show reception how to print, and close the ticket', 'Leave: it works', 'Email everyone the printer’s admin password'],
                        'hints' => ['Label, record, show, close.'], 'why' => 'The next technician finds it by its label and the register.'],
                    ['id' => 'closed', 'type' => 'choose', 'only' => ['dead'], 'prompt' => 'The test page prints from D14-B. What do you finish with?', 'answer' => 0, 'outcome' => 'TS-4.4',
                        'options' => ['Label and register the printer, and log a ticket to the network team: “D14-A no link on cable tester; printer moved to D14-B”', 'Say nothing about D14-A', 'Swap the wall plate yourself'],
                        'hints' => ['Report the dead point with your evidence.'], 'why' => 'The network team patches it; you don’t open comms-room hardware without them.'],
                ]],
        ];
    }

    /** @return array<string, mixed> */
    private static function wifi(): array
    {
        return [
            'code' => 'TS-S31', 'title' => 'Wi-Fi for the meeting room', 'summary' => 'Set up the meeting room router safely: new admin password, strong Wi-Fi security, a separate guest network, and a real test from the far end of the room.', 'minutes' => 10, 'weight' => 2,
            'family' => Showcase3d::FAMILY, 'difficulty' => 'medium', 'outcomes' => ['TS-4.1', 'TS-4.2', 'TS-4.3', 'TS-1.3'],
            'content' => ['scene' => 'net-corner', 'pass_mark' => 70,
                'variants' => [
                    ['id' => 'clear', 'label' => 'Good signal across the room', 'start' => []],
                    ['id' => 'weak', 'label' => 'Weak signal: the router sits low behind a metal cabinet', 'start' => []],
                ],
                'job' => ['minutes' => 10, 'customer' => 'The new meeting room needs Wi-Fi for staff laptops and for visitors. The router is on the desk by wall point D14-A.'],
                'steps' => [
                    ['id' => 'wan', 'type' => 'place', 'target' => 'patch-cable', 'slot' => 'wall-port', 'prompt' => 'Connect the router’s internet (WAN) port to wall point D14-A with the patch cable.', 'sets' => ['patch-cable' => 'router', 'wall-port' => 'linked'], 'outcome' => 'TS-4.1',
                        'hints' => ['The blue cable, then port D14-A.'], 'why' => 'The router reaches the office network through the wall point.'],
                    ['id' => 'power', 'type' => 'tap', 'target' => 'router', 'prompt' => 'Switch the router on.', 'sets' => ['router' => 'on'], 'outcome' => 'TS-4.1',
                        'hints' => ['The white router with four aerials.'], 'why' => 'Its lights show power and the link to the office network.'],
                    ['id' => 'admin', 'type' => 'tap', 'target' => 'laptop', 'prompt' => 'On the IT laptop, open the router’s admin page at 192.168.0.1.', 'sets' => ['laptop' => 'login'], 'outcome' => 'TS-4.3',
                        'hints' => ['The laptop screen.'], 'why' => 'Every setting is changed from the admin page.'],
                    ['id' => 'password', 'type' => 'choose', 'prompt' => 'The router still uses its factory password, admin / admin. What do you do first?', 'answer' => 0, 'outcome' => 'TS-4.3',
                        'options' => ['Change it to a long, unique password and save it in the IT password vault', 'Leave it: only IT knows the address', 'Write it on a sticker on the router'],
                        'hints' => ['Factory passwords are public knowledge.'], 'why' => 'Anyone on the network could take over a router with its factory password.'],
                    ['id' => 'security', 'type' => 'choose', 'prompt' => 'Which security do you set for the staff Wi-Fi, “MeetingRoom”?', 'answer' => 0, 'outcome' => 'TS-4.3',
                        'options' => ['WPA2/WPA3 with a long passphrase', 'Open, so it’s easy to join', 'WEP, because old laptops know it'],
                        'hints' => ['The strongest the devices support.'], 'why' => 'Open and WEP networks can be read by anyone nearby.'],
                    ['id' => 'guest', 'type' => 'choose', 'prompt' => 'Visitors need internet too. How do you give it to them?', 'answer' => 0, 'outcome' => 'TS-4.3', 'sets' => ['laptop' => 'wifi'],
                        'options' => ['A separate guest network, isolated from the office network, with its own password', 'Give visitors the staff Wi-Fi password', 'Plug visitors’ laptops into the office wall points'],
                        'hints' => ['Visitors must not reach office computers.'], 'why' => 'Isolation keeps visitors’ devices away from company files and printers.'],
                    ['id' => 'save', 'type' => 'tap', 'target' => 'laptop', 'prompt' => 'Check the settings on the screen and save them.', 'sets' => ['laptop' => 'saved', 'router' => 'wifi'], 'outcome' => 'TS-4.3',
                        'hints' => ['The laptop screen.'], 'why' => 'The router restarts with the new settings.'],
                    ['id' => 'test', 'type' => 'tap', 'target' => 'laptop', 'only' => ['clear'], 'prompt' => 'Join MeetingRoom from the far end of the meeting room and run the Wi-Fi test (speed and ping 10.20.4.1).', 'sets' => ['laptop' => 'good'], 'outcome' => 'TS-4.2',
                        'hints' => ['The laptop screen.'], 'why' => 'Test where people will sit, not next to the router.'],
                    ['id' => 'testw', 'type' => 'tap', 'target' => 'laptop', 'only' => ['weak'], 'prompt' => 'Join MeetingRoom from the far end of the meeting room and run the Wi-Fi test (speed and ping 10.20.4.1).', 'sets' => ['laptop' => 'weak'], 'outcome' => 'TS-4.2',
                        'hints' => ['The laptop screen.'], 'why' => 'Test where people will sit, not next to the router.'],
                    ['id' => 'cause', 'type' => 'choose', 'only' => ['weak'], 'prompt' => 'One bar, 2 Mbit/s, and lost pings at the far end. The router sits on the floor behind a metal cabinet. What is the best fix?', 'answer' => 0, 'outcome' => 'TS-4.2',
                        'options' => ['Move the router up onto the open shelf, pick the least busy channel, and test again', 'Order a faster internet line', 'Tell staff to sit closer to the router'],
                        'hints' => ['Metal and height matter more than the internet line.'], 'why' => 'Metal blocks Wi-Fi; a high, open spot and a quiet channel fix most weak signals.'],
                    ['id' => 'move', 'type' => 'tap', 'target' => 'router', 'only' => ['weak'], 'prompt' => 'Move the router onto the shelf, set the quieter channel, and run the test again.', 'sets' => ['laptop' => 'good'], 'outcome' => 'TS-4.2',
                        'hints' => ['The router.'], 'why' => 'Prove the fix with the same test.'],
                    ['id' => 'record', 'type' => 'choose', 'prompt' => 'Four of four pings and 180 Mbit/s at the far end. What do you leave behind?', 'answer' => 0, 'outcome' => 'TS-1.3',
                        'options' => ['Note the network names, where the passwords are kept and the test result on the ticket; put the guest password on the meeting room card; close the ticket', 'Nothing: it works', 'Email the admin password to the office manager'],
                        'hints' => ['What would the next technician need?'], 'why' => 'Records let anyone support the room later without guessing or resetting.'],
                ]],
        ];
    }
}
