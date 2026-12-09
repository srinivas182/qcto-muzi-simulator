<?php

declare(strict_types=1);

namespace Database\Seeders\Content;

/**
 * Content wave 1 (CW1): Cellphone Repair to full coverage. Together with the five flagship simulators (CPR-S01 to
 * CPR-S05), every outcome CPR-1.1 to CPR-7.4 gets a lesson, a simulator step and draft questions. Written by
 * Mayura Consultancy Services from the programme's duty areas and common repair-shop practice in South Africa.
 *
 * NOT reviewed by a subject expert: lessons and simulators are published for the pilot with no review on record,
 * and the question banks are drafts. Muzi's Cellphone Repair SME signs them off in HQ Studio.
 *
 * Choice steps and checks: the right answer is written first (index 0); the app shuffles options for learners.
 */
final class CellphoneRepair
{
    public const PROGRAMME = 'cellphone-repair';

    /** W9 skill families and difficulty for the flagship simulators that came before this wave (set only if HQ left them empty). */
    public const FAMILIES = [
        'CPR-S01' => ['Workshop and customers', 'easy'], 'CPR-S02' => ['Diagnostics and board work', 'easy'], 'CPR-S03' => ['Module repairs', 'medium'],
        'CPR-S04' => ['Module repairs', 'tough'], 'CPR-S05' => ['Workshop and customers', 'easy'],
    ];

