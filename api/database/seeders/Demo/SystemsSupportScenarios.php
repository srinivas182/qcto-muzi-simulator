<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

/**
 * Systems Support (Sprint C1.2): a day in the server room, in three scenarios. Written by Mayura Consultancy
 * Services from the programme's duty areas (SS-1 to SS-7) and common service-desk and data-centre practice.
 *
 * Published for the demo with NO expert review on record: they wait for Muzi's Systems Support subject expert
 * to sign them off in HQ before real learners are assessed on them.
 */
final class SystemsSupportScenarios
{
    /** @var list<array{code: string, title: string, summary: string, minutes: int, weight: int, outcomes: list<string>, content: array<string, mixed>}> */
    public const ALL = [
        [
            'code' => 'SS-S01', 'title' => 'A failed disk in the file server', 'minutes' => 10, 'weight' => 2, 'outcomes' => ['SS-1.4', 'SS-4.1', 'SS-5.3', 'SS-7.2'],
            'summary' => 'The file server’s RAID array is degraded. Check the backup and the change, find the right disk, swap it hot and watch the rebuild.',
            'content' => ['scene' => 'server-room', 'pass_mark' => 70, 'variants' => [],
                'job' => ['minutes' => 10, 'customer' => 'Monitoring raised an alert overnight: a disk in the Finance file server has failed. People are still working, but one more failure would lose the shared drive.'],
                'steps' => [
                    ['id' => 'look', 'type' => 'tap', 'target' => 'console', 'prompt' => 'Monitoring says the file server’s array is degraded. Open the RAID manager on the laptop.', 'sets' => ['console' => 'open'], 'outcome' => 'SS-1.4',
                        'hints' => ['The laptop on the cart.'], 'why' => 'Look before you touch anything: the RAID manager tells you which disk failed.',
                        'wrong' => [['on' => '*', 'effect' => 'none', 'message' => 'Find out what failed first. The RAID manager is on the laptop.']]],
                    ['id' => 'read', 'type' => 'choose', 'prompt' => 'The RAID manager shows: RAID 5, degraded. Bay 3 failed; bays 1, 2, 4, 5 and 6 online. What does that mean?', 'answer' => 0, 'outcome' => 'SS-1.4',
                        'options' => ['The data is still there, but there is no protection left: one more failed disk and the array is lost.', 'Nothing to worry about: RAID repairs itself.', 'The data is already lost.'],
                        'hints' => ['RAID 5 survives one missing disk, not two.'], 'why' => 'A degraded array works but is one failure from losing everything, so it is urgent but not a disaster yet.',
                        'wrong' => [['on' => 'option:1', 'effect' => 'none', 'message' => 'RAID rebuilds only once a working disk is put in. Until then it has no protection.'], ['on' => 'option:2', 'effect' => 'none', 'message' => 'RAID 5 keeps working with one disk missing. Nothing is lost yet.']]],
                    ['id' => 'backup', 'type' => 'choose', 'critical' => true, 'prompt' => 'Before you touch the server, what do you check?', 'answer' => 0, 'outcome' => 'SS-4.1',
                        'options' => ['That last night’s backup finished and was verified, so there is a way back if anything goes wrong.', 'Nothing: disk swaps are routine.', 'Restart the server to see if the disk comes back.'],
                        'hints' => ['What if a second disk dies while you work?'], 'why' => 'A good backup is the safety net for any change to a degraded array.',
                        'wrong' => [['on' => 'option:1', 'effect' => 'none', 'message' => 'Routine until it isn’t: without a checked backup, a second failure means the data is gone.'], ['on' => 'option:2', 'effect' => 'beep', 'message' => 'A restart stresses the remaining disks and logs everyone off. It does not fix a failed disk.']]],
                    ['id' => 'change', 'type' => 'tap', 'target' => 'change', 'prompt' => 'Working on a live server is a change. Check the change request is approved.', 'sets' => ['change' => 'approved'], 'outcome' => 'SS-5.3',
                        'hints' => ['The clipboard on the cart.'], 'why' => 'An approved change means the business knows, the rollback plan is agreed, and nobody else is working on the server.',
                        'wrong' => [['on' => 'rack-door', 'effect' => 'none', 'message' => 'Not yet: no work on a live server without an approved change.']]],
                    ['id' => 'locate', 'type' => 'tap', 'target' => 'locate', 'prompt' => 'Turn on the locate light so you can see which disk is bay 3.', 'sets' => ['locate' => 'on'], 'outcome' => 'SS-1.4',
                        'hints' => ['The small blue button on the server’s front panel.'], 'why' => 'Bays are easy to miscount. The locate light makes the failed disk blink so you pull the right one.',
                        'wrong' => [['on' => 'disk-failed', 'effect' => 'none', 'message' => 'Make sure first: turn on the locate light.'], ['on' => 'disk-2', 'effect' => 'none', 'message' => 'Make sure first: turn on the locate light.']]],
                    ['id' => 'strap', 'type' => 'tap', 'target' => 'strap', 'prompt' => 'Put on your antistatic strap.', 'sets' => ['strap' => 'on'], 'outcome' => 'SS-1.4',
                        'hints' => ['Clipped to the cart.'], 'why' => 'Static can damage a disk’s electronics even when you only touch the caddy.',
                        'wrong' => [['on' => 'disk-failed', 'effect' => 'static', 'message' => 'You reached into the server without your strap.']]],
                    ['id' => 'door', 'type' => 'tap', 'target' => 'rack-door', 'prompt' => 'Open the rack.', 'sets' => ['rack-door' => 'open'], 'outcome' => 'SS-1.4', 'hints' => ['The glass door.'], 'why' => 'Keep the rack closed except while you work: it keeps the cold air flowing the right way.'],
                    ['id' => 'pull', 'type' => 'tap', 'target' => 'disk-failed', 'critical' => true, 'prompt' => 'Pull the failed disk out of its bay.', 'sets' => ['disk-failed' => 'out', 'bay-3' => 'empty'], 'outcome' => 'SS-1.4',
                        'hints' => ['The one with the blinking blue light.', 'Bay 3: the amber and blue light, third from the left.'], 'why' => 'Hot-swap means the server keeps running while you change the disk, but only the failed one may come out.',
                        'wrong' => [['on' => 'disk-2', 'effect' => 'beep', 'message' => 'You pulled a healthy disk from a degraded RAID 5. Two disks are missing: the array has failed and the shared drive is offline.', 'sets' => ['raid' => 'failed', 'disk-2' => 'out']]]],
                    ['id' => 'insert', 'type' => 'place', 'target' => 'disk-new', 'slot' => 'bay-3', 'prompt' => 'Slide the new disk into bay 3.', 'sets' => ['disk-new' => 'in', 'bay-3' => 'full', 'raid' => 'rebuilding'], 'outcome' => 'SS-1.4',
                        'hints' => ['Pick up the new disk from the cart, then tap the empty bay.'], 'why' => 'Use the same model and size, or bigger. The array starts rebuilding by itself.'],
                    ['id' => 'rebuild', 'type' => 'tap', 'target' => 'console', 'prompt' => 'Watch the rebuild in the RAID manager until the array is healthy.', 'sets' => ['raid' => 'healthy'], 'outcome' => 'SS-1.4',
                        'hints' => ['Back to the laptop.'], 'why' => 'The job is not done until the array is healthy again. A rebuild can fail, so you check it finishes.'],
                    ['id' => 'register', 'type' => 'tap', 'target' => 'asset', 'prompt' => 'Record the swap in the asset register: both serial numbers and the change number.', 'sets' => ['asset' => 'updated'], 'outcome' => 'SS-7.2',
                        'hints' => ['The tablet on the cart.'], 'why' => 'The register must match what is in the server, for warranty claims and the next person who works on it.'],
                    ['id' => 'dispose', 'type' => 'choose', 'prompt' => 'What happens to the failed disk?', 'answer' => 0, 'outcome' => 'SS-7.2',
                        'options' => ['Label it, lock it away and send it for certified wiping or destruction: it still holds company data.', 'Put it in the bin.', 'Take it home to see if it still works.'],
                        'hints' => ['A “failed” disk can still be read.'], 'why' => 'Data on a failed disk can often be recovered. POPIA and company policy say it must be destroyed properly.',
                        'wrong' => [['on' => '*', 'effect' => 'none', 'message' => 'That disk still holds Finance data. It must be wiped or destroyed by the approved process.']]],
                    ['id' => 'close', 'type' => 'tap', 'target' => 'rack-door', 'prompt' => 'Close the rack.', 'sets' => ['rack-door' => 'closed'], 'outcome' => 'SS-1.4', 'hints' => ['The glass door.'], 'why' => 'Closed racks keep the airflow right and the equipment secure.'],
                ]],
        ],
        [
            'code' => 'SS-S02', 'title' => 'Finance can’t reach the shared drive', 'minutes' => 6, 'weight' => 1, 'outcomes' => ['SS-5.1', 'SS-5.4', 'SS-4.2'],
            'summary' => 'A whole team is down on payroll day. Triage the call, escalate it right, keep the caller informed and offer a safe workaround.',
            'content' => ['scene' => 'phone-call', 'voice' => 'male', 'pass_mark' => 70, 'variants' => [],
                'job' => ['minutes' => 6, 'customer' => 'Pieter in Finance calls: nobody on his team can open the shared drive, and payroll is due at three.'],
                'steps' => [
                    ['id' => 'greet', 'type' => 'choose', 'moment' => 'greet', 'line' => 'Hi, it’s Pieter in Finance. None of us can open the shared drive and payroll is due at three!', 'prompt' => 'Answer the call.', 'answer' => 0, 'outcome' => 'SS-5.1',
                        'options' => ['Service desk, good morning Pieter. Let’s sort this out. Can I ask a few quick questions?', 'Have you tried turning it off and on?', 'We’re very busy. Log a ticket on the portal.'],
                        'why' => 'A calm, friendly start and a plan settles a worried caller.', 'hints' => ['Greet him and take ownership.'],
                        'wrong' => [['on' => '*', 'effect' => 'customer', 'message' => 'Pieter feels brushed off on the worst possible day.']]],
                    ['id' => 'facts', 'type' => 'choose', 'moment' => 'verify', 'line' => 'Sure, go ahead.', 'prompt' => 'What do you need to know to judge how serious it is?', 'answer' => 0, 'outcome' => 'SS-5.1',
                        'options' => ['Who is affected, since when, and the exact error message.', 'Which browser he likes.', 'Nothing: I’ll restart the server.'],
                        'why' => 'Impact, time and the exact error decide the priority and point to the cause.', 'hints' => ['How many people, how long, what it says.'],
                        'wrong' => [['on' => 'option:2', 'effect' => 'none', 'message' => 'Restarting a server without knowing the cause can make things worse, and it is a change that needs approval.'], ['on' => 'option:1', 'effect' => 'customer', 'message' => 'That does not help you judge the incident.']]],
                    ['id' => 'priority', 'type' => 'choose', 'moment' => 'resolve', 'critical' => true, 'line' => 'All twelve of us, since about ten minutes ago. It says the network path was not found.', 'prompt' => 'How do you handle it?', 'answer' => 0, 'outcome' => 'SS-5.1',
                        'options' => ['High priority: a whole team is down on a deadline. Log it and escalate to the server team now.', 'Low priority: it is only one department.', 'Wait half an hour to see if it comes back.'],
                        'why' => 'Priority is impact times urgency: twelve people and a payroll deadline is high.', 'hints' => ['A whole team and a deadline today.'],
                        'wrong' => [['on' => 'option:1', 'effect' => 'customer', 'message' => 'Payroll will be late for the whole company.'], ['on' => 'option:2', 'effect' => 'customer', 'message' => 'Half an hour lost on payroll day, and nobody is working on it.']]],
                    ['id' => 'update', 'type' => 'choose', 'moment' => 'empathise', 'line' => 'Three o’clock is a hard deadline. People get paid late if we miss it.', 'prompt' => 'He is worried. Keep him informed.', 'answer' => 0, 'outcome' => 'SS-5.4',
                        'options' => ['I understand. It’s escalated as high priority, and I’ll call you back by half past eleven with an update, sooner if it’s fixed.', 'That’s not really my problem.', 'Don’t worry, it’ll be fixed in five minutes, I promise.'],
                        'why' => 'Promise only what you control: a time for the next update.', 'hints' => ['Be honest and give a time for the next update.'],
                        'wrong' => [['on' => 'option:2', 'effect' => 'customer', 'message' => 'You can’t promise the fix time. If it takes longer, he won’t trust the service desk again.'], ['on' => 'option:1', 'effect' => 'customer', 'message' => 'Pieter hangs up angry and phones your manager.']]],
                    ['id' => 'workaround', 'type' => 'choose', 'moment' => 'comply', 'line' => 'Is there anything we can do in the meantime?', 'prompt' => 'Offer a safe workaround.', 'answer' => 0, 'outcome' => 'SS-4.2',
                        'options' => ['If the payroll files are in last night’s backup, the server team can restore them to a temporary share. I’ll ask them now.', 'Email the payroll files to your personal Gmail.', 'Copy everything onto a USB stick from someone’s laptop.'],
                        'why' => 'A restore keeps the data inside the company’s controls. Personal email and loose USB sticks leak salary data (POPIA).', 'hints' => ['Keep the data inside company systems.'],
                        'wrong' => [['on' => '*', 'effect' => 'none', 'message' => 'Salary data on personal email or a USB stick is a POPIA breach waiting to happen.']]],
                    ['id' => 'close', 'type' => 'choose', 'moment' => 'close', 'line' => 'OK, thanks. Call me back.', 'prompt' => 'Close the call.', 'answer' => 0, 'outcome' => 'SS-5.4',
                        'options' => ['Your reference is INC-20418. I’ll call you by half past eleven. Thanks, Pieter.', 'Bye.', 'Call us if it’s still broken.'],
                        'why' => 'A reference number and the next contact time mean he is never left wondering.', 'hints' => ['Reference number and when you will call.'],
                        'wrong' => [['on' => '*', 'effect' => 'customer', 'message' => 'Pieter has no reference and no idea when he will hear back.']]],
                ]],
        ],
        [
            'code' => 'SS-S03', 'title' => 'Desk 14 has no network', 'minutes' => 8, 'weight' => 1, 'outcomes' => ['SS-3.1', 'SS-3.2', 'SS-3.3', 'SS-3.4', 'SS-5.4'],
            'summary' => 'After an office move a user has no network. Trace his wall socket to the patch panel, patch it to the right VLAN, label it and document it.',
            'content' => ['scene' => 'server-room', 'pass_mark' => 70, 'variants' => [],
                'job' => ['minutes' => 8, 'customer' => 'Thabo in Finance moved to desk 14 this morning and has had no network since. His wall socket is labelled D14.'],
                'steps' => [
                    ['id' => 'where', 'type' => 'choose', 'prompt' => 'Thabo’s PC says “Network cable unplugged”, and the cable from his PC to the wall is fine. Where do you look next?', 'answer' => 0, 'outcome' => 'SS-3.3',
                        'options' => ['The patch panel: wall socket D14 is wired to panel port 14. Check it is patched to the switch.', 'Reinstall Windows on his PC.', 'Replace his PC.'],
                        'hints' => ['Follow the cable from the wall back to the network.'], 'why' => 'Work along the path: PC, wall socket, patch panel, switch. A new desk is often simply not patched.',
                        'wrong' => [['on' => '*', 'effect' => 'none', 'message' => '“Cable unplugged” is a physical link problem. Software or a new PC will not fix it.']]],
                    ['id' => 'door', 'type' => 'tap', 'target' => 'rack-door', 'prompt' => 'Open the network rack.', 'sets' => ['rack-door' => 'open'], 'outcome' => 'SS-3.4', 'hints' => ['The glass door.'], 'why' => 'The patch panel is at the top of the rack.'],
                    ['id' => 'trace', 'type' => 'place', 'target' => 'tester', 'slot' => 'port-14', 'prompt' => 'Use the cable tester to confirm panel port 14 is the cable from desk D14.', 'sets' => ['tester' => 'testing', 'port-14' => 'found'], 'outcome' => 'SS-3.4',
                        'hints' => ['Pick up the yellow tester, then tap port 14 on the patch panel.'], 'why' => 'Labels can be wrong after a move. Testing proves which port is his before you patch anything.'],
                    ['id' => 'patch', 'type' => 'place', 'target' => 'patch-cable', 'slot' => 'port-14', 'prompt' => 'Patch port 14 to the free switch port.', 'sets' => ['patch-cable' => 'in', 'port-14' => 'patched', 'switch-port' => 'up', 'tester' => 'bench'], 'outcome' => 'SS-3.2',
                        'hints' => ['The blue patch cable on the cart, then port 14.'], 'why' => 'The switch port light turns green when the link comes up.'],
                    ['id' => 'vlan', 'type' => 'choose', 'prompt' => 'The link is up. Thabo works in Finance. Which VLAN should his switch port be on?', 'answer' => 0, 'outcome' => 'SS-3.1',
                        'options' => ['The Finance VLAN from the IP plan, so he gets the right address and can reach Finance’s servers.', 'Any VLAN: it works either way.', 'The guest Wi-Fi VLAN, because it is open.'],
                        'hints' => ['Check the IP plan.'], 'why' => 'VLANs keep departments apart. The wrong one means no access, or access to what he should not see.',
                        'wrong' => [['on' => 'option:1', 'effect' => 'none', 'message' => 'On the wrong VLAN he gets the wrong address and cannot reach Finance’s shares.'], ['on' => 'option:2', 'effect' => 'none', 'message' => 'Guest networks cannot reach company servers, and putting staff on them breaks security rules.']]],
                    ['id' => 'label', 'type' => 'place', 'target' => 'label', 'slot' => 'patch-cable', 'prompt' => 'Label the patch cable: D14 and the switch port.', 'sets' => ['label' => 'on'], 'outcome' => 'SS-3.4',
                        'hints' => ['The white label on the cart, then the cable.'], 'why' => 'Labelled cables save the next technician hours of tracing.'],
                    ['id' => 'docs', 'type' => 'tap', 'target' => 'asset', 'prompt' => 'Update the network records: D14, panel port 14, switch port and VLAN.', 'sets' => ['asset' => 'updated'], 'outcome' => 'SS-3.4',
                        'hints' => ['The tablet on the cart.'], 'why' => 'Documentation that matches the rack is what makes the next fault quick to fix.'],
                    ['id' => 'confirm', 'type' => 'choose', 'prompt' => 'How do you close the ticket?', 'answer' => 0, 'outcome' => 'SS-5.4',
                        'options' => ['Ask Thabo to check his email and the shared drive, then close the ticket saying what you did.', 'Close it as soon as the light is green.', 'Leave it open, just in case.'],
                        'hints' => ['Who decides it is fixed?'], 'why' => 'The user confirms it works for them. The ticket records the fix for next time.',
                        'wrong' => [['on' => 'option:1', 'effect' => 'customer', 'message' => 'A green light is not proof Thabo can work: the VLAN or his login could still be wrong.'], ['on' => 'option:2', 'effect' => 'none', 'message' => 'Open tickets that are already fixed hide the real queue.']]],
                    ['id' => 'close', 'type' => 'tap', 'target' => 'rack-door', 'prompt' => 'Close the rack.', 'sets' => ['rack-door' => 'closed'], 'outcome' => 'SS-3.4', 'hints' => ['The glass door.'], 'why' => 'Closed racks keep the airflow right and the equipment secure.'],
                ]],
        ],
    ];

    /** Practical tasks (real-job runs that land in the assessor's queue). */
    public const TASKS = [['SS-P01', 'Replace a failed disk under change control', 'SS-S01']];
}
