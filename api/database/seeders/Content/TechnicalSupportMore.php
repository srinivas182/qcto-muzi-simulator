<?php

declare(strict_types=1);

namespace Database\Seeders\Content;

/**
 * 13 Dec 2026: four more Technical Support jobs for work no other job practised: making and testing a network cable,
 * a remote support session, setting up a new staff phone, and reinstalling Windows without losing the user's files.
 * Written by Mayura Consultancy Services; published for the pilot with no subject-expert review on record (the
 * experts validate them with the V1 review tools).
 *
 * Choice steps: the right answer is written first (index 0); the app shuffles the order for learners.
 */
final class TechnicalSupportMore
{
    public const FAMILIES = [];

    public const LESSONS = [];

    public const TESTS = [];

    /** @return list<array<string, mixed>> */
    public static function scenarios(): array
    {
        return [self::remote(), self::phone(), self::reinstall(), self::cable()];
    }

    /** @return array<string, mixed> */
    private static function remote(): array
    {
        return [
            'code' => 'TS-S35', 'title' => 'Fix it from here, with permission', 'summary' => 'A remote support session done properly: consent first, the user watching, fix and prove it, then end the session and write it up.', 'minutes' => 7, 'weight' => 1,
            'family' => 'Service desk tickets', 'difficulty' => 'medium', 'outcomes' => ['TS-1.2', 'TS-1.3', 'TS-3.2'],
            'content' => ['scene' => 'helpdesk-desk', 'pass_mark' => 70, 'variants' => [],
                'job' => ['minutes' => 7, 'customer' => 'Naledi in Accounts, at the Durban branch: Excel crashes every time she opens the month-end file. She is 40 km away.'],
                'steps' => [
                    ['id' => 'consent', 'type' => 'choose', 'critical' => true, 'prompt' => 'You want to look at her screen remotely. What do you do first?', 'answer' => 0, 'outcome' => 'TS-1.2',
                        'options' => ['Tell her what you will see and do, ask her permission, and let her start the session from her side', 'Connect straight away: she logged a ticket', 'Ask for her password so you can sign in as her'],
                        'hints' => ['Her screen may show private things.'], 'why' => 'Her screen may show customer data (POPIA); she must agree and stay in control. Never ask for a password.',
                        'wrong' => [['on' => 'option:2', 'effect' => 'customer', 'message' => 'Never ask a user for her password.']]],
                    ['id' => 'private', 'type' => 'choose', 'prompt' => 'The session starts. Her payroll spreadsheet with staff salaries is open. What do you do?', 'answer' => 0, 'outcome' => 'TS-1.2',
                        'options' => ['Ask her to close or minimise it before you go on', 'Read it: you are IT', 'Take a screenshot for the ticket'],
                        'hints' => ['See only what you need.'], 'why' => 'Look only at what the fault needs; salaries are personal information.'],
                    ['id' => 'cause', 'type' => 'choose', 'prompt' => 'Excel starts fine in Safe Mode, but crashes normally. Which is the likely cause?', 'answer' => 0, 'outcome' => 'TS-3.2',
                        'options' => ['An add-in: turn add-ins off one by one to find it', 'The file is a virus', 'The PC needs a new hard drive'],
                        'hints' => ['Safe Mode starts Excel without add-ins.'], 'why' => 'Works in Safe Mode, fails normally: something extra that loads is the cause.'],
                    ['id' => 'fix', 'type' => 'tap', 'target' => 'term', 'prompt' => 'Open the command prompt on her PC and start Excel without the faulty add-in, then disable it in the add-in list.', 'sets' => ['term' => 'done'], 'outcome' => 'TS-3.2',
                        'hints' => ['The command prompt.'], 'why' => 'Fix the cause, not just the symptom.'],
                    ['id' => 'prove', 'type' => 'choose', 'prompt' => 'How do you know it is fixed?', 'answer' => 0, 'outcome' => 'TS-1.3',
                        'options' => ['Naledi opens the month-end file herself and saves it, while you watch', 'Excel opened once, so close the ticket', 'Tell her to call back if it crashes again'],
                        'hints' => ['The user’s own task, done by the user.'], 'why' => 'The fix is proven when the user does her real task.'],
                    ['id' => 'end', 'type' => 'choose', 'critical' => true, 'prompt' => 'It works. What about the remote session?', 'answer' => 0, 'outcome' => 'TS-1.2',
                        'options' => ['End it, and check with her that the connection is closed', 'Leave it open in case it happens again', 'Install permanent remote access so you can fix things without asking'],
                        'hints' => ['No open doors into her PC.'], 'why' => 'An open session is a way in for anyone; access ends when the job ends.'],
                    ['id' => 'note', 'type' => 'tap', 'target' => 'ticket-note', 'prompt' => 'Write the work note: consent given, what you saw, the cause, the fix, and that the session was closed.', 'sets' => ['ticket-note' => 'written'], 'outcome' => 'TS-1.3',
                        'hints' => ['The ticket work note.'], 'why' => 'The next technician can see what was done, and that consent was given.'],
                    ['id' => 'resolve', 'type' => 'tap', 'target' => 'ticket-resolve', 'prompt' => 'Resolve the ticket.', 'sets' => ['ticket-resolve' => 'done'], 'outcome' => 'TS-1.3',
                        'hints' => ['Resolve ticket.'], 'why' => 'She agreed it works, so it can be resolved.'],
                ]],
        ];
    }