    /** @var list<array{code: string, title: string, summary: string, minutes: int, outcomes: list<string>, blocks: list<array<string, mixed>>}> */
    public const LESSONS = [
        [
            'code' => 'CPR-L01', 'title' => 'Booking a phone in', 'summary' => 'Record the device, check it with the customer, explain the data risk and agree the job card.', 'minutes' => 5, 'outcomes' => ['CPR-1.1', 'CPR-1.2', 'CPR-1.3', 'CPR-1.4'],
            'blocks' => [
                ['type' => 'avatar', 'presenter' => 'thandi', 'script' => 'Hi, I’m Thandi. Most arguments in a repair shop start at the counter, not at the bench. Five minutes of careful booking-in saves hours later.'],
                ['type' => 'explainer', 'icons' => ['phone', 'search', 'lock', 'receipt', 'handshake'], 'highlights' => ['IMEI', 'photos', 'consent', 'job card', 'agree'],
                    'captions' => ['Record make, model and the IMEI (dial *#06#).', 'Check it together and photograph existing damage.', 'Explain the data risk and get written consent.', 'Write the job card: fault, quote, timeframe, warranty.', 'Customer signs; you give a receipt.']],
                ['type' => 'keypoints', 'items' => ['Make, model and IMEI or serial on the job card', 'Photos of every scratch and crack, with the customer watching', 'Data can be lost: explain it and get consent', 'Quote, timeframe and warranty agreed before work starts']],
                ['type' => 'check', 'prompt' => 'A customer says the back scratch was there before. What protects you both?', 'options' => ['Photographing all existing damage with her at the counter', 'Remembering it', 'Saying nothing'], 'answer' => 0, 'explain' => 'Photos agreed at the counter end arguments at collection.', 'outcome' => 'CPR-1.2'],
                ['type' => 'check', 'prompt' => 'How do you find a phone’s IMEI quickly?', 'options' => ['Dial *#06#, or look in Settings, About phone', 'Ask the customer to guess', 'Open the phone'], 'answer' => 0, 'explain' => 'The IMEI identifies the device on the job card.', 'outcome' => 'CPR-1.1'],
                ['type' => 'check', 'prompt' => 'Why explain data-loss risk before a screen repair?', 'options' => ['Repairs can wipe data; the customer must decide about a backup and consent', 'It sounds professional', 'To charge more'], 'answer' => 0, 'explain' => 'Her data, her decision, in writing (POPIA).', 'outcome' => 'CPR-1.3'],
                ['type' => 'cards', 'fronts' => ['IMEI', 'Job card', 'Consent', 'Warranty'], 'backs' => ['A 15-digit number that identifies a phone (dial *#06#)', 'The record of device, fault, quote, timeframe and warranty, signed by the customer', 'The customer’s written OK, for example to work on a phone that holds their data', 'What you promise to fix free if the repair fails, and for how long']],
                ['type' => 'try', 'activity_code' => 'CPR-S01'],
            ],
        ],
        [
            'code' => 'CPR-L02', 'title' => 'Finding the fault', 'summary' => 'Test every function in order, measure with a USB meter, look for water and old repairs, then recommend.', 'minutes' => 6, 'outcomes' => ['CPR-2.1', 'CPR-2.2', 'CPR-2.3', 'CPR-2.4'],
            'blocks' => [
                ['type' => 'narration', 'script' => 'Customers tell you what they see; tests tell you why. Work in the same order every time, so you never miss something.'],
                ['type' => 'keypoints', 'items' => ['Test in order: power, charging, display, touch, audio, camera, network, sensors', 'A USB power meter shows what the phone draws while charging', 'Look for red liquid-damage indicators and signs of earlier repairs', 'Write what you found, then recommend repair, replace or decline']],
                ['type' => 'text', 'body' => 'A healthy phone usually draws about **0.5 to 2 A** while charging. Almost nothing means it is not taking charge (often the battery or port). A very high draw with heat can mean a short on the board: stop and do not leave it charging.'],
                ['type' => 'check', 'prompt' => 'The liquid-damage indicator inside the phone is red. What does it mean?', 'options' => ['The phone has been in contact with liquid', 'The battery is new', 'Nothing important'], 'answer' => 0, 'explain' => 'Red (or pink) means liquid, which changes the repair and the warranty.', 'outcome' => 'CPR-2.3'],
                ['type' => 'check', 'prompt' => 'The meter jumps to 2.8 A and the phone gets hot but never starts. What do you do?', 'options' => ['Unplug it: a high draw with heat suggests a short; record it and advise', 'Leave it charging overnight', 'Put a new screen on'], 'answer' => 0, 'explain' => 'Heat plus high current is a warning sign.', 'outcome' => 'CPR-2.2'],
                ['type' => 'check', 'prompt' => 'A repair would cost more than the phone is worth. What do you recommend?', 'options' => ['Explain the options honestly: replace the phone, or decline the repair', 'Do the repair anyway', 'Say nothing and charge'], 'answer' => 0, 'explain' => 'Honest advice builds a returning customer.', 'outcome' => 'CPR-2.4'],
                ['type' => 'try', 'activity_code' => 'CPR-S02'],
            ],
        ],
        [
            'code' => 'CPR-L03', 'title' => 'Opening and closing phones safely', 'summary' => 'Heat, suction and picks; battery first; the right screws back; seals where the design needs them.', 'minutes' => 6, 'outcomes' => ['CPR-3.1', 'CPR-3.2', 'CPR-3.3', 'CPR-3.4'],
            'blocks' => [
                ['type' => 'avatar', 'presenter' => 'sipho', 'script' => 'Sawubona, I’m Sipho. A phone is glued, clipped and screwed together, and the battery is always live. Let’s open one the safe way.'],
                ['type' => 'explainer', 'icons' => ['fire', 'tool', 'battery', 'screwdriver', 'shield'], 'highlights' => ['heat', 'plastic', 'battery', 'screws', 'seal'],
                    'captions' => ['Warm the edge so the glue softens.', 'Lift with suction; cut the glue with a plastic pick.', 'Disconnect the battery before anything else.', 'Every screw back in its own hole.', 'New adhesive or seal where the design needs it.']],
                ['type' => 'keypoints', 'items' => ['Strap on, phone off, heat the edge', 'Plastic tools near connectors and the battery: metal can short them', 'Battery connector off first, back on last', 'Long screws in board holes can pierce the board', 'Replace adhesive and seals so the phone stays dust- and water-resistant']],
                ['type' => 'check', 'prompt' => 'You have the screen lifted. What do you disconnect first?', 'options' => ['The battery connector', 'The display connector', 'The camera'], 'answer' => 0, 'explain' => 'With the battery off, nothing on the board is live.', 'outcome' => 'CPR-3.1'],
                ['type' => 'check', 'prompt' => 'A long screw goes into a hole over the board. What can happen?', 'options' => ['It can pierce the board and kill the phone', 'Nothing: screws are all the same', 'The screen gets brighter'], 'answer' => 0, 'explain' => 'Keep screws on the mat in the order they came out.', 'outcome' => 'CPR-3.3'],
                ['type' => 'check', 'prompt' => 'The phone was water-resistant before the repair. What do you do when you close it?', 'options' => ['Fit a new adhesive seal and tell the customer how resistant it is now', 'Close it without glue', 'Promise it is waterproof'], 'answer' => 0, 'explain' => 'Reseal where the design needs it, and be honest about the result.', 'outcome' => 'CPR-3.4'],
                ['type' => 'try', 'activity_code' => 'CPR-S03'],
            ],
        ],
        [
            'code' => 'CPR-L04', 'title' => 'Board-level basics', 'summary' => 'Safe soldering under supervision, cleaning after liquid, and reading a simple board diagram.', 'minutes' => 6, 'outcomes' => ['CPR-4.1', 'CPR-4.2', 'CPR-4.3'],
            'blocks' => [
                ['type' => 'narration', 'script' => 'Board work is where good technicians become great. Start slowly, under supervision, with the right heat and a clean board.'],
                ['type' => 'keypoints', 'items' => ['Solder only under supervision, with fume extraction and safety glasses', 'A good joint is shiny and shaped like a small volcano, not a ball', 'After liquid: battery out, isopropyl alcohol and a soft brush, then dry', 'A board diagram shows where power goes and which parts fail often']],
                ['type' => 'text', 'body' => 'Liquid leaves minerals that keep eating the board after the phone dries. Clean it as soon as possible with **isopropyl alcohol (90% or more)** and a soft brush, never with water or a hairdryer.'],
                ['type' => 'check', 'prompt' => 'What does a good through-hole solder joint look like?', 'options' => ['Shiny, smooth and cone-shaped around the pin', 'A dull ball sitting on top', 'Spread across two pads'], 'answer' => 0, 'explain' => 'Shiny cone: the solder flowed onto both pin and pad.', 'outcome' => 'CPR-4.1'],
                ['type' => 'check', 'prompt' => 'How do you clean a board after liquid damage?', 'options' => ['Battery disconnected, isopropyl alcohol and a soft brush, then let it dry fully', 'Rinse it under the tap', 'Blow it with a hairdryer while it’s on'], 'answer' => 0, 'explain' => 'Isopropyl removes residue and dries without leaving water.', 'outcome' => 'CPR-4.2'],
                ['type' => 'check', 'prompt' => 'Why read the board diagram before you measure?', 'options' => ['It shows where power should be and which parts commonly fail', 'It is the customer’s receipt', 'It shows the phone’s price'], 'answer' => 0, 'explain' => 'You measure the right point instead of guessing.', 'outcome' => 'CPR-4.3'],
                ['type' => 'try', 'activity_code' => 'CPR-S06'],
            ],
        ],
        [
            'code' => 'CPR-L05', 'title' => 'Software, ownership and the law', 'summary' => 'Updates and restores with consent; backups; resets only with proof of ownership; IMEI checks.', 'minutes' => 6, 'outcomes' => ['CPR-5.1', 'CPR-5.2', 'CPR-5.3', 'CPR-5.4'],
            'blocks' => [
                ['type' => 'avatar', 'presenter' => 'thandi', 'script' => 'Sometimes the most important skill in a repair shop is saying no. Let me show you when, and how to say it politely.'],
                ['type' => 'keypoints', 'items' => ['Update or restore software only with the customer’s consent', 'Back up first, and ask the customer to check their data afterwards', 'Reset or unlock only with proof of ownership', 'Check the IMEI; refuse phones reported stolen or blacklisted']],
                ['type' => 'text', 'body' => 'A request to bypass a lock without proof of ownership is a red flag: the phone may be stolen. Decline politely, explain what proof you need (for example the original box with the IMEI, an invoice, or the account details), and never “try anyway”.'],
                ['type' => 'check', 'prompt' => 'Someone asks you to remove the Google lock from a phone with no box, invoice or account. What do you do?', 'options' => ['Politely decline and explain the proof of ownership you need', 'Do it for an extra fee', 'Do it if they seem honest'], 'answer' => 0, 'explain' => 'Without proof it may be stolen; bypassing it helps a thief.', 'outcome' => 'CPR-5.3'],
                ['type' => 'check', 'prompt' => 'The IMEI check shows the phone is blacklisted. What now?', 'options' => ['Refuse the repair and follow the shop’s procedure for suspected stolen devices', 'Repair it quickly', 'Change the IMEI'], 'answer' => 0, 'explain' => 'Changing an IMEI is illegal; blacklisted means reported lost or stolen.', 'outcome' => 'CPR-5.4'],
                ['type' => 'check', 'prompt' => 'Before reinstalling the software, what about the customer’s photos?', 'options' => ['With consent, back them up and ask the customer to check them afterwards', 'They will be fine', 'Delete them to save space'], 'answer' => 0, 'explain' => 'Reinstalling can wipe everything.', 'outcome' => 'CPR-5.2'],
                ['type' => 'try', 'activity_code' => 'CPR-S07'],
            ],
        ],
        [
            'code' => 'CPR-L06', 'title' => 'Handing back, and when it comes back', 'summary' => 'A final test checklist, a clean handover, the warranty explained, and handling returns calmly.', 'minutes' => 5, 'outcomes' => ['CPR-6.1', 'CPR-6.2', 'CPR-6.3', 'CPR-6.4'],
            'blocks' => [
                ['type' => 'narration', 'script' => 'The customer judges your whole repair in the two minutes at the counter. Test everything, show them, and explain the warranty in plain words.'],
                ['type' => 'keypoints', 'items' => ['Run the full test checklist, not only the part you fixed', 'Clean the phone and return every accessory (SIM, case, charger)', 'Show it working, explain the warranty, record payment', 'Returns: listen, retest in front of them, and follow the warranty']],
                ['type' => 'check', 'prompt' => 'You replaced a screen. What do you test before handover?', 'options' => ['Everything on the checklist: touch, display, cameras, sound, charging, network and sensors', 'Only the screen', 'Nothing: it looked fine'], 'answer' => 0, 'explain' => 'Opening a phone can disturb other connectors.', 'outcome' => 'CPR-6.1'],
                ['type' => 'check', 'prompt' => 'A customer returns: the new screen flickers. What first?', 'options' => ['Listen, test it in front of them, and check the warranty on the job card', 'Say it was fine when it left', 'Charge for a new repair'], 'answer' => 0, 'explain' => 'Calm, evidence and the warranty you agreed.', 'outcome' => 'CPR-6.4'],
                ['type' => 'try', 'activity_code' => 'CPR-S05'],
            ],
        ],
        [
            'code' => 'CPR-L07', 'title' => 'Running the workshop', 'summary' => 'Parts and suppliers, a tidy bench and calibrated tools, safe disposal, and keeping the books.', 'minutes' => 5, 'outcomes' => ['CPR-7.1', 'CPR-7.2', 'CPR-7.3', 'CPR-7.4'],
            'blocks' => [
                ['type' => 'narration', 'script' => 'A repair shop is a small business. Good parts, an organised bench, safe disposal and honest records keep it open.'],
                ['type' => 'keypoints', 'items' => ['Tell customers whether a part is original or aftermarket, and the price difference', 'Every tool has a place; meters and irons are checked and calibrated', 'Damaged batteries go to a fire-safe bin, then to a registered recycler', 'Record every sale, expense and part used, the same day']],
                ['type' => 'check', 'prompt' => 'A customer asks why two screens differ in price. What do you say?', 'options' => ['One is original, one is aftermarket; explain the difference in quality and warranty', 'They are the same', 'Choose the cheaper one without telling them'], 'answer' => 0, 'explain' => 'Customers decide with honest information.', 'outcome' => 'CPR-7.1'],
                ['type' => 'check', 'prompt' => 'Where does a swollen battery go?', 'options' => ['The fire-safe battery bin, then a registered e-waste recycler', 'The general rubbish bin', 'A drawer for spare parts'], 'answer' => 0, 'explain' => 'Damaged lithium batteries can catch fire.', 'outcome' => 'CPR-7.3'],
                ['type' => 'check', 'prompt' => 'Why record the parts you used each day?', 'options' => ['To know your stock, your real profit and what to reorder', 'Only for the tax man', 'It doesn’t matter'], 'answer' => 0, 'explain' => 'Without records you don’t know if the shop makes money.', 'outcome' => 'CPR-7.4'],
                ['type' => 'try', 'activity_code' => 'CPR-S08'],
            ],
        ],
    ];

