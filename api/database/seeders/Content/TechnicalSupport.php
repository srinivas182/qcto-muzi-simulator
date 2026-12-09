<?php

declare(strict_types=1);

namespace Database\Seeders\Content;

/**
 * Content wave 1 (CW1): Technical Support to full coverage. Every outcome TS-1.1 to TS-6.4 gets a lesson, a
 * simulator step and draft questions. Written by Mayura Consultancy Services from the programme's duty areas and
 * common service-desk practice, in plain words for second-language readers.
 *
 * NOT reviewed by a subject expert: lessons and simulators are published for the pilot with no review on record,
 * and the question banks are drafts. Muzi's Technical Support SME signs them off in HQ Studio.
 *
 * Choice steps and checks: the right answer is written first (index 0); the app shuffles options for learners.
 */
final class TechnicalSupport
{
    public const PROGRAMME = 'technical-support';

    /** W9 skill families and difficulty for the simulators that came before this wave (set only if HQ left them empty). */
    public const FAMILIES = [
        'TS-S01' => ['Hardware', 'medium'], 'TS-S02' => ['Service desk tickets', 'easy'], 'TS-S03' => ['Service desk tickets', 'easy'],
    ];

    /** @var list<array{code: string, title: string, summary: string, minutes: int, outcomes: list<string>, blocks: list<array<string, mixed>>}> */
    public const LESSONS = [
        [
            'code' => 'TS-L04', 'title' => 'Working a ticket to the end', 'summary' => 'Update, close only when the user agrees, and escalate with everything the next person needs.', 'minutes' => 5, 'outcomes' => ['TS-1.3', 'TS-1.4'],
            'blocks' => [
                ['type' => 'narration', 'script' => 'A ticket is a story that anyone in the team can pick up. Every step you take goes into it, so nobody has to ask the user the same questions twice.'],
                ['type' => 'explainer', 'icons' => ['ticket', 'checklist', 'person', 'check', 'team'], 'highlights' => ['status', 'step', 'confirm', 'close', 'escalate'],
                    'captions' => ['Set the status as you work: open, in progress, waiting.', 'Write each step you take and what you saw.', 'Ask the user to confirm it works for them.', 'Close only after they agree.', 'Stuck? Escalate with symptoms, tests and contact details.']],
                ['type' => 'keypoints', 'items' => ['Update the status every time it changes', 'Write what you checked, what you saw and what you did', 'Close only after the user confirms it works', 'Escalate with symptoms, tests done and how to reach the user']],
                ['type' => 'text', 'body' => 'When you **escalate**, the next team must be able to start straight away. Give them the symptoms, every test you already did and the result, how many people are affected, and the user’s name and number. “VPN broken, please check” makes them start from zero.'],
                ['type' => 'check', 'prompt' => 'You reconnected Sipho’s printer. When do you close the ticket?', 'options' => ['After Sipho prints a page and says it works', 'As soon as the printer shows online', 'At the end of the day'], 'answer' => 0, 'explain' => 'The user decides if it is fixed. A ticket closed too early comes back angrier.', 'outcome' => 'TS-1.3'],
                ['type' => 'check', 'prompt' => 'Which escalation note helps the network team most?', 'options' => ['“Durban branch, 14 users, VPN fails since 08:10. Gateway 10.20.0.1 does not answer ping; internet works. Contact: branch manager 031 555 0142.”', '“VPN down in Durban, please fix.”', '“Users are complaining again.”'], 'answer' => 0, 'explain' => 'Symptoms, tests done, impact and a contact: they can start at once.', 'outcome' => 'TS-1.4'],
                ['type' => 'cards', 'fronts' => ['Work note', 'Escalate', 'Resolved', 'Closed'], 'backs' => ['What you checked, saw and did, in order', 'Pass the ticket to a team that can go further, with everything you know', 'You think it is fixed; the user still has to confirm', 'The user confirmed it works; the ticket is finished']],
                ['type' => 'try', 'activity_code' => 'TS-S04'],
            ],
        ],
        [
            'code' => 'TS-L05', 'title' => 'New PCs in, old PCs out', 'summary' => 'Set up a workstation and record it; replace parts safely; retire old equipment without leaking data.', 'minutes' => 6, 'outcomes' => ['TS-2.1', 'TS-2.3', 'TS-2.4'],
            'blocks' => [
                ['type' => 'narration', 'script' => 'Equipment has a life: it arrives, it is set up, it is repaired, and one day it leaves. At each stage there is a record to keep, and at the end, data to protect.'],
                ['type' => 'keypoints', 'items' => ['Unpack, connect, then install the company image or settings', 'Label it and record the serial number in the asset register', 'Replace parts only with power off, unplugged, strap on', 'Wipe data securely before e-waste, and record the wipe']],
                ['type' => 'text', 'body' => 'The **asset register** says who has which device, where it is and its serial number. If a laptop is stolen or breaks under warranty, the register is the first place everyone looks.'],
                ['type' => 'text', 'body' => 'A retired drive still holds payslips, emails and ID numbers. Under POPIA that data must not leak. Use the approved wiping tool (or destroy the drive), record it, and only then hand the equipment to a registered e-waste recycler.'],
                ['type' => 'check', 'prompt' => 'A new PC is working on the user’s desk. What is still missing?', 'options' => ['A label and an entry in the asset register', 'Nothing: it works', 'A new keyboard'], 'answer' => 0, 'explain' => 'Unrecorded equipment gets lost, and warranty claims fail without a serial number.', 'outcome' => 'TS-2.1'],
                ['type' => 'check', 'prompt' => 'Old PCs are going to e-waste. What happens to their drives first?', 'options' => ['Wipe them with the approved tool (or destroy them) and record it', 'Nothing: e-waste is recycled anyway', 'Give them to staff to reuse'], 'answer' => 0, 'explain' => 'Personal data must be destroyed before equipment leaves the company.', 'outcome' => 'TS-2.4'],
                ['type' => 'check', 'prompt' => 'Your supervisor asks you to replace a laptop drive. What comes before you open it?', 'options' => ['Back up the data, shut down, unplug and put the strap on', 'Open it quickly: the user is waiting', 'Order a new laptop'], 'answer' => 0, 'explain' => 'Data first, then safety. Then the repair.', 'outcome' => 'TS-2.3'],
                ['type' => 'try', 'activity_code' => 'TS-S07'],
            ],
        ],
        [
            'code' => 'TS-L06', 'title' => 'When Windows misbehaves', 'summary' => 'Install and update software properly, and find why a PC is slow or an app crashes.', 'minutes' => 5, 'outcomes' => ['TS-3.1', 'TS-3.2'],
            'blocks' => [
                ['type' => 'narration', 'script' => '“My computer is so slow!” You will hear it every day. Guessing wastes time. A few checks, in order, usually find the cause.'],
                ['type' => 'keypoints', 'items' => ['Ask: since when, and what changed?', 'Check free disk space and memory use in Task Manager', 'Look for updates waiting, and start-up programs', 'Repair or reinstall the app before you rebuild Windows']],
                ['type' => 'text', 'body' => 'Install only approved software, from the company’s source, with a licence. Updates fix security holes, so plan them with the user instead of skipping them.'],
                ['type' => 'check', 'prompt' => 'A PC became slow yesterday. What do you ask first?', 'options' => ['“What changed yesterday? Anything new installed or updated?”', '“Shall I reinstall Windows?”', '“Have you tried a new PC?”'], 'answer' => 0, 'explain' => 'A recent change is the most common cause, and the quickest to undo.', 'outcome' => 'TS-3.2'],
                ['type' => 'check', 'prompt' => 'Excel shows “licence not valid”. What is the right fix?', 'options' => ['Sign in with the company account or assign a licence through the proper request', 'Download a free copy from the internet', 'Tell the user to use another program forever'], 'answer' => 0, 'explain' => 'Licences come from the company, never from unknown downloads.', 'outcome' => 'TS-3.1'],
                ['type' => 'cards', 'fronts' => ['Task Manager', 'Start-up programs', 'Repair install', 'Licence'], 'backs' => ['Shows which programs use the processor, memory and disk', 'Programs that start with Windows and slow the start-up', 'Fixes an app without losing the user’s settings', 'Permission to use software, linked to the company account']],
            ],
        ],
        [
            'code' => 'TS-L07', 'title' => 'Malware and backups', 'summary' => 'Spot malware, use only approved tools, report it, and keep users’ data safe.', 'minutes' => 6, 'outcomes' => ['TS-3.3', 'TS-3.4'],
            'blocks' => [
                ['type' => 'narration', 'script' => 'One click on a fake email can lock a whole office’s files. Your job is to stop it early, use the approved tools, and tell the security lead every time.'],
                ['type' => 'explainer', 'icons' => ['mail', 'warning', 'shield', 'lock', 'database'], 'highlights' => ['strange', 'report', 'approved', 'disconnect', 'backup'],
                    'captions' => ['A strange link, a rush, a spelling mistake in the address.', 'Report it: do not just delete it.', 'Scan only with the approved security tools.', 'Files changing name? Disconnect the PC from the network.', 'A tested backup turns a disaster into a delay.']],
                ['type' => 'keypoints', 'items' => ['Never run a scanner downloaded from the internet', 'Report every suspected incident to the security lead', 'Back up only with the user’s consent, to an approved place', 'A backup counts only after you open files from it']],
                ['type' => 'check', 'prompt' => 'Files on a PC are being renamed to .locked. What do you do first?', 'options' => ['Disconnect it from the network and call the security lead', 'Restart it and see if it stops', 'Email the files to yourself to save them'], 'answer' => 0, 'explain' => 'Cut it off so it cannot spread, and get security involved at once.', 'outcome' => 'TS-3.3'],
                ['type' => 'check', 'prompt' => 'Before you rebuild a user’s laptop, what do you need about their files?', 'options' => ['Their consent, a backup to an approved place, and a check that it opens', 'Nothing: rebuilding keeps files', 'Their password, written on the ticket'], 'answer' => 0, 'explain' => 'Their data, their consent, and a backup you have proven works.', 'outcome' => 'TS-3.4'],
                ['type' => 'try', 'activity_code' => 'TS-S06'],
            ],
        ],
        [
            'code' => 'TS-L08', 'title' => 'Getting people connected', 'summary' => 'Networks, shared drives and printers; ipconfig, ping and tracert; email, VPN and reporting faults.', 'minutes' => 7, 'outcomes' => ['TS-4.1', 'TS-4.2', 'TS-4.3', 'TS-4.4'],
            'blocks' => [
                ['type' => 'narration', 'script' => '“I can’t get on the network.” Three small commands tell you where the problem is: on the PC, on the local network, or further away.'],
                ['type' => 'explainer', 'icons' => ['laptop', 'network', 'server', 'cloud', 'ticket'], 'highlights' => ['ipconfig', '169.254', 'renew', 'ping', 'report'],
                    'captions' => ['ipconfig shows the PC’s address.', 'An address starting 169.254 means it got no address from the network.', 'ipconfig /release then /renew asks for a new one.', 'ping the gateway, then the server: where does it stop?', 'Beyond your desk? Report it with your test results.']],
                ['type' => 'keypoints', 'items' => ['ipconfig: does the PC have a proper address?', 'ping: can it reach the gateway, the server, the internet?', 'tracert: where on the way does it stop?', 'VPN and email: set up exactly as the company procedure says']],
                ['type' => 'text', 'body' => 'If one person is off, look at their PC and cable. If a whole floor or branch is off, it is the network equipment or the internet provider: report it to the responsible team with your ping and tracert results, and tell the users what is happening.'],
                ['type' => 'check', 'prompt' => 'ipconfig shows 169.254.12.40. What does it mean?', 'options' => ['The PC did not get an address from the network', 'The PC is working perfectly', 'The internet is down for everyone'], 'answer' => 0, 'explain' => '169.254 is the address a PC gives itself when nothing answered.', 'outcome' => 'TS-4.2'],
                ['type' => 'check', 'prompt' => 'Ping to the gateway works, but ping to the branch server fails for all 14 users. What next?', 'options' => ['Report it to the network team with the test results and number of users', 'Reinstall Windows on every PC', 'Tell users to work from home forever'], 'answer' => 0, 'explain' => 'Their PCs are fine; the fault is further along. The network team needs your evidence.', 'outcome' => 'TS-4.4'],
                ['type' => 'check', 'prompt' => 'A user wants their email on a new phone. How do you set it up?', 'options' => ['Follow the company procedure: approved app, their account, and multi-factor sign-in', 'Give them your own password to test it', 'Forward all their email to a free account'], 'answer' => 0, 'explain' => 'Company procedure keeps company mail safe.', 'outcome' => 'TS-4.3'],
                ['type' => 'try', 'activity_code' => 'TS-S08'],
            ],
        ],
        [
            'code' => 'TS-L09', 'title' => 'Accounts and access, safely', 'summary' => 'Only on an authorised request, only after checking who it is; MFA; joiners, movers and leavers.', 'minutes' => 6, 'outcomes' => ['TS-5.1', 'TS-5.2', 'TS-5.3', 'TS-5.4'],
            'blocks' => [
                ['type' => 'narration', 'script' => 'A caller says she is from Finance and needs her password reset, now. It could be her. It could be someone pretending. A few questions protect her, and the company.'],
                ['type' => 'keypoints', 'items' => ['Check who it is before any reset or change', 'Create, change or disable accounts only on an authorised request', 'Help with multi-factor sign-in (MFA) enrolment and recovery', 'Follow the joiner, mover and leaver checklist every time']],
                ['type' => 'text', 'body' => '**Joiner:** account, mailbox, the right groups, a device. **Mover:** add the new access and remove the old. **Leaver:** disable the account on the last day, collect devices, hand over files to the manager. Missing a step leaves doors open.'],
                ['type' => 'check', 'prompt' => 'A caller asks for a password reset. What first?', 'options' => ['Verify who it is the way the procedure says (for example employee number and a call back)', 'Reset it: she sounds friendly', 'Ask her to email her password instead'], 'answer' => 0, 'explain' => 'Pretending to be a colleague is the easiest way to steal an account.', 'outcome' => 'TS-5.2'],
                ['type' => 'check', 'prompt' => 'A manager messages you: “Give Thabo access to the payroll folder.” What do you need?', 'options' => ['An authorised request, logged the way the procedure says', 'Nothing: managers can ask for anything', 'Thabo’s password'], 'answer' => 0, 'explain' => 'Access changes need a proper request on record.', 'outcome' => 'TS-5.1'],
                ['type' => 'check', 'prompt' => 'A user lost her phone with the authenticator app. What do you do?', 'options' => ['Verify her identity, then follow the MFA recovery steps and remove the lost phone', 'Switch off MFA for her account', 'Give her someone else’s code'], 'answer' => 0, 'explain' => 'Recovery keeps the account protected; switching MFA off does not.', 'outcome' => 'TS-5.3'],
                ['type' => 'try', 'activity_code' => 'TS-S05'],
            ],
        ],
        [
            'code' => 'TS-L10', 'title' => 'Sharing what you know', 'summary' => 'Knowledge-base articles for repeat problems, and a clean handover at shift end.', 'minutes' => 4, 'outcomes' => ['TS-6.3', 'TS-6.4'],
            'blocks' => [
                ['type' => 'narration', 'script' => 'If you fix the same problem three times, write it down once. And when your shift ends, the next person should not have to guess what you were doing.'],
                ['type' => 'keypoints', 'items' => ['Knowledge article: the problem in the user’s words, the cause, the steps, how to check', 'Short steps, one action each, with screenshots if you can', 'Handover: open tickets, what is waiting, what is urgent', 'Give names and numbers, not “that guy from Finance”']],
                ['type' => 'check', 'prompt' => 'Which is the best title for a knowledge article?', 'options' => ['“Printer shows offline after Windows update: how to fix”', '“Printer stuff”', '“IMPORTANT read this”'], 'answer' => 0, 'explain' => 'Users and colleagues search with the words they see.', 'outcome' => 'TS-6.3'],
                ['type' => 'check', 'prompt' => 'Your shift ends with ticket 102 escalated. What do you hand over?', 'options' => ['The ticket number, what was tested, who it went to and when to chase', '“Durban is still broken”', 'Nothing: it is on the system'], 'answer' => 0, 'explain' => 'A clear handover means no user waits because nobody followed up.', 'outcome' => 'TS-6.4'],
            ],
        ],
    ];

