<?php

declare(strict_types=1);

namespace App\Learning;

/**
 * SL-2 (Srini, 22 Dec 2026: "we cannot make it so much complicated"): the reading check every simulator must pass
 * before it is published, the same limits as packages/core/src/glossary.ts. Learners are often early school leavers
 * reading English as a second language, so each sentence stays short and each step asks for one thing.
 *
 * It also checks that a step's action fits its screen: moving parts (pick up, put down) is for the 3D bench only.
 */
final class PlainWords
{
    /** The most words a sentence may have: a step's instruction, and any other line (why, hints, mistakes). */
    public const STEP = 18;

    public const LINE = 25;

    /**
     * The boxes a learner types into, per desk scene (the same list as DESK_INPUTS in packages/core/src/simple.ts,
     * checked by web/src/test/simpleSims.test.tsx).
     *
     * @var array<string, list<string>>
     */
    public const DESK_INPUTS = [
        'code-desk' => ['vat-code'],
        'flight-desk' => ['plan'],
        'office-desk' => ['mail-body', 'cell-b6'],
        'helpdesk-desk' => ['ticket-note', 'term'],
        'soc-desk' => ['incident-note', 'term'],
        'agent-desk' => ['crm-search', 'wrap-note'],
        'analyst-desk' => ['cell-total', 'cell-lookup'],
        'dev-desk' => ['code-line', 'term'],
        'founder-desk' => ['cell-breakeven'],
    ];

    /**
     * What every AI that writes for learners is told (lessons, simulators, questions, translations of them).
     */
    public const AI_RULES = 'Write for a reader at about Grade 6 who may be reading English as a second language: '
        .'sentences of at most 15 words, everyday words, one action per step, and explain a job word the first time you use it '
        .'(for example "ping (a quick test: does it answer?)"). Start from a real person with a problem. ';

    /**
     * SL-2: make an AI draft's steps fit a screen. On a desk, "pick up the work note and put it on the ticket" becomes
     * "type in the work note" (any sensible note is right); any other pick-up becomes a tap on the thing to use.
     *
     * @param  list<array<string, mixed>>  $steps
     * @return list<array<string, mixed>>
     */
    public static function fitScreen(string $scene, array $steps): array
    {
        if ((ScenarioContent::sceneKits()[$scene] ?? 'bench') !== 'desk') {
            return $steps;
        }
        $inputs = self::DESK_INPUTS[$scene] ?? [];

        return array_map(function (array $st) use ($inputs): array {
            if (($st['type'] ?? '') !== 'place') {
                return $st;
            }
            $box = in_array($st['target'] ?? null, $inputs, true) ? $st['target'] : (in_array($st['slot'] ?? null, $inputs, true) ? $st['slot'] : null);
            unset($st['slot']);

            return $box !== null ? ['type' => 'type', 'target' => $box, 'answers' => ['*']] + $st : ['type' => 'tap'] + $st;
        }, $steps);
    }

    /** The words in the longest sentence of a text. */
    public static function longest(string $text): int
    {
        $max = 0;
        foreach (preg_split('/(?<=[.!?])\s+/u', trim($text)) ?: [] as $sentence) {
            $max = max($max, count(array_filter(preg_split('/\s+/u', trim($sentence)) ?: [], fn ($w) => $w !== '')));
        }

        return $max;
    }

    /**
     * What a learner would find hard to read or impossible to do, one line each (empty when it is fine).
     *
     * @param  array<string, mixed>  $scenario  a cleaned scenario
     * @return list<string>
     */
    public static function problems(array $scenario): array
    {
        $kit = ScenarioContent::sceneKits()[(string) ($scenario['scene'] ?? '')] ?? 'bench';
        $out = [];
        foreach ((array) ($scenario['steps'] ?? []) as $st) {
            $id = (string) ($st['id'] ?? '');
            $n = self::longest((string) ($st['prompt'] ?? ''));
            if ($n > self::STEP) {
                $out[] = "Step \"{$id}\": the instruction has a sentence of {$n} words. Keep each sentence to ".self::STEP.' words or fewer, one action per step.';
            }
            $lines = array_merge([(string) ($st['why'] ?? '')], (array) ($st['hints'] ?? []), array_map(fn ($w) => (string) ($w['message'] ?? ''), (array) ($st['wrong'] ?? [])));
            foreach ($lines as $line) {
                $n = self::longest((string) $line);
                if ($n > self::LINE) {
                    $out[] = "Step \"{$id}\": \"".mb_substr((string) $line, 0, 60)."…\" has a sentence of {$n} words. Keep it to ".self::LINE.' or fewer.';
                }
            }
            if (($st['type'] ?? '') === 'place' && $kit !== 'bench') {
                $out[] = "Step \"{$id}\": picking up and putting down only works on the 3D bench. On a screen, use a tap, a typed answer or a choice.";
            }
        }

        return $out;
    }
}