    /** @return array<string, mixed> */
    private static function phone(): array
    {
        return [
            'code' => 'TS-S36', 'title' => 'A company phone for a new manager', 'summary' => 'Set up a new staff phone the safe way: enrol it in device management, a screen lock, company email and sign-in app; and wipe a lost one.', 'minutes' => 7, 'weight' => 1,
            'family' => 'Accounts and access', 'difficulty' => 'medium', 'outcomes' => ['TS-5.1', 'TS-5.3', 'TS-3.4'],
            'content' => ['scene' => 'helpdesk-desk', 'pass_mark' => 70,
                'variants' => [
                    ['id' => 'lost', 'label' => 'The old phone was lost', 'start' => ['mfa-case' => 'open']],
                    ['id' => 'found', 'label' => 'The old phone was handed back', 'start' => ['mfa-case' => 'open']],
                ],
                'job' => ['minutes' => 7, 'customer' => 'Kabelo starts as Branch Manager today. Facilities gave him a new company phone in its box. His predecessor reported the old one lost last month.'],
                'steps' => [
                    ['id' => 'order', 'type' => 'choose', 'prompt' => 'In what order do you set up the new phone?', 'answer' => 0, 'outcome' => 'TS-5.1',
                        'options' => ['Enrol it in company device management first, then the screen lock, email and the sign-in app', 'Email first, security later', 'Let him set it up at home however he likes'],
                        'hints' => ['Company control before company data.'], 'why' => 'Once it is managed, the company can lock or wipe it if it is lost, before any data is on it.'],
                    ['id' => 'lock', 'type' => 'choose', 'prompt' => 'What screen lock does the company policy ask for?', 'answer' => 0, 'outcome' => 'TS-5.1',
                        'options' => ['A 6-digit PIN or more, with fingerprint or face as a shortcut, and auto-lock after 1 minute', 'No lock: it slows him down', 'A swipe pattern in the shape of his initial'],
                        'hints' => ['Strong enough, and it locks on its own.'], 'why' => 'A lost phone with no strong lock is an open door to company email.'],
                    ['id' => 'enrol', 'type' => 'tap', 'target' => 'mfa-enrol', 'prompt' => 'Send Kabelo the link to enrol the sign-in app on his new phone.', 'sets' => ['mfa-case' => 'enrolled'], 'outcome' => 'TS-5.3',
                        'hints' => ['Send enrolment link, in the multi-factor case.'], 'why' => 'His accounts need the second step from day one.'],
                    ['id' => 'found', 'type' => 'choose', 'only' => ['found'], 'prompt' => 'Good news: the old phone was handed in at reception. It still shows in device management. What now?', 'answer' => 0, 'outcome' => 'TS-3.4',
                        'options' => ['Wipe it to factory settings, remove it from device management, and record it as a spare on the asset register', 'Give it to Kabelo as a second phone, as it is', 'Throw it away'],
                        'hints' => ['It still holds the old manager’s data.'], 'why' => 'Wiped and recorded, it can be safely reissued later.'],
                    ['id' => 'lost', 'type' => 'choose', 'only' => ['lost'], 'critical' => true, 'prompt' => 'The predecessor’s lost phone still shows in device management as active. What do you do?', 'answer' => 0, 'outcome' => 'TS-3.4',
                        'options' => ['Wipe it remotely, remove it from the account, and record it on the asset register', 'Leave it: it is probably at the bottom of a river', 'Call the phone and ask whoever answers to bring it back'],
                        'hints' => ['Company data could still be on it.'], 'why' => 'A remote wipe protects company and customer data (POPIA) on a device you can’t get back.'],
                    ['id' => 'teach', 'type' => 'choose', 'prompt' => 'Before Kabelo leaves, what do you tell him?', 'answer' => 0, 'outcome' => 'TS-5.1',
                        'options' => ['Report a lost phone to the service desk at once, so it can be wiped; and never share his PIN', 'Keep the box in case he sells it', 'Turn the screen lock off if it annoys him'],
                        'hints' => ['What does he do if he loses it?'], 'why' => 'Fast reporting is what makes a remote wipe in time.'],
                    ['id' => 'note', 'type' => 'tap', 'target' => 'ticket-note', 'prompt' => 'Record the new phone (model, serial, who has it) and the wiped one on the ticket.', 'sets' => ['ticket-note' => 'written'], 'outcome' => 'TS-5.1',
                        'hints' => ['The ticket work note.'], 'why' => 'The asset register must match who holds each device.'],
                ]],
        ];
    }