    /** @var list<array{code: string, title: string, summary: string, minutes: int, weight: int, family: string, difficulty: string, outcomes: list<string>, content: array<string, mixed>}> */
    public const SCENARIOS = [
        [
            'code' => 'TS-S04', 'title' => 'A whole branch without VPN', 'summary' => 'Prioritise, test, and escalate a branch outage so the network team can act at once.', 'minutes' => 8, 'weight' => 2,
            'family' => 'Networks and connectivity', 'difficulty' => 'medium', 'outcomes' => ['TS-1.2', 'TS-1.4', 'TS-4.2', 'TS-4.4', 'TS-6.4'],
            'content' => ['scene' => 'helpdesk-desk', 'pass_mark' => 70, 'variants' => [],
                'job' => ['minutes' => 8, 'customer' => 'The Durban branch manager: 14 staff have had no VPN since 08:10 and month-end is today.'],
                'steps' => [
                    ['id' => 'open', 'type' => 'tap', 'target' => 'ticket-102', 'prompt' => 'Open the Durban ticket.', 'sets' => [], 'outcome' => 'TS-1.2', 'hints' => ['Ticket 102 in your queue.'], 'why' => 'Read the whole ticket before you act.'],
                    ['id' => 'prio', 'type' => 'tap', 'target' => 'prio-high', 'prompt' => 'Fourteen people cannot work on month-end. Set the priority.', 'sets' => ['ticket-102' => 'high'], 'outcome' => 'TS-1.2',
                        'hints' => ['Many people stuck, and a deadline.'], 'why' => 'Impact (14 people) and urgency (month-end) make it high.',
                        'wrong' => [['on' => 'prio-low', 'effect' => 'customer', 'message' => 'Fourteen people idle on month-end is not low priority.']]],
                    ['id' => 'ping', 'type' => 'type', 'target' => 'term', 'prompt' => 'In the command prompt, test whether a branch PC reaches its gateway (10.20.4.1).', 'answers' => ['ping 10.20.4.1'], 'sets' => [], 'outcome' => 'TS-4.2',
                        'hints' => ['ping, then the gateway address.'], 'why' => 'If the gateway answers, the branch PCs and local network are fine.'],
                    ['id' => 'where', 'type' => 'choose', 'prompt' => 'The gateway answers. VPN still fails for all 14. Where is the fault most likely?', 'answer' => 0, 'outcome' => 'TS-4.4',
                        'options' => ['Beyond the branch: the VPN link or the provider, so the network team must look', 'In each of the 14 PCs', 'In the branch manager’s password'], 'hints' => ['Everyone is off, but the local network works.'], 'why' => 'When everyone in one place fails the same way, look at what they share.'],
                    ['id' => 'note', 'type' => 'choose', 'prompt' => 'Write the work note before you escalate. Which one?', 'answer' => 0, 'outcome' => 'TS-1.4',
                        'options' => ['“14 users, VPN down since 08:10. Gateway 10.20.4.1 answers ping; VPN tunnel fails. Contact: branch manager 031 555 0142.”', '“VPN down.”', '“Users angry, please hurry.”'], 'hints' => ['Symptoms, tests, impact, contact.'], 'why' => 'The network team starts where you stopped, not from zero.'],
                    ['id' => 'escalate', 'type' => 'tap', 'target' => 'ticket-escalate', 'prompt' => 'Escalate it to the network team.', 'sets' => ['ticket-102' => 'escalated'], 'outcome' => 'TS-1.4', 'hints' => ['The escalate button.'], 'why' => 'They can check the VPN link and the provider; you can’t from the desk.',
                        'wrong' => [['on' => 'ticket-resolve', 'effect' => 'customer', 'message' => 'It isn’t fixed. Resolving it hides a branch that still can’t work.']]],
                    ['id' => 'handover', 'type' => 'choose', 'prompt' => 'Your shift ends in ten minutes. What do you tell the next agent?', 'answer' => 0, 'outcome' => 'TS-6.4',
                        'options' => ['“Ticket 102 escalated to network at 09:05, high. Chase at 10:00 and update the branch manager.”', '“Durban is a mess, good luck.”', 'Nothing: it is in the system.'], 'hints' => ['What, who, when to follow up.'], 'why' => 'A clear handover means nobody forgets the branch.'],
                ]],
        ],
        [
            'code' => 'TS-S05', 'title' => 'Locked out after leave', 'summary' => 'Check who it is, unlock and reset safely, and sort out her lost authenticator.', 'minutes' => 7, 'weight' => 1,
            'family' => 'Accounts and access', 'difficulty' => 'easy', 'outcomes' => ['TS-5.1', 'TS-5.2', 'TS-5.3'],
            'content' => ['scene' => 'helpdesk-desk', 'pass_mark' => 70, 'variants' => [],
                'job' => ['minutes' => 7, 'customer' => 'Sipho Dlamini (Finance) is back from leave, locked out, and has a new phone.'],
                'steps' => [
                    ['id' => 'verify', 'type' => 'choose', 'critical' => true, 'prompt' => 'Sipho calls: “Please unlock me, I’m in a hurry.” What first?', 'answer' => 0, 'outcome' => 'TS-5.2',
                        'options' => ['Check his employee number against the directory and call him back on his work number', 'Unlock it: he sounds like Sipho', 'Ask him to tell you his old password'], 'hints' => ['The directory says how to check identity.'], 'why' => 'Anyone can say they are Sipho. The check protects his account.',
                        'wrong' => [['on' => 'option:1', 'effect' => 'customer', 'message' => 'That is exactly how attackers get in: by sounding friendly and in a hurry.'], ['on' => 'option:2', 'effect' => 'customer', 'message' => 'Never ask for a password.']]],
                    ['id' => 'unlock', 'type' => 'tap', 'target' => 'user-unlock', 'prompt' => 'He is verified. Unlock his account.', 'sets' => ['user-unlock' => 'unlocked'], 'outcome' => 'TS-5.1', 'hints' => ['Directory, then Unlock account.'], 'why' => 'Five failed sign-ins locked it; the verified owner may have it back.'],
                    ['id' => 'reset', 'type' => 'tap', 'target' => 'user-reset', 'prompt' => 'He has forgotten the password. Send a reset.', 'sets' => [], 'outcome' => 'TS-5.2', 'hints' => ['Reset password, in the directory.'], 'why' => 'The reset goes to him, and he must change it at first sign-in.'],
                    ['id' => 'mfa', 'type' => 'choose', 'prompt' => 'His authenticator app was on his old phone. What now?', 'answer' => 0, 'outcome' => 'TS-5.3',
                        'options' => ['Remove the old phone from his account and help him enrol the new one', 'Switch multi-factor sign-in off for him', 'Read him the codes from your own phone'], 'hints' => ['Keep MFA, change the device.'], 'why' => 'MFA stays on; only the device changes.'],
                    ['id' => 'record', 'type' => 'choose', 'prompt' => 'What goes on the ticket?', 'answer' => 0, 'outcome' => 'TS-5.1',
                        'options' => ['How you verified him, the unlock, the reset and the MFA change, with times', '“Done.”', 'His new password'], 'hints' => ['Enough to show it was done properly.'], 'why' => 'Access changes must be traceable, and passwords never go on tickets.'],
                ]],
        ],
        [
            'code' => 'TS-S06', 'title' => 'The “mailbox full” email', 'summary' => 'Spot a phishing email, report it, and keep a colleague’s files safe.', 'minutes' => 6, 'weight' => 1,
            'family' => 'Security and data', 'difficulty' => 'easy', 'outcomes' => ['TS-3.3', 'TS-3.4'],
            'content' => ['scene' => 'office-desk', 'pass_mark' => 70, 'variants' => [],
                'job' => ['minutes' => 6, 'customer' => 'Lerato asks you to look at her inbox: something feels wrong.'],
                'steps' => [
                    ['id' => 'look', 'type' => 'choose', 'prompt' => 'One email says “URGENT: your mailbox is full, sign in here” from it-help@rnail-secure.co. What do you notice?', 'answer' => 0, 'outcome' => 'TS-3.3',
                        'options' => ['The address is fake (rnail, not mail), it is urgent, and it wants a sign-in: phishing', 'It is from IT, so it is safe', 'The mailbox really is full'], 'hints' => ['Read the sender’s address letter by letter.'], 'why' => 'Fake address, pressure and a sign-in link are the classic signs.'],
                    ['id' => 'report', 'type' => 'tap', 'target' => 'mail-report', 'prompt' => 'Report it the approved way.', 'sets' => ['mail-phish' => 'reported'], 'outcome' => 'TS-3.3', 'hints' => ['The Report phishing button.'], 'why' => 'Reporting lets security block it for everyone, not just Lerato.',
                        'wrong' => [['on' => 'mail-phish', 'effect' => 'customer', 'message' => 'Don’t open it: report it from the inbox.'], ['on' => 'mail-reply', 'effect' => 'customer', 'message' => 'Never reply to a phishing email.']]],
                    ['id' => 'tell', 'type' => 'choose', 'prompt' => 'Lerato says she clicked the link yesterday but didn’t type anything. What do you do?', 'answer' => 0, 'outcome' => 'TS-3.3',
                        'options' => ['Tell the security lead now, and scan her PC with the approved tool', 'Nothing: she didn’t type anything', 'Download a free cleaner from the internet'], 'hints' => ['Security needs to know every time.'], 'why' => 'A click can be enough. Security decides; you report and use approved tools.'],
                    ['id' => 'share', 'type' => 'tap', 'target' => 'share-internal', 'prompt' => 'Her sales file has customer names. She wants to share it: share it safely.', 'sets' => ['share-internal' => 'done'], 'outcome' => 'TS-3.4', 'hints' => ['Files, then colleagues only.'], 'why' => 'Customer data stays inside the company (POPIA).',
                        'wrong' => [['on' => 'share-public', 'effect' => 'customer', 'message' => 'Anyone with the link could see customer names. Share with colleagues only.']]],
                    ['id' => 'backup', 'type' => 'choose', 'prompt' => 'Lerato asks: “Are my files backed up?” How do you answer honestly?', 'answer' => 0, 'outcome' => 'TS-3.4',
                        'options' => ['Check the backup for her folder and open one file from it, then tell her', '“Yes, always.”', '“Copy them to a flash drive to be safe.”'], 'hints' => ['Prove it before you promise.'], 'why' => 'A backup is only real once you have opened something from it.'],
                ]],
        ],
        [
            'code' => 'TS-S07', 'title' => 'A failing drive in a manager’s laptop', 'summary' => 'Back up with consent, swap the drive safely, reinstall, restore, and retire the old drive properly.', 'minutes' => 12, 'weight' => 2,
            'family' => 'Hardware', 'difficulty' => 'tough', 'outcomes' => ['TS-2.1', 'TS-2.3', 'TS-2.4', 'TS-3.1', 'TS-3.4'],
            'content' => ['scene' => 'laptop-bench', 'pass_mark' => 70, 'variants' => [],
                'job' => ['minutes' => 12, 'customer' => 'Ms Naidoo’s laptop clicks and freezes. Your supervisor approved a new drive; her reports are on it.'],
                'steps' => [
                    ['id' => 'start', 'type' => 'tap', 'target' => 'laptop-power', 'prompt' => 'Start the laptop so you can back up her files.', 'sets' => ['laptop-power' => 'on', 'screen' => 'ok'], 'outcome' => 'TS-3.4', 'hints' => ['The power button.'], 'why' => 'Get the data off while the old drive still works.'],
                    ['id' => 'copy', 'type' => 'tap', 'target' => 'backup', 'critical' => true, 'prompt' => 'She agreed. Plug in the approved backup drive and copy her files.', 'sets' => ['backup' => 'plugged'], 'outcome' => 'TS-3.4', 'hints' => ['The black drive on the mat.'], 'why' => 'Her consent and a backup come before anything else.'],
                    ['id' => 'verify', 'type' => 'choose', 'prompt' => 'The copy finished. How do you know it worked?', 'answer' => 0, 'sets' => ['backup' => 'done'], 'outcome' => 'TS-3.4',
                        'options' => ['Open a few files from the backup and compare the folder sizes', '“Finished” means it worked', 'Ask her to check next month'], 'hints' => ['Open something from the backup.'], 'why' => 'Only an opened file proves the backup.'],
                    ['id' => 'shutdown', 'type' => 'tap', 'target' => 'laptop-power', 'prompt' => 'Shut the laptop down.', 'sets' => ['laptop-power' => 'off', 'screen' => 'off'], 'outcome' => 'TS-2.3', 'hints' => ['The power button.'], 'why' => 'Never open a running laptop.'],
                    ['id' => 'unplug', 'type' => 'tap', 'target' => 'charger', 'critical' => true, 'prompt' => 'Unplug the charger.', 'sets' => ['charger' => 'out'], 'outcome' => 'TS-2.3', 'hints' => ['The charger behind the laptop.'], 'why' => 'With the charger in, the board is live.',
                        'wrong' => [['on' => 'bottom-panel', 'effect' => 'spark', 'message' => 'The charger is still in: the board is live.']]],
                    ['id' => 'strap', 'type' => 'tap', 'target' => 'strap', 'prompt' => 'Put on your antistatic strap.', 'sets' => ['strap' => 'on'], 'outcome' => 'TS-2.3', 'hints' => ['The blue strap.'], 'why' => 'Static can kill parts without any sign.'],
                    ['id' => 'flip', 'type' => 'tap', 'target' => 'laptop-lid', 'prompt' => 'Close the lid and turn it over.', 'sets' => ['laptop-lid' => 'closed'], 'outcome' => 'TS-2.3', 'hints' => ['Tap the screen.'], 'why' => 'Work cover-up on the mat.'],
                    ['id' => 'cover', 'type' => 'place', 'target' => 'screwdriver', 'slot' => 'bottom-panel', 'prompt' => 'Undo the screws and lift off the cover.', 'sets' => ['bottom-panel' => 'open'], 'outcome' => 'TS-2.3', 'hints' => ['Screwdriver, then the cover.'], 'why' => 'Keep the screws in order: lengths differ.'],
                    ['id' => 'battery', 'type' => 'tap', 'target' => 'battery', 'critical' => true, 'prompt' => 'Disconnect the battery first.', 'sets' => ['battery' => 'disconnected'], 'outcome' => 'TS-2.3', 'hints' => ['The white connector.'], 'why' => 'The battery powers the board even with the charger out.',
                        'wrong' => [['on' => 'ssd-old', 'effect' => 'spark', 'message' => 'Disconnect the battery before you take anything out.']]],
                    ['id' => 'oldout', 'type' => 'tap', 'target' => 'ssd-old', 'prompt' => 'Take out the failing drive.', 'sets' => ['ssd-old' => 'out', 'm2-slot' => 'empty'], 'outcome' => 'TS-2.3', 'hints' => ['The red drive.'], 'why' => 'Lift it a little and slide it out at an angle.'],
                    ['id' => 'newin', 'type' => 'place', 'target' => 'ssd-new', 'slot' => 'm2-slot', 'prompt' => 'Fit the new drive.', 'sets' => ['ssd-new' => 'in', 'm2-slot' => 'full'], 'outcome' => 'TS-2.3', 'hints' => ['The blue SSD, then the slot.'], 'why' => 'The supervisor approved this exact part.'],
                    ['id' => 'reconnect', 'type' => 'tap', 'target' => 'battery', 'prompt' => 'Reconnect the battery.', 'sets' => ['battery' => 'connected'], 'outcome' => 'TS-2.3', 'hints' => ['The white connector.'], 'why' => 'The battery goes back last.'],
                    ['id' => 'close', 'type' => 'place', 'target' => 'screwdriver', 'slot' => 'bottom-panel', 'prompt' => 'Put the cover back on.', 'sets' => ['bottom-panel' => 'closed'], 'outcome' => 'TS-2.3', 'hints' => ['Screwdriver, then the cover.'], 'why' => 'Each screw back in its own hole.'],
                    ['id' => 'upright', 'type' => 'tap', 'target' => 'laptop-lid', 'prompt' => 'Turn it over and open the lid.', 'sets' => ['laptop-lid' => 'open'], 'outcome' => 'TS-2.3', 'hints' => ['Tap the laptop.'], 'why' => 'Now set it up for her again.'],
                    ['id' => 'plug', 'type' => 'tap', 'target' => 'charger', 'prompt' => 'Plug the charger back in.', 'sets' => ['charger' => 'in'], 'outcome' => 'TS-2.1', 'hints' => ['The charger.'], 'why' => 'Installing takes a while: keep it on power.'],
                    ['id' => 'image', 'type' => 'choose', 'prompt' => 'The new drive is empty. How do you set it up?', 'answer' => 0, 'outcome' => 'TS-3.1',
                        'options' => ['Install the company image (Windows, apps, settings) and then the updates', 'Install whatever Windows you have on a flash drive', 'Give it back empty'], 'hints' => ['The company’s standard set-up.'], 'why' => 'The company image is licensed, secure and the same for everyone.'],
                    ['id' => 'boot', 'type' => 'tap', 'target' => 'laptop-power', 'prompt' => 'Start it and check it comes up properly.', 'sets' => ['laptop-power' => 'on', 'screen' => 'ok'], 'outcome' => 'TS-2.1', 'hints' => ['The power button.'], 'why' => 'Test before you return it.'],
                    ['id' => 'restore', 'type' => 'choose', 'prompt' => 'What about her files and the records?', 'answer' => 0, 'outcome' => 'TS-2.1',
                        'options' => ['Restore her files, ask her to open her reports, and record the new drive’s serial in the asset register', 'Leave the files on the backup drive for her', 'Delete the backup straight away'], 'hints' => ['Her data back, and the paperwork.'], 'why' => 'She checks her own files, and the register shows what is inside her laptop now.'],
                    ['id' => 'olddrive', 'type' => 'choose', 'prompt' => 'And the old drive?', 'answer' => 0, 'outcome' => 'TS-2.4',
                        'options' => ['Wipe it with the approved tool or have it destroyed, record it, then send it to e-waste', 'Put it in the drawer for spares', 'Throw it in the bin'], 'hints' => ['Her data is still on it.'], 'why' => 'POPIA: the data must be destroyed, and the record proves it.'],
                ]],
        ],
        [
            'code' => 'TS-S08', 'title' => 'Sipho can’t print, again', 'summary' => 'Find a PC with no network address, fix it, confirm with the user and write it up for next time.', 'minutes' => 8, 'weight' => 1,
            'family' => 'Networks and connectivity', 'difficulty' => 'medium', 'outcomes' => ['TS-1.3', 'TS-4.1', 'TS-4.2', 'TS-6.3'],
            'content' => ['scene' => 'helpdesk-desk', 'pass_mark' => 70, 'variants' => [],
                'job' => ['minutes' => 8, 'customer' => 'Sipho (Finance) can’t print to the 2nd-floor printer. It is the third time this month.'],
                'steps' => [
                    ['id' => 'open', 'type' => 'tap', 'target' => 'ticket-101', 'prompt' => 'Open Sipho’s ticket and set it to in progress.', 'sets' => ['ticket-101' => 'open'], 'outcome' => 'TS-1.3', 'hints' => ['Ticket 101.'], 'why' => 'The status tells everyone someone is on it.'],
                    ['id' => 'ipconfig', 'type' => 'type', 'target' => 'term', 'prompt' => 'In the command prompt on his PC, check its network address.', 'answers' => ['ipconfig', 'ipconfig /all'], 'sets' => [], 'outcome' => 'TS-4.2', 'hints' => ['One word: ipconfig.'], 'why' => 'Start with the PC itself.'],
                    ['id' => 'read', 'type' => 'choose', 'prompt' => 'It shows 169.254.12.40 and no gateway. What does that mean?', 'answer' => 0, 'outcome' => 'TS-4.2',
                        'options' => ['The PC got no address from the network', 'The printer is broken', 'The internet is down'], 'hints' => ['169.254 is a self-given address.'], 'why' => 'No address, no network, no printing.'],
                    ['id' => 'renew', 'type' => 'type', 'target' => 'term', 'prompt' => 'Ask the network for a new address.', 'answers' => ['ipconfig /renew'], 'sets' => [], 'outcome' => 'TS-4.1', 'hints' => ['ipconfig with /renew.'], 'why' => 'Renewing asks the DHCP server again.'],
                    ['id' => 'pingprn', 'type' => 'type', 'target' => 'term', 'prompt' => 'He now has 10.20.4.57. Test that he reaches the printer (10.20.9.15).', 'answers' => ['ping 10.20.9.15'], 'sets' => [], 'outcome' => 'TS-4.1', 'hints' => ['ping and the printer’s address.'], 'why' => 'Prove the path to the printer before you call it fixed.'],
                    ['id' => 'confirm', 'type' => 'choose', 'prompt' => 'The printer answers. What next?', 'answer' => 0, 'outcome' => 'TS-1.3',
                        'options' => ['Ask Sipho to print a page and confirm it worked', 'Resolve the ticket now', 'Tell him to restart and call back'], 'hints' => ['He decides if it is fixed.'], 'why' => 'Close only after the user confirms.'],
                    ['id' => 'resolve', 'type' => 'tap', 'target' => 'ticket-resolve', 'prompt' => 'Sipho printed his payslip report. Resolve the ticket.', 'sets' => ['ticket-101' => 'resolved'], 'outcome' => 'TS-1.3', 'hints' => ['The Resolve button.'], 'why' => 'Now it is really fixed.'],
                    ['id' => 'kb', 'type' => 'choose', 'prompt' => 'This is the third time this month. What do you do about that?', 'answer' => 0, 'outcome' => 'TS-6.3',
                        'options' => ['Write a knowledge article (“PC shows 169.254: renew the address”) and flag the repeat to the network team', 'Nothing: it’s fixed again', 'Tell Sipho to stop breaking it'], 'hints' => ['Repeat problems deserve an article and a root cause.'], 'why' => 'The next agent fixes it in a minute, and someone looks at why it keeps happening.'],
                ]],
        ],
        [
            'code' => 'TS-S09', 'title' => 'A new starter’s first morning', 'summary' => 'Set up a joiner properly: desk, network, email and VPN, then hand over clearly.', 'minutes' => 6, 'weight' => 1,
            'family' => 'Accounts and access', 'difficulty' => 'medium', 'outcomes' => ['TS-2.1', 'TS-4.3', 'TS-5.4', 'TS-6.1'],
            'content' => ['scene' => 'phone-call', 'voice' => 'female', 'pass_mark' => 70, 'variants' => [],
                'job' => ['minutes' => 6, 'customer' => 'Ayesha starts in Sales today. Her manager calls the desk at 07:45.'],
                'steps' => [
                    ['id' => 'greet', 'type' => 'choose', 'moment' => 'greet', 'line' => 'Hi, it’s Nadia from Sales. Ayesha starts today. Is she ready?', 'prompt' => 'Answer the call.', 'answer' => 0, 'outcome' => 'TS-6.1',
                        'options' => ['Good morning Nadia, service desk, this is Thabo. Let me check her joiner request.', 'Who?', 'We’re very busy today.'], 'hints' => ['Who you are, and that you’ll check.'], 'why' => 'A calm, clear start sets up the whole call.'],
                    ['id' => 'request', 'type' => 'choose', 'moment' => 'verify', 'line' => 'Can you just copy my access to her account?', 'prompt' => 'What do you say?', 'answer' => 0, 'outcome' => 'TS-5.4',
                        'options' => ['I’ll set up exactly what the approved joiner request lists for her role, so she gets what she needs and no more.', 'Sure, I’ll copy all of yours.', 'Give her your password for today.'], 'hints' => ['The joiner checklist and the approved request.'], 'why' => 'Copying a manager’s access gives a new starter far more than her job needs.'],
                    ['id' => 'desk', 'type' => 'choose', 'moment' => 'resolve', 'line' => 'And her laptop?', 'prompt' => 'Her laptop is still in its box.', 'answer' => 0, 'outcome' => 'TS-2.1',
                        'options' => ['I’ll bring it up, connect it, sign her in to the company image, label it and record it against her name.', 'She can unpack it herself.', 'She can use the spare one in the store room.'], 'hints' => ['Set up, label, record.'], 'why' => 'Recorded equipment is equipment you can find and support.'],
                    ['id' => 'vpn', 'type' => 'choose', 'moment' => 'resolve', 'line' => 'She’ll work from home on Fridays. Email on her phone too?', 'prompt' => 'Remote access and email.', 'answer' => 0, 'outcome' => 'TS-4.3',
                        'options' => ['I’ll set up the VPN and email on her phone the company way, with multi-factor sign-in, and show her how.', 'I’ll forward her email to her Gmail.', 'She doesn’t need VPN: she can use the shared password.'], 'hints' => ['Company procedure, MFA.'], 'why' => 'Remote access is a door into the company: it is set up the approved way.'],
                    ['id' => 'close', 'type' => 'choose', 'moment' => 'close', 'line' => 'Great. Anything else?', 'prompt' => 'Close the call.', 'answer' => 0, 'outcome' => 'TS-6.1',
                        'options' => ['I’ll have her ready by 08:30 and show her the basics. The ticket number is in your email, and I’ll note it for the afternoon shift.', 'No. Bye.', 'Call back if it doesn’t work.'], 'hints' => ['When, what next, and a reference.'], 'why' => 'She knows when, and the next shift knows what was done.'],
                ]],
        ],
    ];