    /** @var list<array{code: string, title: string, summary: string, minutes: int, weight: int, family: string, difficulty: string, outcomes: list<string>, content: array<string, mixed>}> */
    public const SCENARIOS = [
        [
            'code' => 'CPR-S06', 'title' => 'A phone that fell in the bath', 'summary' => 'Check for liquid damage, open it safely, clean the board, read the diagram and reseal it.', 'minutes' => 12, 'weight' => 2,
            'family' => 'Diagnostics and board work', 'difficulty' => 'tough', 'outcomes' => ['CPR-2.3', 'CPR-3.1', 'CPR-3.4', 'CPR-4.1', 'CPR-4.2', 'CPR-4.3'],
            'content' => ['scene' => 'phone-bench', 'pass_mark' => 70, 'variants' => [],
                'job' => ['minutes' => 12, 'customer' => 'Lindiwe’s phone fell in the bath last night. She dried it with a hairdryer and now it won’t start.'],
                'steps' => [
                    ['id' => 'nopower', 'type' => 'choose', 'critical' => true, 'prompt' => 'Lindiwe wants you to “just try switching it on”. What do you say?', 'answer' => 0, 'outcome' => 'CPR-2.3',
                        'options' => ['Not yet: power on a wet board can short it. First I open it and check.', 'Sure, let’s see if it works.', 'Put it in rice for a week.'], 'hints' => ['Water and power don’t mix.'], 'why' => 'Every second of power on a wet board can burn more of it.'],
                    ['id' => 'strap', 'type' => 'tap', 'target' => 'strap', 'prompt' => 'Put on your antistatic strap.', 'sets' => ['strap' => 'on'], 'outcome' => 'CPR-3.1', 'hints' => ['The strap on the mat.'], 'why' => 'Static can finish off a board that survived the water.'],
                    ['id' => 'heat', 'type' => 'tap', 'target' => 'heat-pad', 'prompt' => 'Soften the screen adhesive.', 'sets' => ['heat-pad' => 'on'], 'outcome' => 'CPR-3.1', 'hints' => ['The heat pad.'], 'why' => 'Warm glue lets go without cracking anything.'],
                    ['id' => 'lift', 'type' => 'tap', 'target' => 'spudger', 'prompt' => 'Lift the screen and cut the adhesive with the plastic spudger.', 'sets' => ['screen-old' => 'lifted'], 'outcome' => 'CPR-3.1', 'hints' => ['The plastic tool.'], 'why' => 'Plastic won’t short anything.',
                        'wrong' => [['on' => 'tweezers', 'effect' => 'spark', 'message' => 'Metal near a wet board and battery can short them. Use the plastic spudger.']]],
                    ['id' => 'ldi', 'type' => 'choose', 'prompt' => 'Inside, the liquid-damage sticker is red and there is white crust near the charging port. What does that tell you?', 'answer' => 0, 'outcome' => 'CPR-2.3',
                        'options' => ['Liquid got in and left minerals: the board needs cleaning, and it affects the warranty', 'Nothing: stickers are often red', 'The screen is the only problem'], 'hints' => ['Red sticker, white crust.'], 'why' => 'The crust keeps corroding the board until it is cleaned.'],
                    ['id' => 'shield', 'type' => 'tap', 'target' => 'shield', 'prompt' => 'Take off the connector shield.', 'sets' => ['shield' => 'off', 'screw-short' => 'tray', 'screw-long' => 'tray'], 'outcome' => 'CPR-3.1', 'hints' => ['The metal cover over the connectors.'], 'why' => 'The battery connector is under it.'],
                    ['id' => 'battery', 'type' => 'tap', 'target' => 'battery-plug', 'critical' => true, 'prompt' => 'Disconnect the battery.', 'sets' => ['battery-plug' => 'disconnected'], 'outcome' => 'CPR-3.1', 'hints' => ['The battery connector.'], 'why' => 'Cleaning a live board can short it.',
                        'wrong' => [['on' => 'iso', 'effect' => 'spark', 'message' => 'Battery first: never clean a board that still has power.']]],
                    ['id' => 'clean', 'type' => 'tap', 'target' => 'iso', 'prompt' => 'Clean the corroded area with isopropyl alcohol and a soft brush.', 'sets' => ['iso' => 'used'], 'outcome' => 'CPR-4.2', 'hints' => ['The isopropyl alcohol bottle.'], 'why' => 'Isopropyl dissolves the residue and dries without leaving water.'],
                    ['id' => 'diagram', 'type' => 'choose', 'prompt' => 'The board diagram shows the charging circuit next to the corroded area. What do you check next?', 'answer' => 0, 'outcome' => 'CPR-4.3',
                        'options' => ['The parts in the charging circuit the diagram marks as common failures, for corrosion or damage', 'The camera, because it is expensive', 'Nothing: cleaning always fixes it'], 'hints' => ['Follow the diagram to the part that sits in the wet area.'], 'why' => 'The diagram tells you where to look first.'],
                    ['id' => 'solder', 'type' => 'choose', 'prompt' => 'A small part has a cracked joint. You are still in training. What do you do?', 'answer' => 0, 'outcome' => 'CPR-4.1',
                        'options' => ['Ask your supervisor; reflow it under supervision with fume extraction and glasses', 'Solder it alone, quickly', 'Glue it'], 'hints' => ['Board-level work is supervised in training.'], 'why' => 'Supervised practice now makes you safe on your own later.'],
                    ['id' => 'reconnect', 'type' => 'tap', 'target' => 'battery-plug', 'prompt' => 'The board is clean and dry. Reconnect the battery.', 'sets' => ['battery-plug' => 'connected'], 'outcome' => 'CPR-3.1', 'hints' => ['The battery connector.'], 'why' => 'Only once everything is dry.'],
                    ['id' => 'test', 'type' => 'tap', 'target' => 'phone-power', 'prompt' => 'Now switch it on.', 'sets' => ['phone-power' => 'on', 'display' => 'ok'], 'outcome' => 'CPR-4.2', 'hints' => ['The power button.'], 'why' => 'It starts: the cleaning worked.'],
                    ['id' => 'reseal', 'type' => 'choose', 'prompt' => 'It works. How do you close it?', 'answer' => 0, 'outcome' => 'CPR-3.4',
                        'options' => ['Fit a new adhesive seal, and tell Lindiwe it is not guaranteed water-resistant any more', 'Close it without adhesive', 'Tell her it is waterproof again'], 'hints' => ['New seal, honest words.'], 'why' => 'A new seal keeps dust out; honesty keeps the customer.'],
                ]],
        ],
        [
            'code' => 'CPR-S07', 'title' => '“Can you unlock it for me?”', 'summary' => 'Ask for proof of ownership, check the IMEI, and offer a software restore with a backup and consent.', 'minutes' => 6, 'weight' => 1,
            'family' => 'Software and ownership', 'difficulty' => 'medium', 'outcomes' => ['CPR-5.1', 'CPR-5.2', 'CPR-5.3', 'CPR-5.4'],
            'content' => ['scene' => 'shop-counter', 'voice' => 'male', 'pass_mark' => 70, 'variants' => [],
                'job' => ['minutes' => 6, 'customer' => 'A young man brings a locked phone. He says it was his cousin’s.'],
                'steps' => [
                    ['id' => 'greet', 'type' => 'choose', 'moment' => 'greet', 'line' => 'Hi, can you unlock this phone? It’s stuck on the Google screen.', 'prompt' => 'Greet him.', 'answer' => 0, 'outcome' => 'CPR-5.3',
                        'options' => ['Hi, welcome. Let me look. Is the phone yours?', 'Sure, R300, give me ten minutes.', 'We don’t do that, go away.'], 'hints' => ['Friendly, and find out whose it is.'], 'why' => 'Friendly first; ownership matters before anything else.'],
                    ['id' => 'proof', 'type' => 'choose', 'moment' => 'verify', 'critical' => true, 'line' => 'It was my cousin’s. I don’t have the box or the password.', 'prompt' => 'What do you need before any unlock?', 'answer' => 0, 'outcome' => 'CPR-5.3',
                        'options' => ['Proof of ownership: the box with the matching IMEI, an invoice, or the account details. Without it I can’t unlock it.', 'No problem, I’ll bypass it.', 'Bring the cousin’s ID copy and I’ll do it.'], 'hints' => ['Proof that ties this phone to him.'], 'why' => 'A Google lock protects the owner. Bypassing it without proof can help a thief.',
                        'wrong' => [['on' => 'option:1', 'effect' => 'customer', 'message' => 'Bypassing a lock without proof could mean helping someone use a stolen phone.']]],
                    ['id' => 'imei', 'type' => 'choose', 'moment' => 'comply', 'line' => 'Can you at least check if it’s OK?', 'prompt' => 'You check the IMEI. It is listed as blacklisted (reported stolen).', 'answer' => 0, 'outcome' => 'CPR-5.4',
                        'options' => ['I’m sorry, this phone is reported lost or stolen, so we can’t work on it. The owner can contact the network with the police case.', 'I’ll change the IMEI for you.', 'I’ll fix it but not tell anyone.'], 'hints' => ['Blacklisted means reported lost or stolen.'], 'why' => 'Working on a blacklisted phone, or changing an IMEI, is against the law.'],
                    ['id' => 'next', 'type' => 'choose', 'moment' => 'resolve', 'line' => 'OK… My own phone is slow, though. Can you reset it?', 'prompt' => 'His own phone: he unlocks it in front of you. What do you offer?', 'answer' => 0, 'outcome' => 'CPR-5.2',
                        'options' => ['First a backup of his photos and chats, with his consent; then update or reset, and he checks his data before he leaves', 'Reset it straight away', 'Install apps from an unknown site to speed it up'], 'hints' => ['Backup, consent, then work.'], 'why' => 'A reset wipes everything.'],
                    ['id' => 'update', 'type' => 'choose', 'moment' => 'close', 'line' => 'Will it be faster after?', 'prompt' => 'Close honestly.', 'answer' => 0, 'outcome' => 'CPR-5.1',
                        'options' => ['After the official update and clean-up it should be faster; I’ll show you before you pay. Sign here to agree to the backup and reset.', 'It will be like new, guaranteed.', 'No idea.'], 'hints' => ['Official software, consent, honest promise.'], 'why' => 'Official updates with written consent protect you both.'],
                ]],
        ],
        [
            'code' => 'CPR-S08', 'title' => 'Closing the shop on Friday', 'summary' => 'Handle a returned repair, sort the bench and tools, dispose of batteries and record the day’s takings.', 'minutes' => 7, 'weight' => 1,
            'family' => 'Workshop and customers', 'difficulty' => 'easy', 'outcomes' => ['CPR-6.4', 'CPR-7.2', 'CPR-7.3', 'CPR-7.4'],
            'content' => ['scene' => 'shop-counter', 'voice' => 'female', 'pass_mark' => 70, 'variants' => [],
                'job' => ['minutes' => 7, 'customer' => 'It’s 16:45 on Friday. Mrs Khumalo comes in: the screen you fitted on Tuesday has a dead strip.'],
                'steps' => [
                    ['id' => 'listen', 'type' => 'choose', 'moment' => 'empathise', 'line' => 'This screen you put in is already broken! I paid R1 200!', 'prompt' => 'Respond.', 'answer' => 0, 'outcome' => 'CPR-6.4',
                        'options' => ['I’m sorry, let me look at it with you now and check the job card.', 'It was fine when it left.', 'You must have dropped it.'], 'hints' => ['Listen and look before you judge.'], 'why' => 'Calm and evidence turn an angry customer into a loyal one.'],
                    ['id' => 'warranty', 'type' => 'choose', 'moment' => 'resolve', 'line' => 'So what now?', 'prompt' => 'The job card shows a 3-month warranty on the screen, and there is no new damage.', 'answer' => 0, 'outcome' => 'CPR-6.4',
                        'options' => ['It’s under warranty: we’ll replace the screen free, by Monday at 12. I’ll log it as a return.', 'Pay half and we’ll fix it.', 'Come back next month.'], 'hints' => ['The warranty you agreed.'], 'why' => 'Honour the warranty and record the return: patterns show bad parts.'],
                    ['id' => 'batteries', 'type' => 'choose', 'moment' => 'comply', 'line' => '', 'prompt' => 'After she leaves: two swollen batteries from today are on the bench. Where do they go?', 'answer' => 0, 'outcome' => 'CPR-7.3',
                        'options' => ['Into the fire-safe battery bin, for collection by the registered recycler', 'In the general bin', 'In the drawer with the spare parts'], 'hints' => ['Damaged lithium can catch fire.'], 'why' => 'Swollen batteries can ignite overnight.'],
                    ['id' => 'bench', 'type' => 'choose', 'moment' => 'resolve', 'line' => '', 'prompt' => 'The soldering station read 30 °C higher than set this week. What do you do?', 'answer' => 0, 'outcome' => 'CPR-7.2',
                        'options' => ['Label it out of use, report it, and have it checked and calibrated before Monday', 'Keep using it: just set it lower', 'Ignore it'], 'hints' => ['Tools you can trust.'], 'why' => 'A tool that lies about its temperature damages boards.'],
                    ['id' => 'books', 'type' => 'choose', 'moment' => 'close', 'line' => '', 'prompt' => 'Last job of the day: the records.', 'answer' => 0, 'outcome' => 'CPR-7.4',
                        'options' => ['Record today’s sales, expenses and the parts used, and note the warranty return', 'Do it at month-end from memory', 'Only count the cash'], 'hints' => ['Same day, every day.'], 'why' => 'Daily records show your real profit and when to reorder.'],
                ]],
        ],
    ];

