<?php

declare(strict_types=1);

namespace Database\Seeders\Content;

/**
 * Content wave 3 (CW3): Cellphone Repair to 25 simulators, five skill families of five, so the W9 rotation gives
 * every learner a different job for Guided, Practice and Real job in every family. Written by Mayura Consultancy
 * Services from common repair-shop practice; NOT reviewed by a subject expert (published for the pilot only).
 *
 * Choice steps: the right answer is written first (index 0); the app shuffles the order for learners.
 */
final class CellphoneRepair25
{
    public const PROGRAMME = 'cellphone-repair';

    /** Five families of five: earlier jobs move into them, only where HQ hasn't chosen a family itself. */
    public const FAMILIES = [
        'CPR-S01' => ['Customer intake and handover', 'easy', 'Workshop and customers'],
        'CPR-S05' => ['Customer intake and handover', 'easy', 'Workshop and customers'],
        'CPR-S08' => ['Customer intake and handover', 'medium', 'Workshop and customers'],
        'CPR-S02' => ['Diagnostics', 'easy', 'Diagnostics and board work'],
        'CPR-S06' => ['Board and liquid damage', 'tough', 'Diagnostics and board work'],
    ];

    public const LESSONS = [];

    public const TESTS = [];

    /** Opening a phone to the battery connector (phone bench), for jobs that go inside. */
    private const OPEN = [
        ['id' => 'off', 'type' => 'tap', 'target' => 'phone-power', 'prompt' => 'Switch the phone off.', 'sets' => ['phone-power' => 'off', 'display' => 'off'], 'outcome' => 'CPR-3.1', 'hints' => ['The power button.'], 'why' => 'Never open a phone that is on.'],
        ['id' => 'strap', 'type' => 'tap', 'target' => 'strap', 'prompt' => 'Put on your antistatic strap.', 'sets' => ['strap' => 'on'], 'outcome' => 'CPR-3.1', 'hints' => ['The strap on the mat.'], 'why' => 'Static can kill chips without a mark.'],
        ['id' => 'heat', 'type' => 'tap', 'target' => 'heat-pad', 'prompt' => 'Warm the screen adhesive.', 'sets' => ['heat-pad' => 'on'], 'outcome' => 'CPR-3.1', 'hints' => ['The heat pad.'], 'why' => 'Warm glue lets go without cracking.'],
        ['id' => 'lift', 'type' => 'tap', 'target' => 'spudger', 'prompt' => 'Lift the screen with the suction cup and cut the glue with the plastic spudger.', 'sets' => ['screen-old' => 'lifted'], 'outcome' => 'CPR-3.1', 'hints' => ['The plastic tool.'], 'why' => 'Plastic can’t short anything.',
            'wrong' => [['on' => 'tweezers', 'effect' => 'spark', 'message' => 'Metal near the board and battery can short them. Use the plastic spudger.']]],
        ['id' => 'shield', 'type' => 'tap', 'target' => 'shield', 'prompt' => 'Take off the connector shield.', 'sets' => ['shield' => 'off', 'screw-short' => 'tray', 'screw-long' => 'tray'], 'outcome' => 'CPR-3.3', 'hints' => ['The metal cover.'], 'why' => 'Screws onto the mat, in order.'],
        ['id' => 'battery', 'type' => 'tap', 'target' => 'battery-plug', 'critical' => true, 'prompt' => 'Disconnect the battery.', 'sets' => ['battery-plug' => 'disconnected'], 'outcome' => 'CPR-3.1', 'hints' => ['The battery connector.'], 'why' => 'Battery off first, every time.',
            'wrong' => [['on' => 'flex-display', 'effect' => 'spark', 'message' => 'Battery first: unplugging anything else on a live board can kill it.']]],
    ];

    /** Closing up: battery last, screws in the right holes. */
    private const CLOSE = [
        ['id' => 'reconnect', 'type' => 'tap', 'target' => 'battery-plug', 'prompt' => 'Reconnect the battery.', 'sets' => ['battery-plug' => 'connected'], 'outcome' => 'CPR-3.3', 'hints' => ['The battery connector.'], 'why' => 'Battery goes back last.'],
        ['id' => 'shieldon', 'type' => 'tap', 'target' => 'shield', 'prompt' => 'Put the shield back.', 'sets' => ['shield' => 'on'], 'outcome' => 'CPR-3.3', 'hints' => ['The metal cover.'], 'why' => 'It protects the connectors.'],
        ['id' => 'short', 'type' => 'place', 'target' => 'screw-short', 'slot' => 'hole-board', 'prompt' => 'Short screw into the hole over the board.', 'sets' => ['screw-short' => 'in'], 'outcome' => 'CPR-3.3', 'hints' => ['Short screw, then the board hole.'], 'why' => 'A long screw here pierces the board.',
            'wrong' => [['on' => 'hole-board', 'effect' => 'spark', 'message' => 'That screw is too long for the hole over the board.']]],
        ['id' => 'long', 'type' => 'place', 'target' => 'screw-long', 'slot' => 'hole-frame', 'prompt' => 'Long screw into the frame.', 'sets' => ['screw-long' => 'in'], 'outcome' => 'CPR-3.3', 'hints' => ['Long screw, then the frame hole.'], 'why' => 'The frame takes the long one.'],
    ];