    /**
     * Draft question banks, one knowledge test per duty area, 4 questions per outcome (2 single-choice and 1
     * multiple-choice or short answer, plus 1 scenario question). Saved as drafts: a test is published only after
     * an SME review (the platform enforces it).
     *
     * @var list<array{code: string, title: string, outcomes: list<string>, questions: list<array<string, mixed>>}>
     */
    public const TESTS = [
        ['code' => 'TS-K01', 'title' => 'Knowledge check: service desk and tickets', 'outcomes' => ['TS-1.1', 'TS-1.2', 'TS-1.3', 'TS-1.4'], 'questions' => [
            ['type' => 'single', 'outcome' => 'TS-1.1', 'prompt' => 'A user walks up to your desk with a problem. What do you do before you help?', 'options' => ['Log it as a ticket with their details and the problem', 'Fix it and forget it', 'Ask them to email instead'], 'answer' => 0, 'explain' => 'Every request is logged, however it arrives.'],
            ['type' => 'multi', 'outcome' => 'TS-1.1', 'prompt' => 'Which details belong in a new ticket? Choose all that apply.', 'options' => ['The user’s name and contact number', 'The problem in their own words', 'Since when it has happened', 'The user’s password'], 'answer' => [0, 1, 2], 'explain' => 'Who, what and when. Never a password.'],
            ['type' => 'single', 'outcome' => 'TS-1.1', 'prompt' => 'Which channels can a request come in by?', 'options' => ['Phone, email, walk-in or the portal: all are logged the same way', 'Only the portal counts', 'Only phone calls count'], 'answer' => 0, 'explain' => 'However it arrives, it becomes a ticket.'],
            ['type' => 'short', 'outcome' => 'TS-1.1', 'prompt' => 'Write a one-line ticket summary for: “Hi, it’s Lerato in Finance, 011 555 0101, my screen has been flickering since this morning.”', 'model_answer' => 'Lerato (Finance, 011 555 0101): monitor flickering since this morning.', 'marks' => 2],
            ['type' => 'single', 'outcome' => 'TS-1.2', 'prompt' => 'What sets a ticket’s priority?', 'options' => ['Impact and urgency', 'Who called first', 'How senior the caller is'], 'answer' => 0, 'explain' => 'How many are affected, and how soon it matters.'],
            ['type' => 'single', 'outcome' => 'TS-1.2', 'prompt' => 'What does an SLA tell you?', 'options' => ['How quickly each priority must be handled', 'Which software to install', 'Who may reset passwords'], 'answer' => 0, 'explain' => 'Service level agreement: response and fix times per priority.'],
            ['type' => 'single', 'outcome' => 'TS-1.2', 'prompt' => 'Payroll cannot run for 200 staff on pay day; one user wants a bigger monitor. Which is higher?', 'options' => ['Payroll', 'The monitor', 'Both are equal'], 'answer' => 0, 'explain' => 'High impact and urgent beats a nice-to-have.'],
            ['type' => 'multi', 'outcome' => 'TS-1.2', 'prompt' => 'Which make a ticket more urgent? Choose all that apply.', 'options' => ['Many people cannot work', 'A deadline today', 'The caller shouts', 'A security risk'], 'answer' => [0, 1, 3], 'explain' => 'Impact, deadlines and risk, not volume.'],
            ['type' => 'single', 'outcome' => 'TS-1.3', 'prompt' => 'When may you close a ticket?', 'options' => ['After the user confirms it works', 'When you think it is fixed', 'At the end of your shift'], 'answer' => 0, 'explain' => 'The user confirms.'],
            ['type' => 'single', 'outcome' => 'TS-1.3', 'prompt' => 'Why do you record each step in the ticket?', 'options' => ['So anyone can continue without asking the user again', 'To make the ticket longer', 'Because managers like reading'], 'answer' => 0, 'explain' => 'A ticket is shared knowledge.'],
            ['type' => 'single', 'outcome' => 'TS-1.3', 'prompt' => 'You are waiting for a part. What status fits?', 'options' => ['Waiting (on supplier), with a note', 'Closed', 'Resolved'], 'answer' => 0, 'explain' => 'The status shows where it really stands.'],
            ['type' => 'short', 'outcome' => 'TS-1.3', 'prompt' => 'Write a work note for: you replaced a mouse, the user tested it, and it works.', 'model_answer' => 'Replaced faulty mouse with a new one; user tested clicking and scrolling and confirmed it works.', 'marks' => 2],
            ['type' => 'single', 'outcome' => 'TS-1.4', 'prompt' => 'When should you escalate?', 'options' => ['When the fix is beyond your access or skills, or the SLA is at risk', 'Never: always solve it yourself', 'As soon as a ticket arrives'], 'answer' => 0, 'explain' => 'Escalate early enough to meet the SLA.'],
            ['type' => 'multi', 'outcome' => 'TS-1.4', 'prompt' => 'What goes into an escalation? Choose all that apply.', 'options' => ['Symptoms', 'Tests already done and results', 'The user’s contact details', 'Your opinion of the user'], 'answer' => [0, 1, 2], 'explain' => 'Facts and a contact.'],
            ['type' => 'single', 'outcome' => 'TS-1.4', 'prompt' => 'After escalating, who keeps the user informed?', 'options' => ['The service desk, until the ticket is closed', 'Nobody', 'The user must ask'], 'answer' => 0, 'explain' => 'The desk owns the user’s experience.'],
            ['type' => 'short', 'outcome' => 'TS-1.4', 'prompt' => 'Write an escalation note: 6 users in Stores cannot reach the stock server since 10:00; their PCs reach the gateway.', 'model_answer' => '6 users in Stores cannot reach the stock server since 10:00. PCs have addresses and reach the gateway; the server does not answer. Escalating to the server team. Contact: Stores supervisor.', 'marks' => 3],
        ]],
        ['code' => 'TS-K02', 'title' => 'Knowledge check: hardware support', 'outcomes' => ['TS-2.1', 'TS-2.2', 'TS-2.3', 'TS-2.4'], 'questions' => [
            ['type' => 'single', 'outcome' => 'TS-2.1', 'prompt' => 'What is the asset register for?', 'options' => ['Recording each device, its serial number and who has it', 'Recording passwords', 'Recording lunch orders'], 'answer' => 0, 'explain' => 'It tracks the company’s equipment.'],
            ['type' => 'multi', 'outcome' => 'TS-2.1', 'prompt' => 'Setting up a new workstation includes… Choose all that apply.', 'options' => ['Unpacking and connecting it', 'Installing the company image or settings', 'Labelling it', 'Recording it in the asset register'], 'answer' => [0, 1, 2, 3], 'explain' => 'All four.'],
            ['type' => 'single', 'outcome' => 'TS-2.1', 'prompt' => 'Why use the company image instead of a home copy of Windows?', 'options' => ['It is licensed, secure and the same on every PC', 'It is faster to download from anywhere', 'It has games'], 'answer' => 0, 'explain' => 'Standard, licensed and supportable.'],
            ['type' => 'short', 'outcome' => 'TS-2.1', 'prompt' => 'List the three things you record in the asset register for a new laptop.', 'model_answer' => 'Serial number (and asset tag), the user it is assigned to, and the location or department.', 'marks' => 3],
            ['type' => 'single', 'outcome' => 'TS-2.2', 'prompt' => 'A monitor shows nothing. What is a quick substitution test?', 'options' => ['Try a known-good cable or monitor', 'Replace the motherboard', 'Reinstall Windows'], 'answer' => 0, 'explain' => 'Swap one part for a known-good one to find the fault.'],
            ['type' => 'single', 'outcome' => 'TS-2.2', 'prompt' => 'Repeated long beeps at start-up usually point to…', 'options' => ['Memory (RAM)', 'The keyboard', 'The printer'], 'answer' => 0, 'explain' => 'Beep codes point to the part.'],
            ['type' => 'single', 'outcome' => 'TS-2.2', 'prompt' => 'A PC is completely dead: no lights, no fans. What do you check first?', 'options' => ['Power: the wall switch, cable and power supply', 'The hard drive', 'The user’s password'], 'answer' => 0, 'explain' => 'Simplest first.'],
            ['type' => 'multi', 'outcome' => 'TS-2.2', 'prompt' => 'Which are diagnostic tools or methods? Choose all that apply.', 'options' => ['Substitution with known-good parts', 'Beep codes and start-up messages', 'Built-in hardware diagnostics', 'Guessing'], 'answer' => [0, 1, 2], 'explain' => 'Evidence, not guesses.'],
            ['type' => 'single', 'outcome' => 'TS-2.3', 'prompt' => 'Where do you clip the antistatic strap?', 'options' => ['Bare metal on the case', 'A painted panel', 'The RAM'], 'answer' => 0, 'explain' => 'Bare metal conducts.'],
            ['type' => 'single', 'outcome' => 'TS-2.3', 'prompt' => 'Before replacing a part inside a PC, you…', 'options' => ['Shut down, switch off and unplug it', 'Leave it on to save time', 'Only switch off the monitor'], 'answer' => 0, 'explain' => 'Power off and unplugged, every time.'],
            ['type' => 'single', 'outcome' => 'TS-2.3', 'prompt' => 'Who approves a part replacement while you are training?', 'options' => ['Your supervisor', 'The user', 'Nobody'], 'answer' => 0, 'explain' => 'Under supervision, as the programme states.'],
            ['type' => 'multi', 'outcome' => 'TS-2.3', 'prompt' => 'Correct handling of a RAM module: choose all that apply.', 'options' => ['Hold it by the edges', 'Line up the notch with the slot', 'Touch the gold pins to clean them', 'Wear the strap'], 'answer' => [0, 1, 3], 'explain' => 'Never touch the contacts.'],
            ['type' => 'single', 'outcome' => 'TS-2.4', 'prompt' => 'What must happen to a retired PC’s drive before e-waste?', 'options' => ['A secure wipe with the approved tool (or destruction), recorded', 'Nothing', 'Delete the user folder'], 'answer' => 0, 'explain' => 'Deleting files is not wiping.'],
            ['type' => 'single', 'outcome' => 'TS-2.4', 'prompt' => 'Who should receive e-waste?', 'options' => ['A registered e-waste recycler', 'The general rubbish bin', 'Whoever wants it'], 'answer' => 0, 'explain' => 'E-waste has toxic parts and data.'],
            ['type' => 'single', 'outcome' => 'TS-2.4', 'prompt' => 'Which law makes leaking personal data from old drives a problem in South Africa?', 'options' => ['POPIA', 'The Road Traffic Act', 'The Consumer Goods Act'], 'answer' => 0, 'explain' => 'Protection of Personal Information Act.'],
            ['type' => 'short', 'outcome' => 'TS-2.4', 'prompt' => 'Describe the steps to retire a laptop.', 'model_answer' => 'Back up or hand over the user’s files, remove it from the asset register as retired, wipe the drive with the approved tool (or destroy it) and record the wipe, then hand it to a registered e-waste recycler.', 'marks' => 4],
        ]],
        ['code' => 'TS-K03', 'title' => 'Knowledge check: operating systems and applications', 'outcomes' => ['TS-3.1', 'TS-3.2', 'TS-3.3', 'TS-3.4'], 'questions' => [
            ['type' => 'single', 'outcome' => 'TS-3.1', 'prompt' => 'Where may you install business software from?', 'options' => ['The company’s approved source, with a licence', 'Any website', 'A friend’s flash drive'], 'answer' => 0, 'explain' => 'Approved and licensed only.'],
            ['type' => 'single', 'outcome' => 'TS-3.1', 'prompt' => 'Why install updates?', 'options' => ['They fix security holes and bugs', 'They make the PC look new', 'They are optional decoration'], 'answer' => 0, 'explain' => 'Updates close holes attackers use.'],
            ['type' => 'single', 'outcome' => 'TS-3.1', 'prompt' => 'An app keeps crashing after an update. Before reinstalling Windows, you…', 'options' => ['Repair or reinstall the app', 'Format the drive', 'Buy a new PC'], 'answer' => 0, 'explain' => 'Smallest fix first.'],
            ['type' => 'short', 'outcome' => 'TS-3.1', 'prompt' => 'A user needs Adobe Reader. Describe how you install it properly.', 'model_answer' => 'Check it is approved, install it from the company software source or portal, apply updates, and confirm with the user that PDFs open.', 'marks' => 3],
            ['type' => 'single', 'outcome' => 'TS-3.2', 'prompt' => 'Which tool shows what is using the processor and memory?', 'options' => ['Task Manager', 'Notepad', 'Paint'], 'answer' => 0, 'explain' => 'Task Manager shows the load.'],
            ['type' => 'single', 'outcome' => 'TS-3.2', 'prompt' => 'A PC is slow since yesterday. What do you ask first?', 'options' => ['What changed yesterday?', 'Do you want a new PC?', 'Can I reinstall Windows?'], 'answer' => 0, 'explain' => 'Recent changes are the usual cause.'],
            ['type' => 'multi', 'outcome' => 'TS-3.2', 'prompt' => 'Common causes of slow start-up: choose all that apply.', 'options' => ['Too many start-up programs', 'A nearly full disk', 'Updates waiting to install', 'The colour of the wallpaper'], 'answer' => [0, 1, 2], 'explain' => 'Wallpaper colour does not matter.'],
            ['type' => 'single', 'outcome' => 'TS-3.2', 'prompt' => 'A user’s profile is corrupt (desktop empty, settings gone). What is safest?', 'options' => ['Back up their files, then create a fresh profile and copy the files back', 'Delete the profile at once', 'Tell them to live with it'], 'answer' => 0, 'explain' => 'Data first, then rebuild the profile.'],
            ['type' => 'single', 'outcome' => 'TS-3.3', 'prompt' => 'Files are being renamed to .locked. First action?', 'options' => ['Disconnect the PC from the network and alert the security lead', 'Restart it', 'Pay the ransom'], 'answer' => 0, 'explain' => 'Stop the spread, escalate.'],
            ['type' => 'multi', 'outcome' => 'TS-3.3', 'prompt' => 'Signs of a phishing email: choose all that apply.', 'options' => ['A sender address that is almost right', 'Pressure: “urgent”, “act now”', 'A link asking you to sign in', 'Your manager’s normal weekly update'], 'answer' => [0, 1, 2], 'explain' => 'Fake address, pressure and a sign-in link.'],
            ['type' => 'single', 'outcome' => 'TS-3.3', 'prompt' => 'Which scanning tool may you use?', 'options' => ['The company’s approved security tool', 'Any free cleaner from the internet', 'None: just delete files'], 'answer' => 0, 'explain' => 'Unknown tools can be malware themselves.'],
            ['type' => 'short', 'outcome' => 'TS-3.3', 'prompt' => 'A user clicked a suspicious link. Who do you tell, and what do you tell them?', 'model_answer' => 'Tell the security lead straight away: who clicked, when, which email or link, and what the user did after; then follow their instructions (for example scan with the approved tool, reset the password).', 'marks' => 3],
            ['type' => 'single', 'outcome' => 'TS-3.4', 'prompt' => 'When is a backup proven?', 'options' => ['When you have opened files from it', 'When the copy says “complete”', 'When the drive is full'], 'answer' => 0, 'explain' => 'Open to prove.'],
            ['type' => 'single', 'outcome' => 'TS-3.4', 'prompt' => 'What do you need before you back up a user’s personal files?', 'options' => ['Their consent', 'Their password', 'Nothing'], 'answer' => 0, 'explain' => 'Their data, their consent.'],
            ['type' => 'single', 'outcome' => 'TS-3.4', 'prompt' => 'Where may a user’s backup go?', 'options' => ['An approved company location or drive', 'Your personal cloud account', 'A public link'], 'answer' => 0, 'explain' => 'Approved places only.'],
            ['type' => 'short', 'outcome' => 'TS-3.4', 'prompt' => 'After restoring files to a new laptop, what do you do before closing the ticket?', 'model_answer' => 'Ask the user to open important files and confirm everything is there; keep the backup until they confirm; record it on the ticket.', 'marks' => 3],
        ]],
        ['code' => 'TS-K04', 'title' => 'Knowledge check: networks and connectivity', 'outcomes' => ['TS-4.1', 'TS-4.2', 'TS-4.3', 'TS-4.4'], 'questions' => [
            ['type' => 'single', 'outcome' => 'TS-4.1', 'prompt' => 'A user cannot see the shared drive. What do you check first?', 'options' => ['That the PC is on the network and the user has access', 'The keyboard', 'The monitor brightness'], 'answer' => 0, 'explain' => 'Connection, then permissions.'],
            ['type' => 'single', 'outcome' => 'TS-4.1', 'prompt' => 'To add a network printer for a user you need…', 'options' => ['The printer’s name or address and the approved driver', 'A new printer', 'The user’s password'], 'answer' => 0, 'explain' => 'Name or address and the right driver.'],
            ['type' => 'single', 'outcome' => 'TS-4.1', 'prompt' => 'A laptop won’t join the office Wi-Fi. A good first check is…', 'options' => ['Wi-Fi is on and the right network and credentials are used', 'Reinstall Windows', 'Replace the screen'], 'answer' => 0, 'explain' => 'Simple first.'],
            ['type' => 'short', 'outcome' => 'TS-4.1', 'prompt' => 'List the steps to map a shared drive for a user who has approved access.', 'model_answer' => 'Confirm access is approved, open File Explorer, Map network drive, choose a letter, enter the share path, reconnect at sign-in, and test opening a file with the user.', 'marks' => 3],
            ['type' => 'single', 'outcome' => 'TS-4.2', 'prompt' => 'An IP address that starts with 169.254 means…', 'options' => ['The PC got no address from the network', 'The PC is on the internet', 'The PC is a server'], 'answer' => 0, 'explain' => 'Self-assigned: no DHCP answer.'],
            ['type' => 'single', 'outcome' => 'TS-4.2', 'prompt' => 'Which command shows where along the way a connection stops?', 'options' => ['tracert', 'ipconfig', 'dir'], 'answer' => 0, 'explain' => 'tracert lists each hop.'],
            ['type' => 'single', 'outcome' => 'TS-4.2', 'prompt' => 'Ping to the gateway fails. Where is the problem likely?', 'options' => ['The PC, its cable or the local network', 'The internet provider', 'The email server'], 'answer' => 0, 'explain' => 'It can’t even reach the first step.'],
            ['type' => 'multi', 'outcome' => 'TS-4.2', 'prompt' => 'What does ipconfig show? Choose all that apply.', 'options' => ['The IP address', 'The subnet mask', 'The default gateway', 'The user’s files'], 'answer' => [0, 1, 2], 'explain' => 'Address settings, not files.'],
            ['type' => 'single', 'outcome' => 'TS-4.3', 'prompt' => 'How do you set up company email on a phone?', 'options' => ['Follow the company procedure with the approved app and multi-factor sign-in', 'Forward mail to a free account', 'Share your own login'], 'answer' => 0, 'explain' => 'Company procedure only.'],
            ['type' => 'single', 'outcome' => 'TS-4.3', 'prompt' => 'What is a VPN for?', 'options' => ['A secure connection to the company network from outside', 'Faster games', 'Printing'], 'answer' => 0, 'explain' => 'Secure remote access.'],
            ['type' => 'single', 'outcome' => 'TS-4.3', 'prompt' => 'A user wants remote access from a home PC that has no antivirus. What do you do?', 'options' => ['Follow procedure: only approved, protected devices get remote access', 'Set it up anyway', 'Give them a shared account'], 'answer' => 0, 'explain' => 'An unprotected device is a risk to everyone.'],
            ['type' => 'short', 'outcome' => 'TS-4.3', 'prompt' => 'Name three things to check when VPN won’t connect for one user.', 'model_answer' => 'Their internet works; the VPN app and settings match the procedure; their account and MFA are working (not locked or expired).', 'marks' => 3],
            ['type' => 'single', 'outcome' => 'TS-4.4', 'prompt' => 'A whole floor lost the network at once. Most likely cause?', 'options' => ['Shared equipment (a switch) or the provider', 'Every PC broke at once', 'Users changed their passwords'], 'answer' => 0, 'explain' => 'Many at once points to what they share.'],
            ['type' => 'single', 'outcome' => 'TS-4.4', 'prompt' => 'When reporting a suspected provider fault, include…', 'options' => ['Times, affected sites or users, and your ping and tracert results', 'Only “internet down”', 'The users’ passwords'], 'answer' => 0, 'explain' => 'Evidence speeds up the fix.'],
            ['type' => 'single', 'outcome' => 'TS-4.4', 'prompt' => 'While the network team works on an outage, you should…', 'options' => ['Keep users informed and update the ticket', 'Go home', 'Reinstall each PC'], 'answer' => 0, 'explain' => 'Communication keeps users calm.'],
            ['type' => 'short', 'outcome' => 'TS-4.4', 'prompt' => 'Write a short outage report for the network team: 3rd floor, 25 users, no network since 14:20, PCs show 169.254 addresses.', 'model_answer' => '3rd floor, 25 users, no network since 14:20. All PCs show 169.254 addresses (no DHCP). Suspect the floor switch or DHCP. Contact: floor supervisor.', 'marks' => 3],
        ]],
        ['code' => 'TS-K05', 'title' => 'Knowledge check: user accounts and access', 'outcomes' => ['TS-5.1', 'TS-5.2', 'TS-5.3', 'TS-5.4'], 'questions' => [
            ['type' => 'single', 'outcome' => 'TS-5.1', 'prompt' => 'You may create an account when…', 'options' => ['There is an authorised request on record', 'Someone asks in the corridor', 'The user emails from a personal address'], 'answer' => 0, 'explain' => 'Authorised requests only.'],
            ['type' => 'single', 'outcome' => 'TS-5.1', 'prompt' => 'A manager asks to give a temp “the same access as me”. You…', 'options' => ['Give only what the approved request lists for the role', 'Copy the manager’s access', 'Share the manager’s login'], 'answer' => 0, 'explain' => 'Least access needed.'],
            ['type' => 'single', 'outcome' => 'TS-5.1', 'prompt' => 'Why disable rather than delete a leaver’s account on their last day?', 'options' => ['Their files and mail can still be handed over, while nobody can sign in', 'Deleting is illegal', 'Disabling is faster to undo by the leaver'], 'answer' => 0, 'explain' => 'Lock it now, hand over data, delete later per policy.'],
            ['type' => 'short', 'outcome' => 'TS-5.1', 'prompt' => 'What must be on record before you change someone’s access?', 'model_answer' => 'An authorised request (from the right approver), what access is changed, and when and by whom it was done.', 'marks' => 2],
            ['type' => 'single', 'outcome' => 'TS-5.2', 'prompt' => 'Before a password reset, you…', 'options' => ['Verify the caller’s identity as the procedure says', 'Reset it straight away', 'Ask for their old password'], 'answer' => 0, 'explain' => 'Verify first.'],
            ['type' => 'multi', 'outcome' => 'TS-5.2', 'prompt' => 'Good ways to verify a caller: choose all that apply.', 'options' => ['Employee number checked against the directory', 'Calling back on their work number', 'A code sent to their registered device', 'They sound friendly'], 'answer' => [0, 1, 2], 'explain' => 'Facts you can check.'],
            ['type' => 'single', 'outcome' => 'TS-5.2', 'prompt' => 'Where may a new password be written?', 'options' => ['Nowhere: the user sets it, or it goes to them securely', 'On the ticket', 'On a sticky note on the screen'], 'answer' => 0, 'explain' => 'Never on tickets or notes.'],
            ['type' => 'single', 'outcome' => 'TS-5.2', 'prompt' => 'A caller pushes: “I’m the CEO, reset it now!” You…', 'options' => ['Stay polite and follow the same verification', 'Skip verification for the CEO', 'Hang up'], 'answer' => 0, 'explain' => 'Pressure is a classic trick; the rule is for everyone.'],
            ['type' => 'single', 'outcome' => 'TS-5.3', 'prompt' => 'What is multi-factor authentication (MFA)?', 'options' => ['Signing in with a password plus a second proof, like a code on a phone', 'Two passwords', 'A longer password'], 'answer' => 0, 'explain' => 'Something you know plus something you have.'],
            ['type' => 'single', 'outcome' => 'TS-5.3', 'prompt' => 'A user lost the phone with their authenticator. You…', 'options' => ['Verify them, remove the lost device, and enrol the new one', 'Switch MFA off', 'Use your own phone for their codes'], 'answer' => 0, 'explain' => 'Keep MFA on, change the device.'],
            ['type' => 'single', 'outcome' => 'TS-5.3', 'prompt' => 'Why is MFA worth the extra step?', 'options' => ['A stolen password alone can’t open the account', 'It makes passwords unnecessary', 'It speeds up sign-in'], 'answer' => 0, 'explain' => 'It stops most account takeovers.'],
            ['type' => 'short', 'outcome' => 'TS-5.3', 'prompt' => 'Explain MFA enrolment to a new user in two plain sentences.', 'model_answer' => 'Besides your password, you’ll confirm each sign-in on your phone. I’ll help you install the app and link it to your account now.', 'marks' => 2],
            ['type' => 'single', 'outcome' => 'TS-5.4', 'prompt' => 'A staff member moves from Sales to Finance. What happens to their Sales access?', 'options' => ['It is removed when the Finance access is added', 'They keep it', 'It is removed a year later'], 'answer' => 0, 'explain' => 'Movers lose old access.'],
            ['type' => 'multi', 'outcome' => 'TS-5.4', 'prompt' => 'Leaver checklist: choose all that apply.', 'options' => ['Disable the account on the last day', 'Collect laptop, phone and access card', 'Hand files over to the manager', 'Keep their account active in case they return'], 'answer' => [0, 1, 2], 'explain' => 'Close every door.'],
            ['type' => 'single', 'outcome' => 'TS-5.4', 'prompt' => 'Why follow the joiner checklist every time?', 'options' => ['So nothing is missed and new staff get only the access they need', 'To slow things down', 'Because it is long'], 'answer' => 0, 'explain' => 'Consistency prevents gaps.'],
            ['type' => 'short', 'outcome' => 'TS-5.4', 'prompt' => 'List four items on a joiner checklist.', 'model_answer' => 'Account created from the approved request; mailbox and the right groups; device set up, labelled and recorded; MFA enrolled and the user shown the basics.', 'marks' => 4],
        ]],
        ['code' => 'TS-K06', 'title' => 'Knowledge check: communication and knowledge sharing', 'outcomes' => ['TS-6.1', 'TS-6.2', 'TS-6.3', 'TS-6.4'], 'questions' => [
            ['type' => 'single', 'outcome' => 'TS-6.1', 'prompt' => 'Which explanation suits a non-technical user?', 'options' => ['“A memory part was loose, so the PC couldn’t start. I fixed it; please log in for me.”', '“The DIMM failed POST.”', '“Fixed.”'], 'answer' => 0, 'explain' => 'Plain words, what you did, and a check.'],
            ['type' => 'single', 'outcome' => 'TS-6.1', 'prompt' => 'How do you check the user understood?', 'options' => ['Ask them to show you or try it while you are there', 'Ask “OK?” and leave', 'Email a long manual'], 'answer' => 0, 'explain' => 'Let them do it.'],
            ['type' => 'single', 'outcome' => 'TS-6.1', 'prompt' => 'A user asks why their PC needs updates. Best answer?', 'options' => ['“Updates fix holes that attackers use, and some bugs. It takes ten minutes.”', '“Because I said so.”', '“Nobody knows.”'], 'answer' => 0, 'explain' => 'Short, true and plain.'],
            ['type' => 'short', 'outcome' => 'TS-6.1', 'prompt' => 'Explain, in plain words, why a user must not share their password.', 'model_answer' => 'Your password proves it is you. If someone else uses it, anything they do looks like it was you, and they can see your files and email.', 'marks' => 2],
            ['type' => 'single', 'outcome' => 'TS-6.2', 'prompt' => 'A user shouts that IT is useless. You…', 'options' => ['Stay calm, acknowledge the frustration, and focus on fixing it', 'Shout back', 'Hang up'], 'answer' => 0, 'explain' => 'Calm and focused.'],
            ['type' => 'single', 'outcome' => 'TS-6.2', 'prompt' => 'Which phrase calms a frustrated user?', 'options' => ['“I can hear this has cost you time. Let’s get it working.”', '“Calm down.”', '“It’s not my fault.”'], 'answer' => 0, 'explain' => 'Acknowledge, then act.'],
            ['type' => 'single', 'outcome' => 'TS-6.2', 'prompt' => 'A user doesn’t know what a “browser” is. You…', 'options' => ['Describe it by what they see: “the program you open websites with”', 'Laugh', 'Use more jargon'], 'answer' => 0, 'explain' => 'Meet them where they are.'],
            ['type' => 'short', 'outcome' => 'TS-6.2', 'prompt' => 'Write what you say to a user whose fix will take until tomorrow.', 'model_answer' => 'I know this is frustrating. The part arrives tomorrow morning; I’ll fit it by 10:00 and call you. In the meantime you can use the spare laptop.', 'marks' => 3],
            ['type' => 'single', 'outcome' => 'TS-6.3', 'prompt' => 'When should you write a knowledge-base article?', 'options' => ['When a problem keeps coming back', 'Never', 'Only for rare problems'], 'answer' => 0, 'explain' => 'Repeat problems.'],
            ['type' => 'multi', 'outcome' => 'TS-6.3', 'prompt' => 'A good knowledge article has… Choose all that apply.', 'options' => ['The problem in the user’s words', 'The cause', 'Short numbered steps', 'Your personal phone number'], 'answer' => [0, 1, 2], 'explain' => 'Searchable and step by step.'],
            ['type' => 'single', 'outcome' => 'TS-6.3', 'prompt' => 'Best title for an article?', 'options' => ['“Outlook asks for password again and again: fix”', '“Email stuff”', '“Read me”'], 'answer' => 0, 'explain' => 'Use the words people search with.'],
            ['type' => 'short', 'outcome' => 'TS-6.3', 'prompt' => 'Write three steps for a quick guide: “How to connect to the office Wi-Fi”.', 'model_answer' => '1. Click the Wi-Fi icon. 2. Choose the office network name. 3. Sign in with your company account and confirm the connection.', 'marks' => 3],
            ['type' => 'single', 'outcome' => 'TS-6.4', 'prompt' => 'At shift end, what goes in the handover?', 'options' => ['Open tickets, what is waiting on whom, and anything urgent', 'Nothing', 'Only the funny calls'], 'answer' => 0, 'explain' => 'What the next person must chase.'],
            ['type' => 'single', 'outcome' => 'TS-6.4', 'prompt' => 'Why include ticket numbers in a handover?', 'options' => ['So the next person finds the full history at once', 'To look busy', 'They are not needed'], 'answer' => 0, 'explain' => 'Numbers link to the facts.'],
            ['type' => 'single', 'outcome' => 'TS-6.4', 'prompt' => 'Escalating a ticket to another team is also a handover. What matters most?', 'options' => ['Everything you know, so they don’t start from zero', 'Speed: send it with no details', 'Adding your opinion of the user'], 'answer' => 0, 'explain' => 'Full facts.'],
            ['type' => 'short', 'outcome' => 'TS-6.4', 'prompt' => 'Write a two-line handover for: ticket 233 escalated to the server team at 15:10; the user is waiting for a call by 17:00.', 'model_answer' => 'Ticket 233 escalated to the server team at 15:10. Please chase them by 16:30 and call the user by 17:00 with an update.', 'marks' => 2],
        ]],
    ];
}