    /**
     * Draft question banks, one knowledge test per duty area, 3 questions per outcome. Saved as drafts: a test is
     * published only after an SME review (the platform enforces it).
     *
     * @var list<array{code: string, title: string, outcomes: list<string>, questions: list<array<string, mixed>>}>
     */
    public const TESTS = [
        ['code' => 'CPR-K01', 'title' => 'Knowledge check: customer intake and job cards', 'outcomes' => ['CPR-1.1', 'CPR-1.2', 'CPR-1.3', 'CPR-1.4'], 'questions' => [
            ['type' => 'single', 'outcome' => 'CPR-1.1', 'prompt' => 'Which number identifies a specific phone on the job card?', 'options' => ['The IMEI', 'The customer’s ID number', 'The price'], 'answer' => 0, 'explain' => 'The IMEI (dial *#06#).'],
            ['type' => 'multi', 'outcome' => 'CPR-1.1', 'prompt' => 'What do you record when receiving a phone? Choose all that apply.', 'options' => ['Make and model', 'IMEI or serial', 'Its condition, checked with the customer', 'The customer’s banking PIN'], 'answer' => [0, 1, 2], 'explain' => 'Device details and condition; never a PIN.'],
            ['type' => 'short', 'outcome' => 'CPR-1.1', 'prompt' => 'Explain how to find an IMEI without opening the phone.', 'model_answer' => 'Dial *#06#, or look in Settings, About phone (or on the SIM tray or box).', 'marks' => 2],
            ['type' => 'single', 'outcome' => 'CPR-1.2', 'prompt' => 'Why photograph existing damage at the counter?', 'options' => ['So there is no argument later about what was already damaged', 'For social media', 'It is not needed'], 'answer' => 0, 'explain' => 'Agreed evidence protects both sides.'],
            ['type' => 'single', 'outcome' => 'CPR-1.2', 'prompt' => 'The customer wants only the screen fixed, but the back is cracked too. You…', 'options' => ['Note both, and confirm in writing that only the screen is being repaired', 'Fix both and charge for both', 'Ignore the back'], 'answer' => 0, 'explain' => 'Confirm exactly what is repaired.'],
            ['type' => 'short', 'outcome' => 'CPR-1.2', 'prompt' => 'List two things to photograph when booking in a phone.', 'model_answer' => 'Every scratch, crack or dent (front, back and sides) and the screen with the phone switched on if possible.', 'marks' => 2],
            ['type' => 'single', 'outcome' => 'CPR-1.3', 'prompt' => 'Before a repair, why do you explain data-loss risk?', 'options' => ['The repair can wipe data; the customer decides on a backup and gives consent', 'To scare the customer', 'To sell a memory card'], 'answer' => 0, 'explain' => 'Informed consent.'],
            ['type' => 'single', 'outcome' => 'CPR-1.3', 'prompt' => 'What must be agreed before work starts?', 'options' => ['The quote, the timeframe and the warranty', 'Only the colour of the screen', 'Nothing: agree at collection'], 'answer' => 0, 'explain' => 'Agree first, then work.'],
            ['type' => 'short', 'outcome' => 'CPR-1.3', 'prompt' => 'Write what you say to explain data risk before a screen repair.', 'model_answer' => 'A screen repair doesn’t usually touch your data, but there is a small risk it could be lost. Would you like to back it up first? Please sign here to say you understand.', 'marks' => 3],
            ['type' => 'single', 'outcome' => 'CPR-1.4', 'prompt' => 'What does the customer get when you book the phone in?', 'options' => ['A copy of the job card or a receipt', 'Nothing', 'A verbal promise'], 'answer' => 0, 'explain' => 'Written proof of what was handed in.'],
            ['type' => 'multi', 'outcome' => 'CPR-1.4', 'prompt' => 'A complete job card has… Choose all that apply.', 'options' => ['Device details and IMEI', 'The fault and the agreed quote', 'Timeframe and warranty', 'The customer’s signature'], 'answer' => [0, 1, 2, 3], 'explain' => 'All four.'],
            ['type' => 'short', 'outcome' => 'CPR-1.4', 'prompt' => 'Why must the customer sign the job card?', 'model_answer' => 'It shows they agreed to the work, the quote, the timeframe and the warranty, and to the condition recorded.', 'marks' => 2],
        ]],
        ['code' => 'CPR-K02', 'title' => 'Knowledge check: diagnostics', 'outcomes' => ['CPR-2.1', 'CPR-2.2', 'CPR-2.3', 'CPR-2.4'], 'questions' => [
            ['type' => 'single', 'outcome' => 'CPR-2.1', 'prompt' => 'Why test in the same order every time?', 'options' => ['So nothing is missed', 'It is faster to skip tests', 'Customers like it'], 'answer' => 0, 'explain' => 'A fixed order catches everything.'],
            ['type' => 'multi', 'outcome' => 'CPR-2.1', 'prompt' => 'Which are part of a structured test? Choose all that apply.', 'options' => ['Power and charging', 'Display and touch', 'Audio and camera', 'Network and sensors'], 'answer' => [0, 1, 2, 3], 'explain' => 'All of them.'],
            ['type' => 'short', 'outcome' => 'CPR-2.1', 'prompt' => 'Name four functions you test on every phone.', 'model_answer' => 'Any four of: power, charging, display, touch, audio, camera, network, sensors.', 'marks' => 2],
            ['type' => 'single', 'outcome' => 'CPR-2.2', 'prompt' => 'A USB power meter shows almost 0 A while charging. Likely meaning?', 'options' => ['The phone is not taking charge (battery or port)', 'It is charging perfectly', 'The screen is broken'], 'answer' => 0, 'explain' => 'No current, no charging.'],
            ['type' => 'single', 'outcome' => 'CPR-2.2', 'prompt' => 'High current, heat and no start-up suggest…', 'options' => ['A short on the board', 'A good battery', 'A software update'], 'answer' => 0, 'explain' => 'Unplug and investigate.'],
            ['type' => 'short', 'outcome' => 'CPR-2.2', 'prompt' => 'What does a multimeter or USB meter help you avoid?', 'model_answer' => 'Guessing and replacing parts that are fine: it shows what the phone actually draws or what voltage is present.', 'marks' => 2],
            ['type' => 'single', 'outcome' => 'CPR-2.3', 'prompt' => 'A red liquid-damage indicator means…', 'options' => ['The phone has been in contact with liquid', 'The phone is new', 'The battery is full'], 'answer' => 0, 'explain' => 'Liquid contact.'],
            ['type' => 'single', 'outcome' => 'CPR-2.3', 'prompt' => 'Signs of a previous repair include…', 'options' => ['Missing or mixed screws, non-original parts, extra glue', 'A full battery', 'A clean screen'], 'answer' => 0, 'explain' => 'Earlier work changes warranty and risk.'],
            ['type' => 'short', 'outcome' => 'CPR-2.3', 'prompt' => 'Why record liquid damage before you repair?', 'model_answer' => 'It affects what can be fixed, the risk of more faults later, and the warranty; the customer must know before agreeing.', 'marks' => 2],
            ['type' => 'single', 'outcome' => 'CPR-2.4', 'prompt' => 'When do you recommend declining a repair?', 'options' => ['When it costs more than the phone is worth or is unsafe', 'Never', 'When you are tired'], 'answer' => 0, 'explain' => 'Honest advice.'],
            ['type' => 'single', 'outcome' => 'CPR-2.4', 'prompt' => 'Where do you write your findings?', 'options' => ['On the job card, before you talk to the customer', 'Nowhere', 'On a sticky note'], 'answer' => 0, 'explain' => 'Findings belong on the record.'],
            ['type' => 'short', 'outcome' => 'CPR-2.4', 'prompt' => 'Write a finding and recommendation for: battery takes no charge, port is fine.', 'model_answer' => 'Port tested OK with the meter; battery draws almost no current and does not charge. Recommend a new battery; quote and timeframe on the job card.', 'marks' => 3],
        ]],
        ['code' => 'CPR-K03', 'title' => 'Knowledge check: module-level repairs', 'outcomes' => ['CPR-3.1', 'CPR-3.2', 'CPR-3.3', 'CPR-3.4'], 'questions' => [
            ['type' => 'single', 'outcome' => 'CPR-3.1', 'prompt' => 'What do you disconnect first once the phone is open?', 'options' => ['The battery', 'The camera', 'The speaker'], 'answer' => 0, 'explain' => 'Battery first.'],
            ['type' => 'single', 'outcome' => 'CPR-3.1', 'prompt' => 'Why heat the screen edge before opening?', 'options' => ['To soften the adhesive so it lifts without cracking', 'To dry the phone', 'To test the battery'], 'answer' => 0, 'explain' => 'Warm glue lets go.'],
            ['type' => 'short', 'outcome' => 'CPR-3.1', 'prompt' => 'List the tools to open a glued phone safely.', 'model_answer' => 'Heat pad or heat gun, suction cup, plastic picks or spudger, antistatic strap.', 'marks' => 2],
            ['type' => 'multi', 'outcome' => 'CPR-3.2', 'prompt' => 'Which parts are module-level replacements? Choose all that apply.', 'options' => ['Screen', 'Battery', 'Charging port', 'The processor chip'], 'answer' => [0, 1, 2], 'explain' => 'The chip is board-level work.'],
            ['type' => 'single', 'outcome' => 'CPR-3.2', 'prompt' => 'Before fitting a new screen permanently, you…', 'options' => ['Test it connected but not glued', 'Glue it first', 'Skip testing'], 'answer' => 0, 'explain' => 'Test before you glue.'],
            ['type' => 'short', 'outcome' => 'CPR-3.2', 'prompt' => 'What do you check after replacing a charging port?', 'model_answer' => 'That it charges (with the meter showing normal current), data/USB works, and the port fits the cable firmly.', 'marks' => 2],
            ['type' => 'single', 'outcome' => 'CPR-3.3', 'prompt' => 'How do you keep screws in order?', 'options' => ['On a screw mat in the order they came out', 'In a cup all together', 'In your pocket'], 'answer' => 0, 'explain' => 'Lengths differ.'],
            ['type' => 'single', 'outcome' => 'CPR-3.3', 'prompt' => 'How do you connect a flex connector?', 'options' => ['Line it up and press gently and evenly until it clicks', 'Force it at an angle', 'Use metal tweezers to push hard'], 'answer' => 0, 'explain' => 'Gentle and even.'],
            ['type' => 'short', 'outcome' => 'CPR-3.3', 'prompt' => 'Why is a long screw in a short hole dangerous?', 'model_answer' => 'It can go through and pierce the board (or battery) under it, killing the phone.', 'marks' => 2],
            ['type' => 'single', 'outcome' => 'CPR-3.4', 'prompt' => 'Why apply a new seal when closing some phones?', 'options' => ['To restore dust and water resistance as far as the design allows', 'For decoration', 'To make it heavier'], 'answer' => 0, 'explain' => 'The old seal is broken when you open it.'],
            ['type' => 'single', 'outcome' => 'CPR-3.4', 'prompt' => 'After resealing, what do you tell the customer?', 'options' => ['How water-resistant it is now, honestly', 'That it is 100% waterproof', 'Nothing'], 'answer' => 0, 'explain' => 'Honest expectations.'],
            ['type' => 'short', 'outcome' => 'CPR-3.4', 'prompt' => 'Name two places in a phone that may need new adhesive or a seal after repair.', 'model_answer' => 'Around the screen (frame adhesive) and the back cover; also some ports or the battery adhesive strips.', 'marks' => 2],
        ]],
        ['code' => 'CPR-K04', 'title' => 'Knowledge check: board-level basics', 'outcomes' => ['CPR-4.1', 'CPR-4.2', 'CPR-4.3'], 'questions' => [
            ['type' => 'single', 'outcome' => 'CPR-4.1', 'prompt' => 'A good solder joint looks…', 'options' => ['Shiny and cone-shaped', 'Dull and ball-shaped', 'Spread over two pads'], 'answer' => 0, 'explain' => 'Shiny cone.'],
            ['type' => 'multi', 'outcome' => 'CPR-4.1', 'prompt' => 'Soldering safety: choose all that apply.', 'options' => ['Fume extraction', 'Safety glasses', 'Supervision while training', 'Eating at the bench'], 'answer' => [0, 1, 2], 'explain' => 'Never eat at the bench.'],
            ['type' => 'short', 'outcome' => 'CPR-4.1', 'prompt' => 'What is a “bridge” in soldering and why is it bad?', 'model_answer' => 'Solder joining two pads that should be separate; it creates a short circuit.', 'marks' => 2],
            ['type' => 'single', 'outcome' => 'CPR-4.2', 'prompt' => 'Best cleaner for a board after liquid damage?', 'options' => ['Isopropyl alcohol (90%+)', 'Tap water', 'Dishwashing liquid'], 'answer' => 0, 'explain' => 'It dissolves residue and dries cleanly.'],
            ['type' => 'single', 'outcome' => 'CPR-4.2', 'prompt' => 'What must happen before cleaning a board?', 'options' => ['Battery disconnected', 'Phone switched on', 'Screen glued'], 'answer' => 0, 'explain' => 'No power while cleaning.'],
            ['type' => 'short', 'outcome' => 'CPR-4.2', 'prompt' => 'Why is a hairdryer a bad idea after liquid damage?', 'model_answer' => 'Heat can damage parts and push liquid further in; it doesn’t remove the mineral residue that keeps corroding the board.', 'marks' => 2],
            ['type' => 'single', 'outcome' => 'CPR-4.3', 'prompt' => 'A board diagram helps you…', 'options' => ['Find where power should be and common failure points', 'Price the repair', 'Book in the phone'], 'answer' => 0, 'explain' => 'Measure the right place.'],
            ['type' => 'single', 'outcome' => 'CPR-4.3', 'prompt' => 'A phone doesn’t charge and the diagram shows a charging chip near the port. You…', 'options' => ['Check the port and the charging circuit parts first', 'Replace the screen', 'Replace the camera'], 'answer' => 0, 'explain' => 'Follow the circuit.'],
            ['type' => 'short', 'outcome' => 'CPR-4.3', 'prompt' => 'Name two common failure points you might look for on a board diagram.', 'model_answer' => 'For example the charging circuit near the port, the battery connector, power management parts, or connectors that are often corroded.', 'marks' => 2],
        ]],
        ['code' => 'CPR-K05', 'title' => 'Knowledge check: software services and the law', 'outcomes' => ['CPR-5.1', 'CPR-5.2', 'CPR-5.3', 'CPR-5.4'], 'questions' => [
            ['type' => 'single', 'outcome' => 'CPR-5.1', 'prompt' => 'Before restoring a phone’s software you need…', 'options' => ['The customer’s consent', 'Nothing', 'Their bank card'], 'answer' => 0, 'explain' => 'A restore can wipe data.'],
            ['type' => 'single', 'outcome' => 'CPR-5.1', 'prompt' => 'Where should software and apps come from?', 'options' => ['Official sources (the maker’s update, the official app store)', 'Any website', 'A stranger’s flash drive'], 'answer' => 0, 'explain' => 'Unofficial software can carry malware.'],
            ['type' => 'short', 'outcome' => 'CPR-5.1', 'prompt' => 'What do you tell a customer before an operating-system update?', 'model_answer' => 'It may take a while, it should keep their data but a backup is safer, and I need their consent.', 'marks' => 2],
            ['type' => 'single', 'outcome' => 'CPR-5.2', 'prompt' => 'After restoring data, you…', 'options' => ['Ask the customer to check their photos, chats and contacts', 'Hand it back quickly', 'Delete the backup at once'], 'answer' => 0, 'explain' => 'They confirm their data.'],
            ['type' => 'single', 'outcome' => 'CPR-5.2', 'prompt' => 'When may you delete the backup you made?', 'options' => ['After the customer confirms everything is there, as agreed', 'Straight away', 'Never tell them'], 'answer' => 0, 'explain' => 'Keep it until they confirm.'],
            ['type' => 'short', 'outcome' => 'CPR-5.2', 'prompt' => 'Name two kinds of data customers usually care most about.', 'model_answer' => 'Photos and chats (for example WhatsApp), and contacts.', 'marks' => 2],
            ['type' => 'single', 'outcome' => 'CPR-5.3', 'prompt' => 'Someone wants a lock removed but has no proof of ownership. You…', 'options' => ['Decline politely and explain what proof is needed', 'Do it for extra money', 'Do it if they look honest'], 'answer' => 0, 'explain' => 'It may be stolen.'],
            ['type' => 'multi', 'outcome' => 'CPR-5.3', 'prompt' => 'Acceptable proof of ownership: choose all that apply.', 'options' => ['The box with the matching IMEI', 'An invoice in their name', 'Signing in to the phone’s account', 'Saying it is theirs'], 'answer' => [0, 1, 2], 'explain' => 'Proof, not words.'],
            ['type' => 'short', 'outcome' => 'CPR-5.3', 'prompt' => 'Write how you politely decline a lock bypass without proof.', 'model_answer' => 'I’m sorry, I can only unlock a phone with proof that it’s yours, like the box with the IMEI or the invoice. Bring that and I’ll gladly help.', 'marks' => 2],
            ['type' => 'single', 'outcome' => 'CPR-5.4', 'prompt' => 'A blacklisted IMEI means…', 'options' => ['The phone was reported lost or stolen', 'The phone is new', 'The phone has a cracked screen'], 'answer' => 0, 'explain' => 'Reported to the networks.'],
            ['type' => 'single', 'outcome' => 'CPR-5.4', 'prompt' => 'Changing a phone’s IMEI is…', 'options' => ['Illegal', 'A normal repair', 'Required after a screen repair'], 'answer' => 0, 'explain' => 'Never change an IMEI.'],
            ['type' => 'short', 'outcome' => 'CPR-5.4', 'prompt' => 'What do you do with a phone whose IMEI shows as blacklisted?', 'model_answer' => 'Refuse the repair, follow the shop’s procedure for suspected stolen devices, and explain the owner must contact their network (with the police case).', 'marks' => 3],
        ]],
        ['code' => 'CPR-K06', 'title' => 'Knowledge check: quality control and handover', 'outcomes' => ['CPR-6.1', 'CPR-6.2', 'CPR-6.3', 'CPR-6.4'], 'questions' => [
            ['type' => 'single', 'outcome' => 'CPR-6.1', 'prompt' => 'After a screen repair you test…', 'options' => ['Every function on the checklist', 'Only the screen', 'Nothing'], 'answer' => 0, 'explain' => 'Opening can disturb other parts.'],
            ['type' => 'multi', 'outcome' => 'CPR-6.1', 'prompt' => 'Final checklist items: choose all that apply.', 'options' => ['Touch and display', 'Cameras and sound', 'Charging and network', 'The customer’s social media'], 'answer' => [0, 1, 2], 'explain' => 'Functions, not private data.'],
            ['type' => 'short', 'outcome' => 'CPR-6.1', 'prompt' => 'Why test sensors (like proximity) after a screen repair?', 'model_answer' => 'They sit near the screen and can be disturbed; for example the screen must switch off near the ear during calls.', 'marks' => 2],
            ['type' => 'single', 'outcome' => 'CPR-6.2', 'prompt' => 'At handover, what do you return?', 'options' => ['The phone, clean, with every accessory (SIM, case, charger)', 'Only the phone', 'Whatever is on the bench'], 'answer' => 0, 'explain' => 'Everything they brought.'],
            ['type' => 'single', 'outcome' => 'CPR-6.2', 'prompt' => 'Why show the customer the working repair?', 'options' => ['They see it works before they pay and leave', 'It wastes time', 'It isn’t needed'], 'answer' => 0, 'explain' => 'Agreement on the spot.'],
            ['type' => 'short', 'outcome' => 'CPR-6.2', 'prompt' => 'List three things you do at handover.', 'model_answer' => 'Clean the phone, return all accessories, and show the customer it works (then explain the warranty).', 'marks' => 3],
            ['type' => 'single', 'outcome' => 'CPR-6.3', 'prompt' => 'A good warranty explanation includes…', 'options' => ['What is covered, for how long, and what is not', 'Only “it’s guaranteed”', 'Nothing'], 'answer' => 0, 'explain' => 'Clear and specific.'],
            ['type' => 'single', 'outcome' => 'CPR-6.3', 'prompt' => 'Where is the payment recorded?', 'options' => ['On the job card and in the shop’s records, with a receipt', 'Only in your head', 'Nowhere for cash'], 'answer' => 0, 'explain' => 'Every payment recorded.'],
            ['type' => 'short', 'outcome' => 'CPR-6.3', 'prompt' => 'Explain a 3-month screen warranty in one plain sentence.', 'model_answer' => 'If this screen stops working by itself in the next three months, we replace it free; drops and water damage are not covered.', 'marks' => 2],
            ['type' => 'single', 'outcome' => 'CPR-6.4', 'prompt' => 'A customer returns angry. First step?', 'options' => ['Listen and test the phone in front of them', 'Argue', 'Refuse to look'], 'answer' => 0, 'explain' => 'Calm and evidence.'],
            ['type' => 'single', 'outcome' => 'CPR-6.4', 'prompt' => 'Why log every return?', 'options' => ['To spot bad parts or repeated mistakes', 'To blame the customer', 'It is not needed'], 'answer' => 0, 'explain' => 'Patterns show problems.'],
            ['type' => 'short', 'outcome' => 'CPR-6.4', 'prompt' => 'What do you check on the job card when a repair comes back?', 'model_answer' => 'The date and repair done, the warranty terms, and the condition recorded at booking (photos), to see if it is covered.', 'marks' => 2],
        ]],
        ['code' => 'CPR-K07', 'title' => 'Knowledge check: workshop operations', 'outcomes' => ['CPR-7.1', 'CPR-7.2', 'CPR-7.3', 'CPR-7.4'], 'questions' => [
            ['type' => 'single', 'outcome' => 'CPR-7.1', 'prompt' => 'What must customers know about a part?', 'options' => ['Whether it is original or aftermarket', 'The supplier’s phone number', 'Nothing'], 'answer' => 0, 'explain' => 'Quality and price differ.'],
            ['type' => 'single', 'outcome' => 'CPR-7.1', 'prompt' => 'Why track ordered parts?', 'options' => ['To tell customers honestly when their repair will be ready', 'For fun', 'It isn’t needed'], 'answer' => 0, 'explain' => 'Honest timeframes.'],
            ['type' => 'short', 'outcome' => 'CPR-7.1', 'prompt' => 'Explain to a customer the difference between an original and an aftermarket screen.', 'model_answer' => 'The original is made by the phone’s maker: better colour and touch, costs more. Aftermarket is cheaper, quality varies; warranty may differ.', 'marks' => 3],
            ['type' => 'single', 'outcome' => 'CPR-7.2', 'prompt' => 'A meter gives wrong readings. You…', 'options' => ['Take it out of use and have it calibrated or replaced', 'Keep using it', 'Guess the right value'], 'answer' => 0, 'explain' => 'Tools you can trust.'],
            ['type' => 'single', 'outcome' => 'CPR-7.2', 'prompt' => 'Why keep every tool in its place?', 'options' => ['You find it fast and notice if something is missing', 'It looks nice for photos', 'No reason'], 'answer' => 0, 'explain' => 'Organised and safe.'],
            ['type' => 'short', 'outcome' => 'CPR-7.2', 'prompt' => 'Name two tools that need regular checking or calibration.', 'model_answer' => 'The soldering station (temperature) and the multimeter or USB meter.', 'marks' => 2],
            ['type' => 'single', 'outcome' => 'CPR-7.3', 'prompt' => 'A swollen battery goes…', 'options' => ['Into the fire-safe battery bin, then to a registered recycler', 'Into the general bin', 'Back into a phone'], 'answer' => 0, 'explain' => 'Fire risk.'],
            ['type' => 'single', 'outcome' => 'CPR-7.3', 'prompt' => 'E-waste from the shop goes to…', 'options' => ['A registered e-waste recycler', 'A municipal rubbish truck', 'A river'], 'answer' => 0, 'explain' => 'Toxic materials.'],
            ['type' => 'short', 'outcome' => 'CPR-7.3', 'prompt' => 'Why are damaged lithium batteries dangerous?', 'model_answer' => 'They can overheat, catch fire or explode, even days later, especially if punctured or swollen.', 'marks' => 2],
            ['type' => 'single', 'outcome' => 'CPR-7.4', 'prompt' => 'When should sales and expenses be recorded?', 'options' => ['The same day', 'At month-end from memory', 'Never'], 'answer' => 0, 'explain' => 'Same day, accurate.'],
            ['type' => 'multi', 'outcome' => 'CPR-7.4', 'prompt' => 'Good shop records include… Choose all that apply.', 'options' => ['Income from repairs', 'Expenses (parts, rent)', 'Stock used and in hand', 'Customers’ phone passwords'], 'answer' => [0, 1, 2], 'explain' => 'Never passwords.'],
            ['type' => 'short', 'outcome' => 'CPR-7.4', 'prompt' => 'How do daily records help a small repair shop?', 'model_answer' => 'They show the real profit, what stock to reorder, and give evidence for tax and for warranty returns.', 'marks' => 2],
        ]],
    ];
}