    /** @var list<array{code: string, title: string, summary: string, minutes: int, weight: int, family: string, difficulty: string, outcomes: list<string>, content: array<string, mixed>}> */
    public const SCENARIOS = [
        // ── Customer intake and handover ──────────────────────────────────────────────────────────────────────────
        [
            'code' => 'CPR-S09', 'title' => '“I need it back in an hour”', 'summary' => 'A rushed customer: be honest about time, agree a realistic quote and keep her trust.', 'minutes' => 5, 'weight' => 1,
            'family' => 'Customer intake and handover', 'difficulty' => 'easy', 'outcomes' => ['CPR-1.3', 'CPR-1.4', 'CPR-7.1'],
            'content' => ['scene' => 'shop-counter', 'voice' => 'female', 'pass_mark' => 70, 'variants' => [],
                'job' => ['minutes' => 5, 'customer' => 'Zanele’s screen is cracked. She has a job interview at three and wants it fixed in an hour.'],
                'steps' => [
                    ['id' => 'greet', 'type' => 'choose', 'moment' => 'greet', 'line' => 'Please, can you fix this in an hour? I have an interview at three!', 'prompt' => 'Greet her.', 'answer' => 0, 'outcome' => 'CPR-1.4',
                        'options' => ['Good luck with the interview! Let me look at it now and tell you honestly what’s possible.', 'Impossible.', 'Sure, no problem.'], 'hints' => ['Warm, then honest.'], 'why' => 'Promise only what you can keep.'],
                    ['id' => 'part', 'type' => 'choose', 'moment' => 'resolve', 'line' => 'Do you have the screen?', 'prompt' => 'You have an aftermarket screen in stock; the original arrives tomorrow.', 'answer' => 0, 'outcome' => 'CPR-7.1',
                        'options' => ['An aftermarket screen today in about 90 minutes, or the original tomorrow at ten. The original has better colour and a longer warranty.', 'Only original screens are good.', 'I’ll fit whatever I have.'], 'hints' => ['Both options, honestly.'], 'why' => 'She chooses with the facts: time, quality, price and warranty.'],
                    ['id' => 'time', 'type' => 'choose', 'moment' => 'resolve', 'line' => '90 minutes is too late… What can I do?', 'prompt' => 'Help with the real problem.', 'answer' => 0, 'outcome' => 'CPR-1.3',
                        'options' => ['I can move your SIM to a loan phone for the interview, and fit the original screen tomorrow.', 'Sorry, nothing.', 'Use it cracked.'], 'hints' => ['What does she actually need at three?'], 'why' => 'She needs a working phone at three, not necessarily her phone.'],
                    ['id' => 'consent', 'type' => 'choose', 'moment' => 'comply', 'line' => 'OK, the original tomorrow.', 'prompt' => 'Before she goes.', 'answer' => 0, 'outcome' => 'CPR-1.3',
                        'options' => ['Explain the small data risk, ask if she wants a backup, and have her sign the job card with the quote, time and warranty', 'Just take the phone', 'Ask for her PIN to test it later'], 'hints' => ['Consent and job card.'], 'why' => 'Everything agreed in writing.'],
                ]],
        ],
        [
            'code' => 'CPR-S10', 'title' => 'Five phones from a taxi company', 'summary' => 'A business customer brings five phones: one job card each, priorities and clear warranty terms.', 'minutes' => 6, 'weight' => 1,
            'family' => 'Customer intake and handover', 'difficulty' => 'medium', 'outcomes' => ['CPR-1.1', 'CPR-1.4', 'CPR-6.3', 'CPR-7.4'],
            'content' => ['scene' => 'shop-counter', 'voice' => 'male', 'pass_mark' => 70, 'variants' => [],
                'job' => ['minutes' => 6, 'customer' => 'Mr Zulu runs a taxi office. He brings five drivers’ phones: two cracked, two not charging, one dead.'],
                'steps' => [
                    ['id' => 'cards', 'type' => 'choose', 'moment' => 'verify', 'line' => 'Just write “five phones” on one slip, I’m in a hurry.', 'prompt' => 'How do you book them in?', 'answer' => 0, 'outcome' => 'CPR-1.1',
                        'options' => ['One job card per phone, each with its IMEI, fault and condition; it takes five minutes and protects both of us', 'One slip for all five', 'No slips: I’ll remember'], 'hints' => ['Each phone separately.'], 'why' => 'Five similar phones get mixed up without their IMEIs.'],
                    ['id' => 'priority', 'type' => 'choose', 'moment' => 'resolve', 'line' => 'The drivers can’t work without phones.', 'prompt' => 'What do you agree?', 'answer' => 0, 'outcome' => 'CPR-1.4',
                        'options' => ['Charging faults today (often quick), screens tomorrow, the dead one after a diagnosis; I’ll message him as each is ready', 'All of them next week', 'Whatever order I feel like'], 'hints' => ['Quick wins first, clear times.'], 'why' => 'His drivers get back on the road as soon as possible.'],
                    ['id' => 'warranty', 'type' => 'choose', 'moment' => 'resolve', 'line' => 'What if they break again?', 'prompt' => 'Explain the warranty.', 'answer' => 0, 'outcome' => 'CPR-6.3',
                        'options' => ['Each repair has three months on the part and the work; drops and water aren’t covered. It’s printed on each job card.', 'Everything is guaranteed forever.', 'No warranty for businesses.'], 'hints' => ['What, how long, what not.'], 'why' => 'Clear terms prevent arguments later.'],
                    ['id' => 'invoice', 'type' => 'choose', 'moment' => 'close', 'line' => 'Can I get one invoice for the company?', 'prompt' => 'Payment and records.', 'answer' => 0, 'outcome' => 'CPR-7.4',
                        'options' => ['Yes: one invoice to the company listing each job card, and I record each repair in the books', 'Cash only, no paperwork', 'Pay now before I even look'], 'hints' => ['One invoice, every job recorded.'], 'why' => 'Business customers need invoices; you need the records.'],
                ]],
        ],
        // ── Diagnostics ──────────────────────────────────────────────────────────────────────────────────────────
        [
            'code' => 'CPR-S11', 'title' => 'Lines across the screen', 'summary' => 'After a drop the display shows lines. Find out whether it’s the connector or the screen. Two causes.', 'minutes' => 10, 'weight' => 2,
            'family' => 'Diagnostics', 'difficulty' => 'medium', 'outcomes' => ['CPR-2.1', 'CPR-2.4', 'CPR-3.1', 'CPR-3.3'],
            'content' => ['scene' => 'phone-bench', 'pass_mark' => 70,
                'job' => ['minutes' => 10, 'customer' => 'Thabo dropped his phone. It works, but coloured lines run down the screen.'],
                'variants' => [['id' => 'flex', 'label' => 'Display connector knocked loose', 'start' => ['display' => 'lines']], ['id' => 'panel', 'label' => 'Screen panel damaged', 'start' => ['display' => 'lines']]],
                'steps' => [
                    ['id' => 'look', 'type' => 'tap', 'target' => 'phone-power', 'prompt' => 'Switch it on and look at the display.', 'sets' => ['phone-power' => 'on'], 'outcome' => 'CPR-2.1', 'hints' => ['The power button.'], 'why' => 'See the fault yourself first.'],
                    ['id' => 'think', 'type' => 'choose', 'prompt' => 'Lines, but touch still works and the glass isn’t cracked. What do you check first?', 'answer' => 0, 'outcome' => 'CPR-2.1',
                        'options' => ['The display connector: a drop can knock it loose, and reseating it is free', 'Order a new screen straight away', 'Update the software'], 'hints' => ['Cheapest likely cause first.'], 'why' => 'A loose connector looks exactly like a broken screen.'],
                    ...self::OPEN,
                    ['id' => 'unflex', 'type' => 'tap', 'target' => 'flex-display', 'prompt' => 'Unplug the display connector.', 'sets' => ['flex-display' => 'disconnected'], 'outcome' => 'CPR-3.3', 'hints' => ['The display connector.'], 'why' => 'Check it for dirt or a bent edge.'],
                    ['id' => 'reflex', 'type' => 'tap', 'target' => 'flex-display', 'prompt' => 'Press it back on, evenly, until it clicks.', 'sets' => ['flex-display' => 'connected'], 'outcome' => 'CPR-3.3', 'hints' => ['The display connector again.'], 'why' => 'Even pressure, no force.'],
                    ['id' => 'rebat', 'type' => 'tap', 'target' => 'battery-plug', 'prompt' => 'Reconnect the battery to test.', 'sets' => ['battery-plug' => 'connected'], 'outcome' => 'CPR-3.3', 'hints' => ['The battery connector.'], 'why' => 'Test before you close up.'],
                    ['id' => 'test', 'type' => 'tap', 'target' => 'phone-power', 'only' => ['flex'], 'prompt' => 'Switch on and look.', 'sets' => ['phone-power' => 'on', 'display' => 'ok'], 'outcome' => 'CPR-2.1', 'hints' => ['The power button.'], 'why' => 'The lines are gone: it was the connector.'],
                    ['id' => 'tests', 'type' => 'tap', 'target' => 'phone-power', 'only' => ['panel'], 'prompt' => 'Switch on and look.', 'sets' => ['phone-power' => 'on', 'display' => 'lines'], 'outcome' => 'CPR-2.1', 'hints' => ['The power button.'], 'why' => 'Still lines with a good connection: the panel itself is damaged.'],
                    ['id' => 'tellflex', 'type' => 'choose', 'only' => ['flex'], 'prompt' => 'What do you record and charge?', 'answer' => 0, 'outcome' => 'CPR-2.4',
                        'options' => ['“Display connector reseated after drop; display tested OK.” A small labour fee, no parts', 'Charge for a new screen anyway', 'Record nothing'], 'hints' => ['Honest finding, honest price.'], 'why' => 'Honesty here earns a customer for life.'],
                    ['id' => 'tellpanel', 'type' => 'choose', 'only' => ['panel'], 'prompt' => 'What do you recommend?', 'answer' => 0, 'outcome' => 'CPR-2.4',
                        'options' => ['Record it, then quote a new screen (original or aftermarket) and get his OK before ordering', 'Fit a screen without asking', 'Tell him nothing can be done'], 'hints' => ['Finding, then quote, then consent.'], 'why' => 'He decides once he knows the cost.'],
                ]],
        ],
        [
            'code' => 'CPR-S12', 'title' => 'Nobody can hear me on calls', 'summary' => 'Narrow down a call-audio fault with structured tests before opening anything.', 'minutes' => 5, 'weight' => 1,
            'family' => 'Diagnostics', 'difficulty' => 'easy', 'outcomes' => ['CPR-2.1', 'CPR-2.4'],
            'content' => ['scene' => 'shop-counter', 'voice' => 'female', 'pass_mark' => 70, 'variants' => [],
                'job' => ['minutes' => 5, 'customer' => 'Mrs Naidoo says people can’t hear her when she calls.'],
                'steps' => [
                    ['id' => 'ask', 'type' => 'choose', 'moment' => 'verify', 'line' => 'Nobody can hear me. It started last week.', 'prompt' => 'What do you ask?', 'answer' => 0, 'outcome' => 'CPR-2.1',
                        'options' => ['Does it happen on WhatsApp calls and voice notes too, and with headphones?', 'Do you want a new phone?', 'Have you paid your airtime?'], 'hints' => ['Narrow it down.'], 'why' => 'Each answer rules out a part: mic, network or software.'],
                    ['id' => 'record', 'type' => 'choose', 'moment' => 'resolve', 'line' => 'Voice notes are silent too, but with headphones it works.', 'prompt' => 'What does that tell you?', 'answer' => 0, 'outcome' => 'CPR-2.1',
                        'options' => ['The phone’s own microphone (or its opening) is the problem, not the network or apps', 'The network is down', 'Her SIM is broken'], 'hints' => ['Headphone mic works, phone mic doesn’t.'], 'why' => 'A working headset mic proves the rest of the audio path.'],
                    ['id' => 'look', 'type' => 'choose', 'moment' => 'resolve', 'line' => 'Is it expensive?', 'prompt' => 'Cheapest check first.', 'answer' => 0, 'outcome' => 'CPR-2.4',
                        'options' => ['First I’ll check the mic hole for dirt or a case covering it; if that’s not it, I’ll quote for a new microphone', 'A new phone is cheaper', 'It’s definitely the board'], 'hints' => ['Simplest first.'], 'why' => 'Many “broken mics” are a blocked hole or a badly fitted case.'],
                    ['id' => 'card', 'type' => 'choose', 'moment' => 'close', 'line' => 'OK, please check.', 'prompt' => 'Record it.', 'answer' => 0, 'outcome' => 'CPR-2.4',
                        'options' => ['“Built-in mic silent on calls and voice notes; headset mic OK. Check mic port, then quote mic.”', '“Audio broken.”', 'Nothing'], 'hints' => ['Findings on the job card.'], 'why' => 'The technician starts where you stopped.'],
                ]],
        ],
        [
            'code' => 'CPR-S13', 'title' => 'Only charges at an angle', 'summary' => 'Measure, inspect and clean a charging port, or decide it needs replacing. Two causes.', 'minutes' => 8, 'weight' => 1,
            'family' => 'Diagnostics', 'difficulty' => 'medium', 'outcomes' => ['CPR-2.2', 'CPR-2.1', 'CPR-2.4'],
            'content' => ['scene' => 'phone-bench', 'pass_mark' => 70,
                'job' => ['minutes' => 8, 'customer' => 'Sipho’s phone charges only if the cable is held at an angle.'],
                'variants' => [['id' => 'lint', 'label' => 'Pocket lint packed in the port', 'start' => []], ['id' => 'worn', 'label' => 'Worn charging port', 'start' => []]],
                'steps' => [
                    ['id' => 'meter', 'type' => 'tap', 'target' => 'usb-meter', 'prompt' => 'Charge it through the USB meter, with the cable straight.', 'sets' => ['usb-meter' => 'plugged', 'meter-reading' => 'zero'], 'outcome' => 'CPR-2.2', 'hints' => ['The USB power meter.'], 'why' => 'Measure instead of guessing.'],
                    ['id' => 'read', 'type' => 'choose', 'prompt' => 'Straight: 0 A. Held at an angle: 1.2 A. What does it mean?', 'answer' => 0, 'outcome' => 'CPR-2.2',
                        'options' => ['The plug isn’t making contact: the port is blocked or worn', 'The battery is dead', 'The charger is perfect, the phone is fine'], 'hints' => ['It works when pushed sideways.'], 'why' => 'Angle-only charging is a contact problem.'],
                    ['id' => 'clean', 'type' => 'tap', 'target' => 'spudger', 'prompt' => 'Phone off, then gently pick out the port with the plastic spudger.', 'sets' => ['phone-power' => 'off'], 'outcome' => 'CPR-2.1', 'hints' => ['The plastic tool, not metal.'], 'why' => 'Plastic won’t short the pins.',
                        'wrong' => [['on' => 'tweezers', 'effect' => 'spark', 'message' => 'Metal in a charging port can short the pins.']]],
                    ['id' => 'lintok', 'type' => 'tap', 'target' => 'usb-meter', 'only' => ['lint'], 'prompt' => 'A pad of lint came out. Test again, cable straight.', 'sets' => ['meter-reading' => 'normal'], 'outcome' => 'CPR-2.2', 'hints' => ['The meter.'], 'why' => '1.4 A straight: fixed.'],
                    ['id' => 'wornno', 'type' => 'tap', 'target' => 'usb-meter', 'only' => ['worn'], 'prompt' => 'Nothing much came out. Test again, cable straight.', 'sets' => ['meter-reading' => 'zero'], 'outcome' => 'CPR-2.2', 'hints' => ['The meter.'], 'why' => 'Still 0 A: the port itself is worn.'],
                    ['id' => 'advlint', 'type' => 'choose', 'only' => ['lint'], 'prompt' => 'What do you tell Sipho?', 'answer' => 0, 'outcome' => 'CPR-2.4',
                        'options' => ['Lint from his pocket blocked the port; it’s clean and charging normally now. A small cleaning fee.', 'You need a new phone.', 'I replaced the port (when you didn’t).'], 'hints' => ['Honest.'], 'why' => 'Honest small fixes bring customers back.'],
                    ['id' => 'advworn', 'type' => 'choose', 'only' => ['worn'], 'prompt' => 'What do you recommend?', 'answer' => 0, 'outcome' => 'CPR-2.4',
                        'options' => ['Record the readings and quote a new charging port, with his OK before you start', 'Bend the pins with tweezers', 'Tell him to hold it at an angle'], 'hints' => ['Finding, quote, consent.'], 'why' => 'The port is a part: it gets replaced, properly.'],
                ]],
        ],
        [
            'code' => 'CPR-S14', 'title' => 'Battery dies by lunchtime', 'summary' => 'Is it the battery, the charger or an app? Ask, check battery health, and give honest advice.', 'minutes' => 5, 'weight' => 1,
            'family' => 'Diagnostics', 'difficulty' => 'easy', 'outcomes' => ['CPR-2.1', 'CPR-2.2', 'CPR-2.4'],
            'content' => ['scene' => 'shop-counter', 'voice' => 'female', 'pass_mark' => 70, 'variants' => [],
                'job' => ['minutes' => 5, 'customer' => 'Lerato’s two-year-old phone is flat by lunchtime.'],
                'steps' => [
                    ['id' => 'ask', 'type' => 'choose', 'moment' => 'verify', 'line' => 'It used to last all day. Now it’s dead by twelve.', 'prompt' => 'What do you ask?', 'answer' => 0, 'outcome' => 'CPR-2.1',
                        'options' => ['When did it start, and did anything change then, like a new app or an update?', 'Do you charge it?', 'Is it a cheap phone?'], 'hints' => ['What changed?'], 'why' => 'A sudden change often points to an app; slow decline to the battery.'],
                    ['id' => 'health', 'type' => 'choose', 'moment' => 'resolve', 'line' => 'It got worse slowly over months.', 'prompt' => 'What do you check?', 'answer' => 0, 'outcome' => 'CPR-2.2',
                        'options' => ['The battery health in settings or with a battery test, plus which apps use the most battery', 'Nothing: sell her a new phone', 'The screen brightness only'], 'hints' => ['Measure the battery.'], 'why' => 'Batteries wear out: health shows how much.'],
                    ['id' => 'advise', 'type' => 'choose', 'moment' => 'resolve', 'line' => 'It says 71% health.', 'prompt' => 'Your advice.', 'answer' => 0, 'outcome' => 'CPR-2.4',
                        'options' => ['At 71% the battery is worn: a new battery will bring back most of her day, much cheaper than a new phone', 'Buy a new phone', 'Nothing can be done'], 'hints' => ['Below about 80% is worn.'], 'why' => 'The right repair saves her money.'],
                    ['id' => 'quote', 'type' => 'choose', 'moment' => 'close', 'line' => 'OK, let’s do the battery.', 'prompt' => 'Book it.', 'answer' => 0, 'outcome' => 'CPR-2.4',
                        'options' => ['Job card with the battery health finding, the quote, time and warranty, signed by her', 'Start without a job card', 'Charge first, quote later'], 'hints' => ['Job card first.'], 'why' => 'Agreed in writing before work starts.'],
                ]],
        ],
        // ── Module repairs ───────────────────────────────────────────────────────────────────────────────────────
        [
            'code' => 'CPR-S15', 'title' => 'A new battery for a tired phone', 'summary' => 'Replace a worn battery safely, with the old one in the fire-safe bin.', 'minutes' => 12, 'weight' => 2,
            'family' => 'Module repairs', 'difficulty' => 'medium', 'outcomes' => ['CPR-3.1', 'CPR-3.2', 'CPR-3.3', 'CPR-7.3'],
            'content' => ['scene' => 'phone-bench', 'pass_mark' => 70, 'variants' => [],
                'job' => ['minutes' => 12, 'customer' => 'Lerato’s battery is at 71% health. She approved a new battery.'],
                'steps' => [
                    ...self::OPEN,
                    ['id' => 'tabs', 'type' => 'tap', 'target' => 'battery-tabs', 'prompt' => 'Pull the stretch-release tabs slowly to free the battery.', 'sets' => ['battery-tabs' => 'pulled'], 'outcome' => 'CPR-3.2', 'hints' => ['The tabs under the battery.'], 'why' => 'Prying a battery can puncture it and start a fire.',
                        'wrong' => [['on' => 'tweezers', 'effect' => 'smoke', 'message' => 'Never pry a battery with metal: it can puncture and burn.']]],
                    ['id' => 'out', 'type' => 'place', 'target' => 'battery', 'slot' => 'fire-bin', 'prompt' => 'Lift out the old battery and put it in the fire-safe bin.', 'sets' => ['battery' => 'bin', 'fire-bin' => 'full'], 'outcome' => 'CPR-7.3', 'hints' => ['The battery, then the fire-safe bin.'], 'why' => 'Old lithium batteries can still catch fire.'],
                    ['id' => 'new', 'type' => 'choose', 'prompt' => 'Fitting the new battery.', 'answer' => 0, 'sets' => ['battery' => 'in'], 'outcome' => 'CPR-3.2',
                        'options' => ['Fit new adhesive strips, place the battery square in its bay, and press gently', 'Drop it in loose', 'Glue it with superglue'], 'hints' => ['Fresh adhesive, no force.'], 'why' => 'A loose battery rattles and can damage the connector.'],
                    ...self::CLOSE,
                    ['id' => 'test', 'type' => 'tap', 'target' => 'usb-meter', 'prompt' => 'Charge through the meter to check it takes charge.', 'sets' => ['usb-meter' => 'plugged', 'meter-reading' => 'normal'], 'outcome' => 'CPR-3.2', 'hints' => ['The USB meter.'], 'why' => 'Normal current means the new battery charges.'],
                ]],
        ],
        [
            'code' => 'CPR-S16', 'title' => 'The new screen that flickers', 'summary' => 'Test a replacement screen before gluing it, and send back a faulty part.', 'minutes' => 10, 'weight' => 2,
            'family' => 'Module repairs', 'difficulty' => 'tough', 'outcomes' => ['CPR-3.2', 'CPR-3.3', 'CPR-7.1', 'CPR-6.1'],
            'content' => ['scene' => 'phone-bench', 'pass_mark' => 70, 'variants' => [],
                'job' => ['minutes' => 10, 'customer' => 'A screen replacement for Nomsa. The new aftermarket screen came in today.'],
                'steps' => [
                    ...self::OPEN,
                    ['id' => 'oldout', 'type' => 'tap', 'target' => 'flex-display', 'prompt' => 'Unplug the cracked screen.', 'sets' => ['flex-display' => 'disconnected', 'screen-old' => 'out', 'display' => 'off'], 'outcome' => 'CPR-3.2', 'hints' => ['The display connector.'], 'why' => 'The old screen comes off.'],
                    ['id' => 'fit', 'type' => 'place', 'target' => 'screen-new', 'slot' => 'flex-display', 'prompt' => 'Connect the new screen, but don’t glue it yet.', 'sets' => ['screen-new' => 'connected', 'flex-display' => 'connected'], 'outcome' => 'CPR-3.3', 'hints' => ['The new screen, then the connector.'], 'why' => 'Test before glue.'],
                    ['id' => 'bat', 'type' => 'tap', 'target' => 'battery-plug', 'prompt' => 'Reconnect the battery to test it.', 'sets' => ['battery-plug' => 'connected'], 'outcome' => 'CPR-3.3', 'hints' => ['The battery connector.'], 'why' => 'Power for the test.'],
                    ['id' => 'on', 'type' => 'tap', 'target' => 'phone-power', 'prompt' => 'Switch on and test the new screen.', 'sets' => ['phone-power' => 'on', 'display' => 'lines'], 'outcome' => 'CPR-6.1', 'hints' => ['The power button.'], 'why' => 'Touch, colour and brightness, before glue.'],
                    ['id' => 'decide', 'type' => 'choose', 'prompt' => 'The new screen flickers with lines. What do you do?', 'answer' => 0, 'outcome' => 'CPR-7.1',
                        'options' => ['Unplug it, don’t glue it, return it to the supplier as faulty, and tell Nomsa about the short delay', 'Glue it and hope', 'Hand it back to Nomsa as it is'], 'hints' => ['A faulty part goes back.'], 'why' => 'Unglued parts can be returned; glued ones can’t.'],
                    ['id' => 'record', 'type' => 'choose', 'prompt' => 'What do you record?', 'answer' => 0, 'outcome' => 'CPR-7.1',
                        'options' => ['The faulty part’s batch and supplier on the job card and the stock records', 'Nothing', 'Blame Nomsa’s phone'], 'hints' => ['Track bad parts.'], 'why' => 'Repeated faults from one supplier show you whom to stop buying from.'],
                ]],
        ],
        [
            'code' => 'CPR-S17', 'title' => 'Putting a phone back together', 'summary' => 'Reassemble a phone another technician left half-done: battery last, the right screws in the right holes, then test.', 'minutes' => 8, 'weight' => 1,
            'family' => 'Module repairs', 'difficulty' => 'easy', 'outcomes' => ['CPR-3.3', 'CPR-3.4', 'CPR-6.1'],
            'content' => ['scene' => 'phone-bench', 'pass_mark' => 70, 'variants' => [],
                'job' => ['minutes' => 8, 'customer' => 'Your colleague went home sick halfway through a screen job. The new screen is connected; the phone is still open.'],
                'steps' => [
                    ['id' => 'strap', 'type' => 'tap', 'target' => 'strap', 'prompt' => 'Put on your strap before you touch it.', 'sets' => ['strap' => 'on'], 'outcome' => 'CPR-3.3', 'hints' => ['The strap.'], 'why' => 'Every time.'],
                    ['id' => 'check', 'type' => 'choose', 'prompt' => 'Before closing, what do you check?', 'answer' => 0, 'outcome' => 'CPR-3.3',
                        'options' => ['Every connector is fully seated and no screw or debris is loose inside', 'Nothing: just close it', 'Only the colour of the screen'], 'hints' => ['Look before you close.'], 'why' => 'A loose screw inside can short the board later.'],
                    ['id' => 'reconnect', 'type' => 'tap', 'target' => 'battery-plug', 'prompt' => 'Reconnect the battery.', 'sets' => ['battery-plug' => 'connected'], 'outcome' => 'CPR-3.3', 'hints' => ['The battery connector.'], 'why' => 'Last connector in.'],
                    ['id' => 'shieldon', 'type' => 'tap', 'target' => 'shield', 'prompt' => 'Put the shield back.', 'sets' => ['shield' => 'on'], 'outcome' => 'CPR-3.3', 'hints' => ['The metal cover.'], 'why' => 'It protects the connectors.'],
                    ['id' => 'short', 'type' => 'place', 'target' => 'screw-short', 'slot' => 'hole-board', 'prompt' => 'Which screw goes over the board? Fit it.', 'sets' => ['screw-short' => 'in'], 'outcome' => 'CPR-3.3', 'hints' => ['The short one.'], 'why' => 'Long screws over the board can pierce it.',
                        'wrong' => [['on' => 'hole-board', 'effect' => 'spark', 'message' => 'Wrong screw: a long one here pierces the board.']]],
                    ['id' => 'long', 'type' => 'place', 'target' => 'screw-long', 'slot' => 'hole-frame', 'prompt' => 'And the frame screw.', 'sets' => ['screw-long' => 'in'], 'outcome' => 'CPR-3.3', 'hints' => ['The long one, then the frame.'], 'why' => 'The frame takes the long screw.'],
                    ['id' => 'seal', 'type' => 'choose', 'prompt' => 'Before the screen goes down: the original seal is torn.', 'answer' => 0, 'sets' => ['screen-new' => 'in'], 'outcome' => 'CPR-3.4',
                        'options' => ['Fit a new adhesive seal all round, then press the screen down evenly', 'Press it down without a seal', 'Use tape'], 'hints' => ['New seal.'], 'why' => 'Without a seal, dust and moisture get in.'],
                    ['id' => 'test', 'type' => 'tap', 'target' => 'phone-power', 'prompt' => 'Switch on and run the final checks.', 'sets' => ['phone-power' => 'on', 'display' => 'ok'], 'outcome' => 'CPR-6.1', 'hints' => ['The power button.'], 'why' => 'The full checklist before handover.'],
                ]],
        ],
        // ── Board and liquid damage ──────────────────────────────────────────────────────────────────────────────
        [
            'code' => 'CPR-S18', 'title' => 'Green crust on the charging port', 'summary' => 'Find corrosion, clean it the right way, and judge whether the port can be saved.', 'minutes' => 9, 'weight' => 1,
            'family' => 'Board and liquid damage', 'difficulty' => 'medium', 'outcomes' => ['CPR-2.3', 'CPR-4.2', 'CPR-2.4'],
            'content' => ['scene' => 'phone-bench', 'pass_mark' => 70, 'variants' => [],
                'job' => ['minutes' => 9, 'customer' => 'Bongani works at a car wash. His phone charges slowly, then not at all.'],
                'steps' => [
                    ['id' => 'look', 'type' => 'choose', 'prompt' => 'With a torch you see green crust inside the port. What is it?', 'answer' => 0, 'outcome' => 'CPR-2.3',
                        'options' => ['Corrosion from water and soap: liquid damage', 'Normal dust', 'Factory glue'], 'hints' => ['Green on metal.'], 'why' => 'Green or white crust on contacts is corrosion.'],
                    ...self::OPEN,
                    ['id' => 'clean', 'type' => 'tap', 'target' => 'iso', 'prompt' => 'Clean the port and the board around it with isopropyl alcohol and a soft brush.', 'sets' => ['iso' => 'used'], 'outcome' => 'CPR-4.2', 'hints' => ['The isopropyl bottle.'], 'why' => 'Isopropyl dissolves residue and dries without water.'],
                    ['id' => 'dry', 'type' => 'choose', 'prompt' => 'How long before you power it again?', 'answer' => 0, 'outcome' => 'CPR-4.2',
                        'options' => ['Until it is completely dry, checked under the light', 'Straight away', 'After drying it with a heat gun on full'], 'hints' => ['Dry first.'], 'why' => 'Power on a wet board undoes the cleaning.'],
                    ['id' => 'rebat', 'type' => 'tap', 'target' => 'battery-plug', 'prompt' => 'Reconnect the battery.', 'sets' => ['battery-plug' => 'connected'], 'outcome' => 'CPR-4.2', 'hints' => ['The battery connector.'], 'why' => 'Now test.'],
                    ['id' => 'meter', 'type' => 'tap', 'target' => 'usb-meter', 'prompt' => 'Test charging through the meter.', 'sets' => ['usb-meter' => 'plugged', 'meter-reading' => 'normal'], 'outcome' => 'CPR-2.3', 'hints' => ['The USB meter.'], 'why' => 'Normal current: the clean worked for now.'],
                    ['id' => 'advise', 'type' => 'choose', 'prompt' => 'It charges. What do you tell Bongani?', 'answer' => 0, 'outcome' => 'CPR-2.4',
                        'options' => ['It was corroded from water; it charges now, but corrosion can return, so a new port may be needed later. Record it and keep the phone dry at work.', 'It’s as good as new, guaranteed.', 'It will break tomorrow.'], 'hints' => ['Honest about the risk.'], 'why' => 'Liquid damage can come back; he should know.'],
                ]],
        ],
        [
            'code' => 'CPR-S19', 'title' => 'A loose pin on the charging port', 'summary' => 'A supervised soldering job: prepare safely, judge the joint, and test.', 'minutes' => 7, 'weight' => 1,
            'family' => 'Board and liquid damage', 'difficulty' => 'tough', 'outcomes' => ['CPR-4.1', 'CPR-4.3'],
            'content' => ['scene' => 'phone-bench', 'pass_mark' => 70, 'variants' => [],
                'job' => ['minutes' => 7, 'customer' => 'Your supervisor found a cracked solder joint on a charging port pin and asks you to reflow it while she watches.'],
                'steps' => [
                    ['id' => 'diagram', 'type' => 'choose', 'prompt' => 'Before you heat anything, the board diagram shows a small plastic part right next to the pin. Why does that matter?', 'answer' => 0, 'outcome' => 'CPR-4.3',
                        'options' => ['Heat can melt it: shield it or keep the iron away from it', 'It doesn’t matter', 'You should remove it first'], 'hints' => ['What’s next to where you heat?'], 'why' => 'The diagram shows what your heat can damage.'],
                    ['id' => 'safety', 'type' => 'choose', 'prompt' => 'Your set-up?', 'answer' => 0, 'outcome' => 'CPR-4.1',
                        'options' => ['Battery disconnected, fume extractor on, safety glasses, iron at the temperature your supervisor sets', 'Battery connected to test while soldering', 'No extractor: it’s only a little smoke'], 'hints' => ['Power off, fumes away, eyes safe.'], 'why' => 'Solder fumes and hot splashes are real risks.'],
                    ...self::OPEN,
                    ['id' => 'mark', 'type' => 'choose', 'prompt' => 'You reflowed it with fresh flux. The joint is now shiny and cone-shaped. Is that good?', 'answer' => 0, 'sets' => ['board' => 'marked'], 'outcome' => 'CPR-4.1',
                        'options' => ['Yes: a shiny cone means the solder flowed onto pin and pad', 'No: it should be a dull ball', 'Only if it covers the next pin too'], 'hints' => ['Shiny cone.'], 'why' => 'A dull ball or a bridge to the next pin is a bad joint.'],
                    ['id' => 'clean', 'type' => 'tap', 'target' => 'iso', 'prompt' => 'Clean the flux off with isopropyl alcohol.', 'sets' => ['iso' => 'used'], 'outcome' => 'CPR-4.1', 'hints' => ['The isopropyl bottle.'], 'why' => 'Leftover flux attracts dirt and can corrode.'],
                    ['id' => 'rebat', 'type' => 'tap', 'target' => 'battery-plug', 'prompt' => 'Reconnect the battery.', 'sets' => ['battery-plug' => 'connected'], 'outcome' => 'CPR-4.1', 'hints' => ['The battery connector.'], 'why' => 'Ready to test.'],
                    ['id' => 'test', 'type' => 'tap', 'target' => 'usb-meter', 'prompt' => 'Test charging.', 'sets' => ['usb-meter' => 'plugged', 'meter-reading' => 'normal'], 'outcome' => 'CPR-4.1', 'hints' => ['The meter.'], 'why' => 'Your supervisor signs off the job once it charges normally.'],
                ]],
        ],
        [
            'code' => 'CPR-S20', 'title' => 'Dead after a fall: where is the power?', 'summary' => 'Use the meter and the board diagram to decide between a battery, a connector and a board fault.', 'minutes' => 8, 'weight' => 2,
            'family' => 'Board and liquid damage', 'difficulty' => 'tough', 'outcomes' => ['CPR-4.3', 'CPR-2.2', 'CPR-2.4'],
            'content' => ['scene' => 'phone-bench', 'pass_mark' => 70, 'variants' => [],
                'job' => ['minutes' => 8, 'customer' => 'Kagiso’s phone fell off a bakkie. Now it’s completely dead.'],
                'steps' => [
                    ['id' => 'meter', 'type' => 'tap', 'target' => 'usb-meter', 'prompt' => 'Charge it through the meter.', 'sets' => ['usb-meter' => 'plugged', 'meter-reading' => 'high'], 'outcome' => 'CPR-2.2', 'hints' => ['The USB meter.'], 'why' => 'Start with what it draws.'],
                    ['id' => 'read', 'type' => 'choose', 'prompt' => 'It jumps to 2.6 A, gets warm, but never starts. What do you do?', 'answer' => 0, 'outcome' => 'CPR-2.2',
                        'options' => ['Unplug it now: high current and heat point to a short on the board', 'Leave it charging overnight', 'Try a faster charger'], 'hints' => ['High draw, heat, no start.'], 'why' => 'A short can get hotter and damage more.'],
                    ['id' => 'diagram', 'type' => 'choose', 'prompt' => 'The board diagram shows the power line passes several small capacitors near where it hit. Where do you look first?', 'answer' => 0, 'outcome' => 'CPR-4.3',
                        'options' => ['The capacitors on that power line near the impact, for cracks or a short', 'The camera', 'The SIM tray'], 'hints' => ['Follow the power line to the damage.'], 'why' => 'Shorted capacitors near the impact are a common cause.'],
                    ['id' => 'mark', 'type' => 'choose', 'prompt' => 'You find a cracked capacitor. You’re still in training.', 'answer' => 0, 'sets' => ['board' => 'marked'], 'outcome' => 'CPR-4.3',
                        'options' => ['Mark it on the board, note it on the job card, and hand it to your supervisor for the board-level repair', 'Remove it yourself with tweezers', 'Close it up and say it’s dead'], 'hints' => ['Supervised board work.'], 'why' => 'You found it; the supervisor repairs it while you learn.'],
                    ['id' => 'advise', 'type' => 'choose', 'prompt' => 'What do you tell Kagiso?', 'answer' => 0, 'outcome' => 'CPR-2.4',
                        'options' => ['The fall cracked a part on the board; board repair is possible but costs more. Here’s the quote, or I can help recover his data if he’d rather replace the phone.', 'It’s dead, throw it away.', 'It’s just the battery.'], 'hints' => ['Options and data.'], 'why' => 'His photos may matter more than the phone.'],
                ]],
        ],
        [
            'code' => 'CPR-S21', 'title' => 'Dropped in the sea', 'summary' => 'Salt water: advise quickly and honestly, protect the data, and agree what is worth trying.', 'minutes' => 5, 'weight' => 1,
            'family' => 'Board and liquid damage', 'difficulty' => 'easy', 'outcomes' => ['CPR-2.3', 'CPR-1.3', 'CPR-5.2'],
            'content' => ['scene' => 'shop-counter', 'voice' => 'male', 'pass_mark' => 70, 'variants' => [],
                'job' => ['minutes' => 5, 'customer' => 'Ruan dropped his phone in the sea at Umhlanga yesterday. It’s in a bag of rice.'],
                'steps' => [
                    ['id' => 'rice', 'type' => 'choose', 'moment' => 'greet', 'line' => 'I put it in rice overnight. Will it be OK?', 'prompt' => 'Answer.', 'answer' => 0, 'outcome' => 'CPR-2.3',
                        'options' => ['Rice doesn’t remove salt. Salt keeps corroding the board, so let’s open and clean it today.', 'Rice always works.', 'Leave it in rice for a week.'], 'hints' => ['Salt is the problem.'], 'why' => 'Salt water corrodes fast; time matters more than drying.'],
                    ['id' => 'power', 'type' => 'choose', 'moment' => 'comply', 'line' => 'Should I switch it on to check?', 'prompt' => 'His question.', 'answer' => 0, 'outcome' => 'CPR-2.3',
                        'options' => ['Please don’t: power on a wet, salty board can short it. We’ll open it first.', 'Yes, try it.', 'Charge it first.'], 'hints' => ['No power yet.'], 'why' => 'Every power-on can burn more of the board.'],
                    ['id' => 'data', 'type' => 'choose', 'moment' => 'empathise', 'line' => 'My holiday photos are on it…', 'prompt' => 'His data.', 'answer' => 0, 'outcome' => 'CPR-5.2',
                        'options' => ['Are they backed up to the cloud? If not, our first goal is to get the photos off, with your OK, before anything else.', 'Photos don’t matter.', 'They’re gone.'], 'hints' => ['Data first.'], 'why' => 'Even if the phone can’t be saved, the photos often can.'],
                    ['id' => 'quote', 'type' => 'choose', 'moment' => 'close', 'line' => 'OK, what will it cost?', 'prompt' => 'Agree it.', 'answer' => 0, 'outcome' => 'CPR-1.3',
                        'options' => ['A clean-and-assess fee now; then I’ll call you with honest options. Please sign the job card noting salt-water damage and your consent for data recovery.', 'Full repair price upfront.', 'No charge, no paperwork.'], 'hints' => ['A first step, consent, honest options.'], 'why' => 'Salt-water outcomes are uncertain; he agrees one step at a time.'],
                ]],
        ],
        // ── Software and ownership ───────────────────────────────────────────────────────────────────────────────
        [
            'code' => 'CPR-S22', 'title' => 'Stuck on the logo', 'summary' => 'A phone loops at start-up after an update. Try the safe fixes first, with consent before anything wipes data.', 'minutes' => 7, 'weight' => 1,
            'family' => 'Software and ownership', 'difficulty' => 'medium', 'outcomes' => ['CPR-5.1', 'CPR-5.2', 'CPR-2.1'],
            'content' => ['scene' => 'phone-bench', 'pass_mark' => 70, 'variants' => [],
                'job' => ['minutes' => 7, 'customer' => 'Palesa’s phone restarted for an update last night and now just shows the logo, over and over.'],
                'steps' => [
                    ['id' => 'look', 'type' => 'tap', 'target' => 'phone-power', 'prompt' => 'Hold the power button and watch.', 'sets' => ['display' => 'logo'], 'outcome' => 'CPR-2.1', 'hints' => ['The power button.'], 'why' => 'See it loop yourself.'],
                    ['id' => 'what', 'type' => 'choose', 'prompt' => 'It loops on the logo. Most likely?', 'answer' => 0, 'outcome' => 'CPR-2.1',
                        'options' => ['The update didn’t finish properly: a software fault', 'A cracked screen', 'A dead battery'], 'hints' => ['It started after an update.'], 'why' => 'Timing points to the software.'],
                    ['id' => 'safe', 'type' => 'choose', 'prompt' => 'Which fix first?', 'answer' => 0, 'outcome' => 'CPR-5.1',
                        'options' => ['Recovery mode: clear the system cache and retry the official update, which keeps her data', 'Factory reset straight away', 'Install unofficial software'], 'hints' => ['Least risk to her data first.'], 'why' => 'Try what keeps her photos before anything that wipes them.'],
                    ['id' => 'still', 'type' => 'choose', 'prompt' => 'Still looping. The next step, reinstalling the system, may erase her data.', 'answer' => 0, 'outcome' => 'CPR-5.2',
                        'options' => ['Phone Palesa, explain the risk, check whether her photos are in the cloud, and get her written OK before reinstalling', 'Reinstall now: she wants it working', 'Give up'], 'hints' => ['Consent before data loss.'], 'why' => 'It’s her data and her decision.'],
                    ['id' => 'done', 'type' => 'tap', 'target' => 'phone-power', 'prompt' => 'She agreed (her photos are backed up). After the official reinstall, start it.', 'sets' => ['display' => 'ok'], 'outcome' => 'CPR-5.1', 'hints' => ['The power button.'], 'why' => 'It starts normally.'],
                    ['id' => 'check', 'type' => 'choose', 'prompt' => 'Before she leaves.', 'answer' => 0, 'outcome' => 'CPR-5.2',
                        'options' => ['Help her sign in and restore her backup, and ask her to check her photos and chats are there', 'Hand it over empty', 'Delete her backup to save space'], 'hints' => ['She checks her data.'], 'why' => 'The job includes her data, not only a working phone.'],
                ]],
        ],
        [
            'code' => 'CPR-S23', 'title' => '“I forgot my screen lock”', 'summary' => 'Confirm ownership, explain that a reset wipes the phone, and protect the customer’s data.', 'minutes' => 5, 'weight' => 1,
            'family' => 'Software and ownership', 'difficulty' => 'easy', 'outcomes' => ['CPR-5.3', 'CPR-5.2', 'CPR-1.3'],
            'content' => ['scene' => 'shop-counter', 'voice' => 'female', 'pass_mark' => 70, 'variants' => [],
                'job' => ['minutes' => 5, 'customer' => 'Gogo Dlamini forgot her new screen lock pattern. Her grandson set it up last week.'],
                'steps' => [
                    ['id' => 'greet', 'type' => 'choose', 'moment' => 'greet', 'line' => 'Hello my child, I can’t open my phone. I forgot the pattern.', 'prompt' => 'Greet her.', 'answer' => 0, 'outcome' => 'CPR-1.3',
                        'options' => ['Good morning, Gogo. Don’t worry, let’s see what we can do safely.', 'That’s your problem.', 'Give it here, I’ll break in.'], 'hints' => ['Kind and calm.'], 'why' => 'A calm start helps her trust you.'],
                    ['id' => 'proof', 'type' => 'choose', 'moment' => 'verify', 'line' => 'It’s my phone, I promise.', 'prompt' => 'Ownership.', 'answer' => 0, 'outcome' => 'CPR-5.3',
                        'options' => ['Do you have the box or the slip from the shop? The IMEI on it must match the phone.', 'I believe you.', 'No proof needed for elders.'], 'hints' => ['Proof, politely, for everyone.'], 'why' => 'The same rule protects her if her phone is ever stolen.'],
                    ['id' => 'wipe', 'type' => 'choose', 'moment' => 'resolve', 'line' => 'Here’s the box. Can you just open it?', 'prompt' => 'The honest truth.', 'answer' => 0, 'outcome' => 'CPR-5.2',
                        'options' => ['Without the pattern, the only safe way is a reset, which erases the phone. If your grandson set up a Google account, your contacts and photos may come back from it.', 'I can open it without losing anything.', 'I’ll guess the pattern.'], 'hints' => ['Be honest about data loss.'], 'why' => 'Promising no data loss would be a lie.'],
                    ['id' => 'consent', 'type' => 'choose', 'moment' => 'close', 'line' => 'Let me call my grandson first.', 'prompt' => 'Close.', 'answer' => 0, 'outcome' => 'CPR-1.3',
                        'options' => ['Of course. He might remember the pattern or the account. If you decide to reset, I’ll need your signature on the job card first.', 'Decide now or leave.', 'I’ll reset it while you call.'], 'hints' => ['Her decision, in writing.'], 'why' => 'Consent comes before any reset.'],
                ]],
        ],
        [
            'code' => 'CPR-S24', 'title' => 'Buying a second-hand phone', 'summary' => 'A customer asks you to check a second-hand phone before buying it. Two outcomes.', 'minutes' => 5, 'weight' => 1,
            'family' => 'Software and ownership', 'difficulty' => 'medium', 'outcomes' => ['CPR-5.4', 'CPR-2.1', 'CPR-5.3'],
            'content' => ['scene' => 'shop-counter', 'voice' => 'male', 'pass_mark' => 70,
                'variants' => [['id' => 'clean', 'label' => 'IMEI clean', 'start' => []], ['id' => 'listed', 'label' => 'IMEI blacklisted', 'start' => []]],
                'job' => ['minutes' => 5, 'customer' => 'Lwazi wants to buy a used phone from a man on Facebook for R2 500. He asks you to check it first.'],
                'steps' => [
                    ['id' => 'imei', 'type' => 'choose', 'moment' => 'verify', 'line' => 'What do you check first?', 'prompt' => 'First check.', 'answer' => 0, 'outcome' => 'CPR-5.4',
                        'options' => ['The IMEI (dial *#06#) against the blacklist, and that it matches the box', 'The colour', 'Nothing: it looks new'], 'hints' => ['Is it reported stolen?'], 'why' => 'A blacklisted phone won’t work on any network and may be stolen.'],
                    ['id' => 'clean', 'type' => 'choose', 'moment' => 'resolve', 'only' => ['clean'], 'line' => 'It’s clean? Great!', 'prompt' => 'Clean IMEI. What else?', 'answer' => 0, 'outcome' => 'CPR-2.1',
                        'options' => ['Run the full test (screen, charging, battery health, cameras, network) and check it isn’t locked to the seller’s account', 'Nothing else', 'Only check the screen'], 'hints' => ['Clean isn’t the same as working.'], 'why' => 'A clean phone can still be faulty or account-locked.'],
                    ['id' => 'listed', 'type' => 'choose', 'moment' => 'comply', 'only' => ['listed'], 'line' => 'Blacklisted? Can’t you fix that?', 'prompt' => 'The IMEI is blacklisted.', 'answer' => 0, 'outcome' => 'CPR-5.4',
                        'options' => ['No: it was reported lost or stolen. Changing an IMEI is illegal. Please don’t buy it.', 'Yes, for R500 I’ll change the IMEI.', 'Buy it and use Wi-Fi only.'], 'hints' => ['Reported lost or stolen.'], 'why' => 'Helping here would mean helping sell a stolen phone.'],
                    ['id' => 'account', 'type' => 'choose', 'moment' => 'close', 'line' => 'Anything else before I pay?', 'prompt' => 'Last advice.', 'answer' => 0, 'outcome' => 'CPR-5.3',
                        'options' => ['Make sure the seller signs out of his account and resets it in front of you, and get a written receipt with the IMEI', 'Pay cash and go', 'Pay first, check later'], 'hints' => ['Proof of ownership for him.'], 'why' => 'The receipt becomes his proof of ownership.'],
                ]],
        ],
        [
            'code' => 'CPR-S25', 'title' => 'Phone full: back up before the update', 'summary' => 'A phone with no space can’t update. Back up with consent, free space safely and update.', 'minutes' => 5, 'weight' => 1,
            'family' => 'Software and ownership', 'difficulty' => 'easy', 'outcomes' => ['CPR-5.1', 'CPR-5.2', 'CPR-6.2'],
            'content' => ['scene' => 'shop-counter', 'voice' => 'female', 'pass_mark' => 70, 'variants' => [],
                'job' => ['minutes' => 5, 'customer' => 'Nandi’s phone says “storage full” and won’t install an update.'],
                'steps' => [
                    ['id' => 'look', 'type' => 'choose', 'moment' => 'verify', 'line' => 'It keeps saying storage full.', 'prompt' => 'What do you check?', 'answer' => 0, 'outcome' => 'CPR-5.1',
                        'options' => ['Storage settings: what uses the space (often videos and WhatsApp media)', 'The battery', 'The SIM card'], 'hints' => ['What fills it?'], 'why' => 'Find the space first.'],
                    ['id' => 'backup', 'type' => 'choose', 'moment' => 'comply', 'line' => 'Can you just delete stuff?', 'prompt' => 'Her request.', 'answer' => 0, 'outcome' => 'CPR-5.2',
                        'options' => ['I won’t delete anything you haven’t chosen. Let’s back up your videos first (to the cloud or a memory card), then you pick what to remove.', 'Sure, I’ll delete the videos.', 'I’ll factory reset it.'], 'hints' => ['Her data, her choice.'], 'why' => 'Deleting the wrong video can’t be undone.'],
                    ['id' => 'update', 'type' => 'choose', 'moment' => 'resolve', 'line' => 'OK, there’s space now.', 'prompt' => 'Next.', 'answer' => 0, 'outcome' => 'CPR-5.1',
                        'options' => ['Install the official update on charge and Wi-Fi, and check it starts properly', 'Install an update from a website', 'Skip the update'], 'hints' => ['Official, on charge.'], 'why' => 'A phone that dies mid-update can get stuck on the logo.'],
                    ['id' => 'show', 'type' => 'choose', 'moment' => 'close', 'line' => 'Thank you!', 'prompt' => 'Hand back.', 'answer' => 0, 'outcome' => 'CPR-6.2',
                        'options' => ['Show her that her photos and chats are there, and how to back up automatically so it doesn’t fill up again', 'Hand it back and go', 'Charge extra for the advice'], 'hints' => ['Show, then teach one thing.'], 'why' => 'She leaves happy and knows how to avoid it next time.'],
                ]],
        ],
    ];
}
