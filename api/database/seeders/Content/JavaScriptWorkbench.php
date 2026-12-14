<?php

declare(strict_types=1);

namespace Database\Seeders\Content;

/**
 * P2a-1 (14 Dec 2026): the first JavaScript Programmer coding jobs on the workbench, one per mode, linked to the
 * curriculum's practical activities (SP-220373). Written by Mayura Consultancy Services; every expected value was
 * computed by running the reference solution, and the fix job's starting code fails its checks. Published for the
 * pilot with no subject-expert review on record (the experts validate them with the review tools).
 * The rest of the JavaScript jobs follow in P2a-2 and P4.
 */
final class JavaScriptWorkbench
{
    public const FAMILIES = [];

    public const LESSONS = [];

    public const TESTS = [];

    /** @return list<array<string, mixed>> */
    public static function scenarios(): array
    {
        return [self::till(), self::taxi()];
    }

    /** @return array<string, mixed> */
    private static function till(): array
    {
        return [
            'code' => 'JSP-S01', 'title' => 'Spaza shop till: total with VAT', 'summary' => 'Write the function that adds up a basket and adds 15% VAT, rounded to the cent, as a number the till can use.',
            'family' => 'Functions and operators', 'difficulty' => 'easy', 'minutes' => 15, 'weight' => 1, 'outcomes' => ['JSP-PM02-PA0303', 'JSP-PM02-PA0701'],
            'content' => ['scene' => 'code-workbench', 'pass_mark' => 70, 'outcome' => 'JSP-PM02-PA0303', 'job' => null, 'workbench' => [
                'language' => 'javascript', 'mode' => 'build', 'file' => 'till.js',
                'task' => ['title' => 'Write totalWithVat(items): the basket total with 15% VAT, rounded to the cent.', 'detail' => 'Return a number, not text', 'lines' => ''],
                'topic' => 'functions that return a value, and arithmetic operators (PA0303, PA0701)',
                'ticket' => ['from' => 'Thandi Mokoena', 'role' => 'Owner, Mokoena Spaza · Soweto', 'text' => 'The till needs a total for each basket, VAT included. Can you write it for me?'],
                'requirements' => ['Each item has a price (rands) and a qty.', 'Add VAT at 15% to the subtotal.', 'Round to the nearest cent.', 'An empty basket costs 0.', 'Return a number, so the till can add it up.'],
                'example' => "bread  2 × R18.50\nmilk   1 × R24.99\n→ 71.29",
                'starter' => "// Mokoena Spaza till: the basket total, VAT included\nconst VAT_RATE = 0.15;\n\nfunction totalWithVat(items) {\n  // Add up price × qty for every item, add VAT, round to the cent.\n\n}\n\nconsole.log(totalWithVat([{ price: 18.5, qty: 2 }, { price: 24.99, qty: 1 }]));\n",
                'solution' => "const VAT_RATE = 0.15;\nfunction totalWithVat(items) {\n  let subtotal = 0;\n  for (const item of items) {\n    subtotal += item.price * item.qty;\n  }\n  return Math.round(subtotal * (1 + VAT_RATE) * 100) / 100;\n}\n",
                'tests' => [
                    ['name' => 'Two loaves and a milk', 'call' => 'totalWithVat([{ price: 18.5, qty: 2 }, { price: 24.99, qty: 1 }])', 'expect' => 71.29],
                    ['name' => 'One item, quantity 3', 'call' => 'totalWithVat([{ price: 12, qty: 3 }])', 'expect' => 41.4],
                    ['name' => 'Empty basket costs 0', 'call' => 'totalWithVat([])', 'expect' => 0],
                ],
                'hidden' => [
                    ['name' => 'Rounds to the cent', 'call' => 'totalWithVat([{ price: 9.99, qty: 1 }])', 'expect' => 11.49],
                    ['name' => 'Several items', 'call' => 'totalWithVat([{ price: 7.5, qty: 4 }, { price: 31.2, qty: 2 }])', 'expect' => 106.26],
                    ['name' => 'Small prices add up exactly', 'call' => 'totalWithVat([{ price: 1.1, qty: 10 }])', 'expect' => 12.65],
                ],
                'hints' => [
                    'Start with a subtotal of 0, then add price × qty for each item in a loop.',
                    'VAT included is subtotal × (1 + VAT_RATE).',
                    'To round to the cent and keep a number: Math.round(total * 100) / 100.',
                ],
            ]],
        ];
    }

    /** @return array<string, mixed> */
    private static function taxi(): array
    {
        $starter = "// Bara taxi rank: how many taxis are full and ready to leave\nfunction countFull(taxis) {\n  let full = 0;\n  for (let i = 0; i <= taxis.length; i++) {\n    if (taxis[i].passengers === taxis[i].seats) {\n      full = full + 1;\n    }\n  }\n  return full;\n}\n";

        return [
            'code' => 'JSP-S02', 'title' => 'Taxi rank board: it crashes', 'summary' => 'The rank board stopped showing full taxis. Find the bug in the loop, fix it, and explain why it broke.',
            'family' => 'Loops and arrays', 'difficulty' => 'easy', 'minutes' => 15, 'weight' => 1, 'outcomes' => ['JSP-PM02-PA0501', 'JSP-PM02-PA0402'],
            'content' => ['scene' => 'code-workbench', 'pass_mark' => 70, 'outcome' => 'JSP-PM02-PA0501', 'job' => null, 'workbench' => [
                'language' => 'javascript', 'mode' => 'fix', 'file' => 'rank.js',
                'task' => ['title' => 'countFull(taxis) crashes instead of counting the full taxis. Find the bug and fix it.', 'detail' => 'Change as little as you can', 'lines' => '4–8'],
                'topic' => 'for loops, and reading array items by index (PA0501, PA0402)',
                'ticket' => ['from' => 'Bongani Zulu', 'role' => 'Rank marshal, Bara taxi rank', 'text' => 'Since this morning the board shows an error instead of how many taxis are full. Drivers are shouting. Please fix it!'],
                'requirements' => ['A taxi is full when passengers equals seats.', 'Return how many taxis are full.', 'An empty rank has 0 full taxis.'],
                'example' => '15/15, 9/15, 15/15 → 2',
                'starter' => $starter,
                'solution' => str_replace('i <= taxis.length', 'i < taxis.length', $starter),
                'tests' => [
                    ['name' => 'Two of three taxis are full', 'call' => 'countFull([{ passengers: 15, seats: 15 }, { passengers: 9, seats: 15 }, { passengers: 15, seats: 15 }])', 'expect' => 2],
                    ['name' => 'None full', 'call' => 'countFull([{ passengers: 3, seats: 15 }])', 'expect' => 0],
                    ['name' => 'Empty rank', 'call' => 'countFull([])', 'expect' => 0],
                ],
                'hidden' => [
                    ['name' => 'A 22-seater', 'call' => 'countFull([{ passengers: 22, seats: 22 }])', 'expect' => 1],
                    ['name' => 'A busy morning', 'call' => 'countFull([{ passengers: 15, seats: 15 }, { passengers: 15, seats: 15 }, { passengers: 15, seats: 15 }, { passengers: 14, seats: 15 }])', 'expect' => 3],
                ],
                'hints' => [
                    'Run it: the error says it cannot read "passengers" of undefined. Which taxi does not exist?',
                    'With 3 taxis, the indexes are 0, 1 and 2. What is i on the last time round the loop?',
                    'The loop must stop before i reaches taxis.length.',
                ],
            ]],
        ];
    }
}
