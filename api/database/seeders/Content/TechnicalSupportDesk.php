<?php

declare(strict_types=1);

namespace Database\Seeders\Content;

/**
 * Sprint C5b: two service-desk jobs for the outcomes that had only one simulator each: multi-factor recovery
 * (TS-5.3) and knowledge articles (TS-6.3, with escalation TS-1.4). Each has two causes. Written by Mayura
 * Consultancy Services; published for the pilot with no subject-expert review on record (validated with V1).
 *
 * Choice steps: the right answer is written first (index 0); the app shuffles the order for learners.
 */
final class TechnicalSupportDesk
{
    public const FAMILIES = [];

    public const LESSONS = [];

    public const TESTS = [];

    /** @return list<array<string, mixed>> */
    public static function scenarios(): array
    {
        return [self::mfa(), self::article()];
    }

    /** @return array<string, mixed> */
    private static function mfa(): array
    {
        return [
            'code' => 'TS-S32', 'title' => 'A new phone, no codes', 'summary' => 'A caller lost the phone with her sign-in app. Prove who she is before you touch her account, then re-enrol her safely; or spot the attacker and report it.', 'minutes' => 7, 'weight' => 1,
            'family' => 'Accounts and access', 'difficulty' => 'tough', 'outcomes' => ['TS-5.2', 'TS-5.3', 'TS-6.2'],
            'content' => ['scene' => 'helpdesk-desk', 'pass_mark' => 70,
                'variants' => [
                    ['id' => 'real', 'label' => 'The real Thandeka: the call-back confirms her', 'start' => ['mfa-case' => 'open']],
                    ['id' => 'fake', 'label' => 'An attacker: the call-back reaches the real Thandeka, who lost nothing', 'start' => ['mfa-case' => 'open']],
                ],
                'job' => ['minutes' => 7, 'customer' => 'A caller says she is Thandeka Mokoena from Sales. Her phone with the sign-in app was stolen; she is at a client and needs her codes reset now.'],
                'steps' => [
                    ['id' => 'first', 'type' => 'choose', 'prompt' => 'She is in a hurry and upset. What do you do first?', 'answer' => 0, 'outcome' => 'TS-5.2',
                        'options' => ['Stay calm and friendly, ask for her employee number, and tell her you will call her back on the number in her HR record', 'Remove her authenticator straight away: she sounds genuine', 'Read her the recovery codes over the phone'],
                        'hints' => ['Who is she, really?'], 'why' => 'Attackers sound urgent and upset too. Only the call-back proves who it is.'],
                    ['id' => 'call', 'type' => 'tap', 'target' => 'mfa-verify', 'only' => ['real'], 'prompt' => 'Call back on the number in the HR record.', 'sets' => ['mfa-case' => 'verified'], 'outcome' => 'TS-5.2',
                        'hints' => ['The Directory, then the call-back button.'], 'why' => 'Thandeka answers, confirms the theft and her employee number.'],
                    ['id' => 'callf', 'type' => 'tap', 'target' => 'mfa-verify', 'only' => ['fake'], 'prompt' => 'Call back on the number in the HR record.', 'sets' => ['mfa-case' => 'failed'], 'outcome' => 'TS-5.2',
                        'hints' => ['The Directory, then the call-back button.'], 'why' => 'The real Thandeka answers from her desk: her phone is in her hand.'],
                    // The real user: remove the lost device, re-enrol, and close safely.
                    ['id' => 'remove', 'type' => 'tap', 'target' => 'mfa-remove', 'only' => ['real'], 'prompt' => 'Remove the authenticator on the lost phone from her account.', 'sets' => ['mfa-case' => 'removed'], 'outcome' => 'TS-5.3',
                        'hints' => ['Remove old authenticator.'], 'why' => 'The stolen phone must no longer be able to approve sign-ins.'],
                    ['id' => 'enrol', 'type' => 'tap', 'target' => 'mfa-enrol', 'only' => ['real'], 'prompt' => 'Send the enrolment link to her work email, for her new phone.', 'sets' => ['mfa-case' => 'sent'], 'outcome' => 'TS-5.3',
                        'hints' => ['Send enrolment link.'], 'why' => 'She sets up the new phone herself; you never handle her codes.'],
                    ['id' => 'guide', 'type' => 'choose', 'only' => ['real'], 'prompt' => 'She has the link open. What do you tell her?', 'answer' => 0, 'outcome' => 'TS-5.3',
                        'options' => ['Scan the code with the app on the new phone, approve one test sign-in with me on the line, and keep the new recovery codes somewhere safe, not in her email', 'Send you a photo of the code so you can do it for her', 'Skip it until she is back at the office'],
                        'hints' => ['Test it while you are both on the call.'], 'why' => 'A tested sign-in proves the new phone works before you hang up.'],
                    ['id' => 'note', 'type' => 'choose', 'only' => ['real'], 'prompt' => 'What goes on the ticket?', 'answer' => 0, 'outcome' => 'TS-5.2',
                        'options' => ['Identity confirmed by call-back to HR number; old authenticator removed; new phone enrolled and tested; stolen phone reported to her manager', 'Reset MFA.', 'User asked nicely, so I reset it.'],
                        'hints' => ['How you verified, what you changed, how you tested.'], 'why' => 'An audit must show the identity check came before the change.'],
                    // The attacker: change nothing, report.
                    ['id' => 'spot', 'type' => 'choose', 'only' => ['fake'], 'prompt' => 'The real Thandeka has her phone and never called. What now?', 'answer' => 0, 'outcome' => 'TS-5.2',
                        'options' => ['Change nothing on her account and report it to the security lead as a suspected social-engineering attempt, with the caller’s number and time', 'Reset the codes anyway, to be safe', 'Call the first caller back and tell them they were caught'],
                        'hints' => ['Someone tried to take over her account.'], 'why' => 'This is how account takeovers start; security needs the details at once.'],
                    ['id' => 'report', 'type' => 'tap', 'target' => 'sec-report', 'only' => ['fake'], 'prompt' => 'Report it to the security lead.', 'sets' => ['mfa-case' => 'reported'], 'outcome' => 'TS-5.2',
                        'hints' => ['The red button in the Directory.'], 'why' => 'Fast reporting lets security warn others and watch her account.'],
                    ['id' => 'tell', 'type' => 'choose', 'only' => ['fake'], 'prompt' => 'What do you tell the real Thandeka?', 'answer' => 0, 'outcome' => 'TS-6.2',
                        'options' => ['Someone pretended to be her; nothing was changed; never approve a sign-in she didn’t start, and tell IT if she gets odd prompts', 'Nothing: it might scare her', 'Change her password and read it to her'],
                        'hints' => ['Calm, clear, and what to watch for.'], 'why' => 'She is the first to notice if the attacker tries again.'],
                ]],
        ];
    }