    /** @return array<string, mixed> */
    private static function reinstall(): array
    {
        return [
            'code' => 'TS-S37', 'title' => 'A clean start for a broken Windows', 'summary' => 'Windows won’t start properly after a failed update. Back up first, reinstall, get the drivers and updates, restore the user’s files and prove nothing was lost.', 'minutes' => 10, 'weight' => 2,
            'family' => 'Hardware', 'difficulty' => 'tough', 'outcomes' => ['TS-3.1', 'TS-3.4', 'TS-2.1'],
            'content' => ['scene' => 'laptop-bench', 'pass_mark' => 70, 'variants' => [],
                'job' => ['minutes' => 10, 'customer' => 'Ayanda from Marketing: after last night’s update her laptop shows an error and restarts over and over. Startup repair has failed twice. Her designs are only on this laptop.'],
                'steps' => [
                    ['id' => 'see', 'type' => 'tap', 'target' => 'laptop-power', 'prompt' => 'Switch the laptop on and see what happens.', 'sets' => ['laptop-power' => 'on', 'screen' => 'error'], 'outcome' => 'TS-3.1',
                        'hints' => ['The power button above the keyboard.'], 'why' => 'See the fault for yourself first.'],
                    ['id' => 'first', 'type' => 'choose', 'critical' => true, 'prompt' => 'You will need to reinstall Windows. What comes first?', 'answer' => 0, 'outcome' => 'TS-3.4',
                        'options' => ['Get Ayanda’s consent and back up her files to the backup drive before anything is wiped', 'Reinstall now: it is faster', 'Tell her to redo her designs'],
                        'hints' => ['Her designs are only on this laptop.'], 'why' => 'A reinstall can wipe the drive. Her files come first, with her consent.'],
                    ['id' => 'plug', 'type' => 'tap', 'target' => 'backup', 'prompt' => 'Plug in the backup drive and copy her Documents, Desktop and Pictures from the recovery screen.', 'sets' => ['backup' => 'done'], 'outcome' => 'TS-3.4',
                        'hints' => ['The black backup drive on the mat.'], 'why' => 'Copy, then check the files open from the backup, before you wipe anything.'],
                    ['id' => 'check', 'type' => 'choose', 'prompt' => 'The copy finished. How do you know the backup is good?', 'answer' => 0, 'outcome' => 'TS-3.4',
                        'options' => ['Open a few of her design files from the backup drive and compare the file count and size', 'The copy bar reached 100%', 'You will find out after the reinstall'],
                        'hints' => ['Trust, but check.'], 'why' => 'A backup that won’t open is not a backup.'],
                    ['id' => 'install', 'type' => 'choose', 'prompt' => 'How do you reinstall?', 'answer' => 0, 'outcome' => 'TS-3.1',
                        'options' => ['Boot from the company’s approved Windows installer, install, then join the company domain', 'Download a free Windows copy from a website', 'Use her friend’s Windows USB stick'],
                        'hints' => ['Only approved, licensed media.'], 'why' => 'Unofficial copies can carry malware and aren’t licensed.'],
                    ['id' => 'up', 'type' => 'tap', 'target' => 'laptop-power', 'prompt' => 'Restart into the new Windows.', 'sets' => ['screen' => 'ok'], 'outcome' => 'TS-3.1',
                        'hints' => ['The power button.'], 'why' => 'Now finish the set-up.'],
                    ['id' => 'drivers', 'type' => 'choose', 'prompt' => 'Windows is in. What before you give it back?', 'answer' => 0, 'outcome' => 'TS-3.1',
                        'options' => ['Drivers from the maker’s site, all Windows updates, the company antivirus and her apps from the approved list', 'Nothing: it is a fresh install', 'Install every free app she might like'],
                        'hints' => ['Drivers, updates, protection, her tools.'], 'why' => 'A fresh install without updates and protection is easy prey.'],
                    ['id' => 'restore', 'type' => 'tap', 'target' => 'backup', 'prompt' => 'Copy her files back from the backup drive.', 'sets' => ['backup' => 'plugged'], 'outcome' => 'TS-3.4',
                        'hints' => ['The backup drive.'], 'why' => 'Her files go back where she expects them.'],
                    ['id' => 'prove', 'type' => 'choose', 'prompt' => 'How do you hand it back?', 'answer' => 0, 'outcome' => 'TS-2.1',
                        'options' => ['Ayanda signs in, opens her designs and prints one; you record the reinstall on the ticket and keep the backup for a week', 'Hand it back and delete the backup straight away', 'Give it back with a note to reinstall her apps herself'],
                        'hints' => ['She proves her own work is there.'], 'why' => 'She confirms nothing is lost; the backup stays a while in case she misses something.'],
                ]],
        ];
    }