    /** @return array<string, mixed> */
    private static function article(): array
    {
        return [
            'code' => 'TS-S33', 'title' => 'Write it up once', 'summary' => 'The same printer fault keeps coming back. Write the knowledge article so the next person fixes it in minutes, and knows when to escalate.', 'minutes' => 6, 'weight' => 1,
            'family' => 'Service desk tickets', 'difficulty' => 'medium', 'outcomes' => ['TS-6.3', 'TS-1.4', 'TS-1.3'],
            'content' => ['scene' => 'helpdesk-desk', 'pass_mark' => 70,
                'variants' => [
                    ['id' => 'staff', 'label' => 'An article for the IT team', 'start' => []],
                    ['id' => 'users', 'label' => 'A quick guide for staff', 'start' => []],
                ],
                'job' => ['minutes' => 6, 'customer' => 'Your team lead: “Ticket 101 is the fourth ‘can’t print’ this month, same cause every time. Please write it up in the knowledge base.”'],
                'steps' => [
                    ['id' => 'new', 'type' => 'tap', 'target' => 'kb-new', 'prompt' => 'Open the Knowledge base and start a new article.', 'sets' => ['kb-draft' => 'draft'], 'outcome' => 'TS-6.3',
                        'hints' => ['The Knowledge base window, then New article.'], 'why' => 'One good article saves every future call.'],
                    ['id' => 'title', 'type' => 'choose', 'prompt' => 'Which title will people find when they search?', 'answer' => 0, 'outcome' => 'TS-6.3',
                        'options' => ['Printer: PC gets a 169.254 address and can’t print', 'Printer issue', 'FIX FOR SIPHO'],
                        'hints' => ['The symptom people type into search.'], 'why' => 'People search for what they see, not for a person’s name.'],
                    ['id' => 'body', 'type' => 'choose', 'only' => ['staff'], 'prompt' => 'What goes in the IT team’s article?', 'answer' => 0, 'outcome' => 'TS-6.3',
                        'options' => ['Symptom; cause (no address from DHCP); the exact fix (ipconfig /release then /renew); how to confirm (ping the printer); and when to escalate', 'Just “restart it”', 'The whole ticket history, copied in'],
                        'hints' => ['Symptom, cause, fix, check, escalate.'], 'why' => 'The steps in order let anyone fix it the same way.'],
                    ['id' => 'bodyu', 'type' => 'choose', 'only' => ['users'], 'prompt' => 'What goes in the quick guide for staff?', 'answer' => 0, 'outcome' => 'TS-6.3',
                        'options' => ['Plain words: check the cable clicks in, restart the PC, and if it still won’t print, log a ticket with the printer name and a photo of the error', 'The ipconfig commands and admin steps', 'A link to the network diagram'],
                        'hints' => ['What a non-technical person can safely do.'], 'why' => 'Users get simple safe steps; admin steps stay with IT.'],
                    ['id' => 'escalate', 'type' => 'choose', 'prompt' => 'When should the fix be escalated to the network team, and with what?', 'answer' => 0, 'outcome' => 'TS-1.4',
                        'options' => ['If renewing still gives 169.254: escalate with the PC name, wall port, ipconfig output, time, and the user’s contact', 'Never: keep trying', 'Straight away, with “printer broken”'],
                        'hints' => ['Symptoms, tests done, contact details.'], 'why' => 'The network team can act at once without calling the user back.'],
                    ['id' => 'send', 'type' => 'tap', 'target' => 'kb-publish', 'prompt' => 'Send the article for review.', 'sets' => ['kb-draft' => 'review'], 'outcome' => 'TS-6.3',
                        'hints' => ['Send for review, in the Knowledge base.'], 'why' => 'A second pair of eyes catches mistakes before everyone follows them.'],
                    ['id' => 'link', 'type' => 'choose', 'prompt' => 'Last step?', 'answer' => 0, 'outcome' => 'TS-1.3',
                        'options' => ['Link the article to ticket 101 and the earlier tickets, and ask your mentor to review it', 'Delete the old tickets', 'Email it to everyone in the company'],
                        'hints' => ['Connect it to the tickets that caused it.'], 'why' => 'Linked tickets show the article is working when the calls stop.'],
                ]],
        ];
    }
}