    /** @return array<string, mixed> */
    private static function cable(): array
    {
        return [
            'code' => 'TS-S38', 'title' => 'Make the cable for the new desk', 'summary' => 'Cut, strip and crimp a Cat6 cable to the T568B standard, test every wire, and connect the new desk.', 'minutes' => 8, 'weight' => 1,
            'family' => 'Networks and connectivity', 'difficulty' => 'medium', 'outcomes' => ['TS-4.1', 'TS-4.2'],
            'content' => ['scene' => 'net-corner', 'pass_mark' => 70,
                'variants' => [
                    ['id' => 'good', 'label' => 'Crimped right first time', 'start' => ['cable-new' => 'bench', 'crimper' => 'bench']],
                    ['id' => 'crossed', 'label' => 'Two wires crossed in one plug', 'start' => ['cable-new' => 'bench', 'crimper' => 'bench']],
                ],
                'job' => ['minutes' => 8, 'customer' => 'A new desk was added at reception, 3 m from wall point D14-B. There is no patch cable that long on the shelf, so you make one from the Cat6 reel.'],
                'steps' => [
                    ['id' => 'strip', 'type' => 'place', 'target' => 'crimper', 'slot' => 'cable-new', 'prompt' => 'Cut the cable to length and strip about 2 cm of the outer jacket with the crimping tool’s stripper.', 'sets' => ['cable-new' => 'stripped'], 'outcome' => 'TS-4.2',
                        'hints' => ['The red crimping tool, then the grey cable.'], 'why' => 'Only the outer jacket: nicked wires make a cable that fails later.'],
                    ['id' => 'order', 'type' => 'choose', 'prompt' => 'Untwist the pairs. What is the T568B colour order, pin 1 to pin 8, with the clip facing away from you?', 'answer' => 0, 'outcome' => 'TS-4.2',
                        'options' => ['White-orange, orange, white-green, blue, white-blue, green, white-brown, brown', 'Orange, white-orange, green, white-green, blue, white-blue, brown, white-brown', 'White-green, green, white-orange, blue, white-blue, orange, white-brown, brown'],
                        'hints' => ['B starts with white-orange.'], 'why' => 'Both ends must follow the same standard, or the link fails or runs slowly.'],
                    ['id' => 'crimp', 'type' => 'place', 'target' => 'crimper', 'slot' => 'cable-new', 'prompt' => 'Trim the wires level, push them into the RJ45 plug right to the end, check the colours through the plug, and crimp it.', 'sets' => ['cable-new' => 'crimped'], 'outcome' => 'TS-4.2',
                        'hints' => ['The crimping tool, then the cable end.'], 'why' => 'The jacket must go inside the plug so the cable can’t pull loose.'],
                    ['id' => 'other', 'type' => 'choose', 'prompt' => 'Which order do you use for the other end?', 'answer' => 0, 'outcome' => 'TS-4.2',
                        'options' => ['T568B again: a straight-through cable has the same order at both ends', 'T568A, the opposite', 'Any order, as long as the tester lights up'],
                        'hints' => ['Desk to wall point is a straight-through cable.'], 'why' => 'Mixed ends make a crossover cable, which is not what this desk needs.'],
                    ['id' => 'test', 'type' => 'place', 'target' => 'cable-new', 'slot' => 'tester', 'only' => ['good'], 'prompt' => 'Plug both ends into the cable tester and watch all eight lights.', 'sets' => ['cable-new' => 'tested', 'tester' => 'live'], 'outcome' => 'TS-4.1',
                        'hints' => ['The new cable, then the yellow tester.'], 'why' => 'Lights 1 to 8 in order prove every wire is right before it goes under the desk.'],
                    // The second cause: two wires crossed in one plug; the tester shows it, and that end is redone.
                    ['id' => 'test1', 'type' => 'place', 'target' => 'cable-new', 'slot' => 'tester', 'only' => ['crossed'], 'prompt' => 'Plug both ends into the cable tester and watch all eight lights.', 'sets' => ['tester' => 'dead'], 'outcome' => 'TS-4.1',
                        'hints' => ['The new cable, then the yellow tester.'], 'why' => 'Test before it goes under the desk.'],
                    ['id' => 'crossedread', 'type' => 'choose', 'only' => ['crossed'], 'prompt' => 'On the far unit the lights go 1, 2, 6, 4, 5, 3, 7, 8. What is wrong, and what do you do?', 'answer' => 0, 'outcome' => 'TS-4.2',
                        'options' => ['Wires 3 and 6 are swapped in one plug: cut that plug off and crimp a new one in the right order', 'The tester is broken', 'It will still work, so use it'],
                        'hints' => ['Two lights out of place.'], 'why' => 'A split pair may link at first, then drop or run slowly under load.'],
                    ['id' => 'recrimp', 'type' => 'place', 'target' => 'crimper', 'slot' => 'cable-new', 'only' => ['crossed'], 'prompt' => 'Cut off the bad plug, strip, order the wires to T568B again and crimp a new plug.', 'sets' => ['cable-new' => 'crimped', 'tester' => 'bench'], 'outcome' => 'TS-4.2',
                        'hints' => ['The crimping tool, then the cable end.'], 'why' => 'Check the colours through the clear plug before you crimp.'],
                    ['id' => 'retest', 'type' => 'place', 'target' => 'cable-new', 'slot' => 'tester', 'only' => ['crossed'], 'prompt' => 'Test it again.', 'sets' => ['cable-new' => 'tested', 'tester' => 'live'], 'outcome' => 'TS-4.1',
                        'hints' => ['The cable, then the tester.'], 'why' => 'Every re-made cable is tested again.'],
                    ['id' => 'read', 'type' => 'choose', 'prompt' => 'Now lights 1 to 8 come on in order on both units. What does that mean?', 'answer' => 0, 'outcome' => 'TS-4.1',
                        'options' => ['Every wire is connected and in the right place: the cable is good', 'Only that it has power', 'It needs a faster switch'],
                        'hints' => ['In order, on both sides.'], 'why' => 'A skipped or out-of-order light would point at a bad or crossed wire.'],
                    ['id' => 'label', 'type' => 'choose', 'prompt' => 'Last step before you plug the desk in?', 'answer' => 0, 'outcome' => 'TS-4.1',
                        'options' => ['Label both ends “D14-B”, plug in, check the PC gets a network address, and note it on the ticket', 'Plug it in and leave', 'Coil the spare cable tightly behind the desk'],
                        'hints' => ['Make the next technician’s life easy.'], 'why' => 'Labels and a quick address check save hours when someone traces a fault later.'],
                ]],
        ];
    }
}
