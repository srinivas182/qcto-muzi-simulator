<?php

declare(strict_types=1);

namespace App\Learning;

use Illuminate\Support\Str;

/**
 * The shape of a simulator scenario, and how an attempt at it is scored.
 *
 * A scenario is played on a ready-made scene (the objects a learner can touch). It is a list of steps:
 *
 *   tap     {target}                   touch the right object (switch off at the wall, put on the strap)
 *   choose  {options[], answer}        decide (what is the most likely fault?)
 *   place   {target, slot}             put an object somewhere (new RAM into slot A1); tap-then-tap, no precise drag
 *
 * Every step also has: prompt, hints[] (each more specific; practice mode only), why (shown in the debrief),
 * outcome (QCTO code), lesson {code, block} (where the debrief sends you), critical (a mistake here fails
 * real-job mode: safety), sets {object: state} (how the scene changes once the step is done) and
 * wrong[] {on, effect, message} (what happens when you do the wrong thing: mistakes have consequences).
 *
 * Branching: a scenario may list `variants` (different causes of the same symptom, each with its own starting
 * scene). Each run picks one at random, so learners diagnose instead of memorising; a step with `only` appears
 * only in those variants.
 *
 * Scoring is done on the server from the learner's events, never trusted from the device. The same rules run
 * on the device (packages/core/src/scenario.ts) so the learner sees the same result offline.
 */
final class ScenarioContent
{
    /** @var array<string, list<string>>|null */
    private static ?array $scenes = null;

    /** @var array<string, string> */
    private static array $kits = [];

    /** @return array<string, string> scene id → kit (bench · desk) */
    public static function sceneKits(): array
    {
        self::scenes();

        return self::$kits;
    }

    /**
     * Ready-made scenes and the objects in them (Sprint 6.1: from the shared scene catalogue in
     * packages/core/src/scenes, copied to resources/scenes.json and kept in step by a test).
     *
     * @return array<string, list<string>>
     */
    public static function scenes(): array
    {
        if (self::$scenes === null) {
            /** @var array<string, array<string, string>> $data */
            $data = json_decode((string) file_get_contents(resource_path('scenes.json')), true, flags: JSON_THROW_ON_ERROR);
            self::$scenes = array_map(fn (array $objects) => array_keys($objects), $data);
            $kits = json_decode((string) @file_get_contents(resource_path('scene-kits.json')), true);
            self::$kits = is_array($kits) ? $kits : [];
        }

        return self::$scenes;
    }

    public const TYPES = ['tap', 'choose', 'place', 'type'];

    public const MAX_ANSWERS = 10;

    /** P2a: an answer of "*" accepts any explanation at least this long (the learner's own words, for the assessor). */
    public const FREE_TEXT_MIN = 15;

    /** P2a: coding workbench languages and modes (Python and C++ follow in P2b/P2c, review in P2a-2). */
    /** P2b-1: Python runs on the learner's device in WebAssembly, like JavaScript. */
    public const WB_LANGUAGES = ['javascript', 'python', 'cpp'];

    /** P2b-2: cells in a notebook job. */
    public const WB_MAX_CELLS = 24;

    public const WB_MODES = ['build', 'fix', 'review'];

    public const WB_MAX_FRESH = 8;

    public const WB_MAX_TESTS = 20;

    /** Conversation kit (Sprint 6.3): the required moments of a customer conversation. Same as TALK_MOMENTS in core. */
    public const MOMENTS = ['greet', 'verify', 'empathise', 'resolve', 'close', 'comply'];

    public const EFFECTS = ['none', 'spark', 'static', 'beep', 'smoke', 'customer'];

    public const MAX_STEPS = 40;

    public const MAX_VARIANTS = 4;

    /**
     * Object states a step (or a mistake) changes: only objects in the scene, states as short lowercase words.
     *
     * @param  array<array-key, mixed>  $sets
     * @param  list<string>  $objects
     * @return array<string, string>
     */
    private static function sceneChanges(array $sets, array $objects): array
    {
        $out = [];
        foreach ($sets as $obj => $state) {
            if (in_array($obj, $objects, true) && preg_match('/^[a-z-]{1,16}$/', (string) $state) === 1) {
                $out[(string) $obj] = (string) $state;
            }
        }

        return $out;
    }

    /** Translatable fields per step. Wrong-move messages are translated as wrong[i]. */
    public const TEXT_FIELDS = ['prompt', 'hints', 'why', 'options', 'wrong', 'line'];

    /**
     * U6-1: where a job came from in the learners' own material ("Workbook 3 · Activity 2.3"), kept with the content so
     * learners and experts see it. Optional; kept for every kind of job.
     *
     * @return array{0: array<string, mixed>, 1: list<string>}
     */
    public static function clean(mixed $content): array
    {
        [$out, $problems] = self::cleanBody($content);
        $src = is_array($content) && is_array($content['source'] ?? null) ? $content['source'] : null;
        $file = $src === null ? '' : mb_substr(trim((string) ($src['file'] ?? '')), 0, 255);
        if ($file !== '' && $out['scene'] !== '') {
            $out['source'] = ['file' => $file, 'where' => mb_substr(trim((string) ($src['where'] ?? '')), 0, 80), 'task' => mb_substr(trim((string) ($src['task'] ?? '')), 0, 120)];
        }

        return [$out, $problems];
    }

    /**
     * Normalise a scenario and list what is wrong with it.
     *
     * @return array{0: array<string, mixed>, 1: list<string>}
     */
    private static function cleanBody(mixed $content): array
    {
        $c = is_array($content) ? $content : [];
        $problems = [];
        $scene = (string) ($c['scene'] ?? '');
        if (! isset(self::scenes()[$scene])) {
            return [['scene' => '', 'pass_mark' => 70, 'job' => null, 'variants' => [], 'steps' => []], ['Choose a scene.']];
        }
        if ((self::sceneKits()[$scene] ?? 'bench') === 'biz') {
            return self::cleanBiz($c, $scene);
        }
        if ((self::sceneKits()[$scene] ?? 'bench') === 'logs') {
            return self::cleanSoc($c, $scene);
        }
        if ((self::sceneKits()[$scene] ?? 'bench') === 'cli') {
            return self::cleanNet($c, $scene);
        }
        if ((self::sceneKits()[$scene] ?? 'bench') === 'build') {
            return self::cleanNetBuild($c, $scene);
        }
        if ((self::sceneKits()[$scene] ?? 'bench') === 'win') {
            return self::cleanWin($c, $scene);
        }
        if ((self::sceneKits()[$scene] ?? 'bench') === 'shift') {
            return self::cleanShift($c, $scene);
        }
        if ((self::sceneKits()[$scene] ?? 'bench') === 'safety') {
            return self::cleanSafety($c, $scene);
        }
        if ((self::sceneKits()[$scene] ?? 'bench') === 'code') {
            return self::cleanWorkbench($c, $scene);
        }
        if ((self::sceneKits()[$scene] ?? 'bench') === 'git') {
            return self::cleanGit($c, $scene);
        }
        $objects = self::scenes()[$scene];
        $talk = (self::sceneKits()[$scene] ?? 'bench') === 'talk';
        $s = fn (array $a, string $k, int $max) => mb_substr(trim((string) ($a[$k] ?? '')), 0, $max);
        $variants = [];
        foreach (array_slice(is_array($c['variants'] ?? null) ? array_values($c['variants']) : [], 0, self::MAX_VARIANTS) as $i => $v) {
            if (! is_array($v) || preg_match('/^[a-z0-9]{2,12}$/', (string) ($v['id'] ?? '')) !== 1 || isset($variants[$v['id']])) {
                $problems[] = 'Cause '.($i + 1).' needs a short id (letters and numbers).';

                continue;
            }
            $start = [];
            foreach ((array) ($v['start'] ?? []) as $obj => $state) {
                if (in_array($obj, $objects, true) && preg_match('/^[a-z-]{1,16}$/', (string) $state) === 1) {
                    $start[$obj] = (string) $state;
                }
            }
            $variants[$v['id']] = ['id' => (string) $v['id'], 'label' => $s($v, 'label', 80), 'start' => $start];
        }
        $variants = array_values($variants);
        $variantIds = array_column($variants, 'id');
        count($variants) === 1 && $problems[] = 'Add a second cause, or remove the only one: one cause is the same as none.';
        $steps = [];
        foreach (array_slice(is_array($c['steps'] ?? null) ? array_values($c['steps']) : [], 0, self::MAX_STEPS) as $i => $st) {
            $n = $i + 1;
            if (! is_array($st) || ! in_array($st['type'] ?? null, self::TYPES, true)) {
                $problems[] = "Step {$n} has an unknown type.";

                continue;
            }
            $step = [
                'id' => preg_match('/^[a-z0-9]{4,12}$/', (string) ($st['id'] ?? '')) === 1 ? (string) $st['id'] : Str::lower(Str::random(8)),
                'type' => $st['type'], 'prompt' => $s($st, 'prompt', 300),
                'hints' => array_values(array_filter(array_map(fn ($h) => mb_substr(trim((string) $h), 0, 200), array_slice((array) ($st['hints'] ?? []), 0, 3)), fn ($h) => $h !== '')),
                'why' => $s($st, 'why', 400), 'outcome' => ($st['outcome'] ?? null) ? mb_substr((string) $st['outcome'], 0, 20) : null,
                'lesson' => is_array($st['lesson'] ?? null) && ($st['lesson']['code'] ?? '') !== '' ? ['code' => mb_substr((string) $st['lesson']['code'], 0, 20), 'block' => ($st['lesson']['block'] ?? null) ? (string) $st['lesson']['block'] : null] : null,
                'critical' => (bool) ($st['critical'] ?? false),
                'only' => array_values(array_intersect(array_map('strval', (array) ($st['only'] ?? [])), $variantIds)),
                'sets' => [],
                'wrong' => [],
            ];
            $step['prompt'] === '' && $problems[] = "Step {$n}: write the instruction.";
            if ($talk && $st['type'] !== 'choose') {
                $problems[] = "Step {$n}: a conversation is made of replies (choice steps).";

                continue;
            }
            if ($st['type'] === 'choose') {
                if ($talk) {
                    $step['line'] = $s($st, 'line', 400);
                    $step['moment'] = in_array($st['moment'] ?? null, self::MOMENTS, true) ? (string) $st['moment'] : null;
                }
                $step['options'] = array_values(array_filter(array_map(fn ($o) => mb_substr(trim((string) $o), 0, 160), array_slice((array) ($st['options'] ?? []), 0, 5)), fn ($o) => $o !== ''));
                $step['answer'] = (int) ($st['answer'] ?? 0);
                (count($step['options']) < 2 || $step['answer'] < 0 || $step['answer'] >= count($step['options'])) && $problems[] = "Step {$n}: give at least two choices and mark the right one.";
            } else {
                $step['target'] = (string) ($st['target'] ?? '');
                in_array($step['target'], $objects, true) || $problems[] = "Step {$n}: choose the object to ".($st['type'] === 'tap' ? 'touch' : ($st['type'] === 'type' ? 'type into' : 'move')).'.';
                if ($st['type'] === 'type') {
                    // Accepted answers, compared without case or extra spaces (never translated: what you type is the same in any language).
                    $step['answers'] = array_values(array_unique(array_filter(array_map(fn ($a) => mb_substr(trim((string) $a), 0, 120), array_slice((array) ($st['answers'] ?? []), 0, self::MAX_ANSWERS)), fn ($a) => $a !== '')));
                    $step['answers'] === [] && $problems[] = "Step {$n}: give at least one accepted answer.";
                    (self::sceneKits()[$scene] ?? 'bench') === 'desk' || $problems[] = "Step {$n}: typing steps are for desktop scenes.";
                }
                if ($st['type'] === 'place') {
                    $step['slot'] = (string) ($st['slot'] ?? '');
                    in_array($step['slot'], $objects, true) && $step['slot'] !== $step['target'] || $problems[] = "Step {$n}: choose where it goes.";
                }
            }
            $step['sets'] = self::sceneChanges((array) ($st['sets'] ?? []), $objects);
            foreach (array_slice((array) ($st['wrong'] ?? []), 0, 6) as $w) {
                $on = (string) ($w['on'] ?? '*');
                if ($on === '*' || in_array($on, $objects, true) || preg_match('/^option:\d$/', $on) === 1) {
                    $wrong = ['on' => $on, 'effect' => in_array($w['effect'] ?? 'none', self::EFFECTS, true) ? (string) $w['effect'] : 'none', 'message' => $s((array) $w, 'message', 300)];
                    // What the mistake leaves behind in the scene (W1.4), checked like a step's own changes.
                    $marks = self::sceneChanges((array) ($w['sets'] ?? []), $objects);
                    $marks === [] || $wrong['sets'] = $marks;
                    $step['wrong'][] = $wrong;
                }
            }
            $steps[] = $step;
        }
        $steps === [] && $problems[] = 'Add at least one step.';
        foreach ($variantIds as $vid) {
            self::stepsFor(['steps' => $steps], $vid) === [] && $problems[] = "The cause \"{$vid}\" has no steps.";
        }
        $job = is_array($c['job'] ?? null) ? ['minutes' => max(1, min(60, (int) ($c['job']['minutes'] ?? 15))), 'customer' => $s($c['job'], 'customer', 300)] : null;

        $out = ['scene' => $scene, 'pass_mark' => max(0, min(100, (int) ($c['pass_mark'] ?? 70))), 'job' => $job, 'variants' => $variants, 'steps' => $steps];
        // The customer's voice in a conversation (W2.3): a woman's or a man's.
        in_array($c['voice'] ?? null, ['female', 'male'], true) && $out['voice'] = (string) $c['voice'];

        return [$out, $problems];
    }

    /**
     * P2a coding workbench: one job, one file, checks (visible and hidden), a hint ladder and a reference solution.
     * Its steps are built here, so it is scored like every other simulator: "code" reports pass when every check
     * passes, and in a fix job the learner then says in their own words why it broke.
     *
     * @param  array<string, mixed>  $c
     * @return array{0: array<string, mixed>, 1: list<string>}
     */
    private static function cleanWorkbench(array $c, string $scene): array
    {
        $w = is_array($c['workbench'] ?? null) ? $c['workbench'] : [];
        $problems = [];
        $s = fn (array $a, string $k, int $max) => mb_substr(trim((string) ($a[$k] ?? '')), 0, $max);
        $code = fn (string $k) => mb_substr(str_replace("\r", '', (string) ($w[$k] ?? '')), 0, 8000);
        $ticket = is_array($w['ticket'] ?? null) && trim((string) ($w['ticket']['text'] ?? '')) !== ''
            ? ['from' => $s($w['ticket'], 'from', 60), 'role' => $s($w['ticket'], 'role', 80), 'text' => $s($w['ticket'], 'text', 500)] : null;
        $task = is_array($w['task'] ?? null) ? $w['task'] : [];
        $language = in_array($w['language'] ?? null, self::WB_LANGUAGES, true) ? (string) $w['language'] : 'javascript';
        $wb = [
            'language' => $language,
            'mode' => in_array($w['mode'] ?? null, self::WB_MODES, true) ? (string) $w['mode'] : 'build',
            'task' => ['title' => $s($task, 'title', 160), 'detail' => $s($task, 'detail', 400), 'lines' => $s($task, 'lines', 40)],
            'ticket' => $ticket,
            'requirements' => array_values(array_filter(array_map(fn ($r) => mb_substr(trim((string) $r), 0, 200), array_slice((array) ($w['requirements'] ?? []), 0, 8)), fn ($r) => $r !== '')),
            'example' => $s($w, 'example', 400),
            'topic' => $s($w, 'topic', 160),
            'file' => preg_match('/^[\w.\-\/]{1,40}$/', (string) ($w['file'] ?? '')) === 1 ? (string) $w['file'] : ['python' => 'main.py', 'cpp' => 'main.cpp'][$language] ?? 'main.js',
            'starter' => $code('starter'),
            'solution' => $code('solution'),
            'tests' => self::wbTests($w['tests'] ?? []),
            'hidden' => self::wbTests($w['hidden'] ?? []),
            'hints' => array_values(array_filter(array_map(fn ($h) => mb_substr(trim((string) $h), 0, 300), array_slice((array) ($w['hints'] ?? []), 0, 3)), fn ($h) => $h !== '')),
            'review' => null,
            'preview' => null,
            'fresh' => [],
        ];
        // P2b-2: a notebook job. Its code cells joined in order are the starting code and the solution, so every
        // check and proof treats the notebook as one program; cell solutions never reach a learner.
        if (is_array($w['notebook']['cells'] ?? null)) {
            $cells = [];
            foreach (array_slice(array_values($w['notebook']['cells']), 0, self::WB_MAX_CELLS) as $cell) {
                if (! is_array($cell)) {
                    continue;
                }
                $text = fn (string $k) => mb_substr(str_replace("\r", '', (string) ($cell[$k] ?? '')), 0, 4000);
                if (($cell['kind'] ?? '') === 'text' && trim($text('text')) !== '') {
                    $cells[] = ['kind' => 'text', 'text' => trim($text('text'))];
                } elseif (($cell['kind'] ?? '') === 'code') {
                    $edit = ($cell['edit'] ?? false) === true;
                    $cells[] = ['kind' => 'code', 'source' => $text('source'), 'edit' => $edit] + ($edit ? ['solution' => $text('solution')] : []);
                }
            }
            $code = array_values(array_filter($cells, fn ($c) => $c['kind'] === 'code'));
            $wb['notebook'] = ['cells' => $cells];
            $wb['language'] = 'python';
            $wb['starter'] = implode("\n\n", array_map(fn ($c) => $c['source'], $code));
            $wb['solution'] = implode("\n\n", array_map(fn ($c) => $c['edit'] ? $c['solution'] : $c['source'], $code));
            array_filter($code, fn ($c) => $c['edit']) === [] && $problems[] = 'Give the learner at least one cell to write or fix.';
            array_filter($code, fn ($c) => $c['edit'] && trim($c['solution']) === '') !== [] && $problems[] = 'Every cell the learner writes needs its reference solution.';
            $wb['mode'] === 'review' && $problems[] = 'A notebook job is a build or fix job.';
        }
        // P2a-2: more sets of checks from new data (made and proved by the checking engine).
        foreach (array_slice(is_array($w['fresh'] ?? null) ? array_values($w['fresh']) : [], 0, self::WB_MAX_FRESH) as $set) {
            $clean = self::wbTests($set);
            if ($clean !== []) {
                $wb['fresh'][] = $clean;
            }
        }
        $p = is_array($w['preview'] ?? null) ? $w['preview'] : null;
        if ($p !== null && in_array($p['kind'] ?? null, ['receipt', 'board'], true) && trim((string) ($p['call'] ?? '')) !== '') {
            $wb['preview'] = ['kind' => (string) $p['kind'], 'title' => $s($p, 'title', 80), 'call' => $s($p, 'call', 400),
                'lines' => array_values(array_map(fn ($l) => ['label' => $s((array) $l, 'label', 60), 'value' => $s((array) $l, 'value', 30)], array_slice(is_array($p['lines'] ?? null) ? $p['lines'] : [], 0, 12)))];
        }
        $answers = [];
        if ($wb['mode'] === 'review') {
            $r = is_array($w['review'] ?? null) ? $w['review'] : [];
            $pr = is_array($r['predict'] ?? null) ? $r['predict'] : [];
            $options = array_values(array_map(fn ($o) => mb_substr(trim((string) $o), 0, 80), array_slice(is_array($pr['options'] ?? null) ? $pr['options'] : [], 0, 5)));
            $wb['review'] = ['title' => $s($r, 'title', 160), 'author' => $s($r, 'author', 60), 'branch' => $s($r, 'branch', 60), 'description' => $s($r, 'description', 600),
                'before' => mb_substr(str_replace("\r", '', (string) ($r['before'] ?? '')), 0, 8000),
                'predict' => ['question' => $s($pr, 'question', 200), 'call' => $s($pr, 'call', 400), 'options' => $options]];
            // P2a-3: the answers live in the steps once cleaned; a form that sends the job back without them keeps them.
            $prior = [];
            foreach ((array) ($c['steps'] ?? []) as $st) {
                is_array($st) && isset($st['id'], $st['answers'][0]) && $prior[(string) $st['id']] = (string) $st['answers'][0];
            }
            $answer = (int) ($pr['answer'] ?? $prior['wbpredict'] ?? -1);
            $issues = $r['issues'] ?? (isset($prior['wblines']) && $prior['wblines'] !== '' ? explode(',', $prior['wblines']) : []);
            $lines = array_values(array_unique(array_filter(array_map('intval', (array) $issues), fn ($n) => $n >= 1)));
            sort($lines);
            $decision = $r['decision'] ?? $prior['wbdecide'] ?? null;
            $decision = in_array($decision, ['approve', 'request'], true) ? (string) $decision : 'request';
            $answers = ['predict' => (string) $answer, 'lines' => implode(',', $lines), 'decision' => $decision];
            ($answer < 0 || $answer >= count($options) || count($options) < 2) && $problems[] = 'Give the prediction question two or more options and mark the right one.';
            $decision === 'request' && $lines === [] && $problems[] = 'Mark the lines with problems the learner should find.';
            trim($wb['review']['before']) === '' && $problems[] = 'Add the code as it was before the pull request.';
        }
        $wb['task']['title'] === '' && $problems[] = 'Write the task in one sentence.';
        $wb['tests'] === [] && $problems[] = 'Add at least one check the learner can see.';
        trim($wb['solution']) === '' && $problems[] = 'Add the reference solution (never shown to learners).';
        $wb['mode'] !== 'build' && trim($wb['starter']) === trim($wb['solution']) && $problems[] = 'In a fix or review job, the starting code must contain the bug.';
        $outcome = ($c['outcome'] ?? null) ? mb_substr((string) $c['outcome'], 0, 20) : null;
        $step = fn (string $id, string $target, string $prompt, array $answers, array $hints) => ['id' => $id, 'type' => 'type', 'prompt' => $prompt, 'hints' => $hints,
            'why' => '', 'outcome' => $outcome, 'lesson' => null, 'critical' => false, 'only' => [], 'sets' => [], 'wrong' => [], 'target' => $target, 'answers' => $answers];
        $question = is_array($wb['review']) ? $wb['review']['predict']['question'] : '';
        $steps = $wb['mode'] === 'review'
            // Review: predict before running, mark the faulty lines, decide, then say why (for the assessor).
            ? [$step('wbpredict', 'predict', $question !== '' ? $question : 'Predict the output.', [$answers['predict']], []),
                $step('wblines', 'lines', 'Mark the lines with problems.', [$answers['lines']], $wb['hints']),
                $step('wbdecide', 'decision', 'Approve, or request changes?', [$answers['decision']], [])]
            : [$step('wbcode', 'code', $wb['task']['title'] ?: 'Make every check pass.', ['pass'], $wb['hints'])];
        if ($wb['mode'] !== 'build') {
            $steps[] = $step('wbwhy', 'why', $wb['mode'] === 'review' ? 'Your review comment: what must change, and why?' : 'In one sentence: why did it break?', ['*'], []);
        }
        $job = is_array($c['job'] ?? null) ? ['minutes' => max(1, min(120, (int) ($c['job']['minutes'] ?? 15))), 'customer' => $s($c['job'], 'customer', 300)] : null;

        return [['scene' => $scene, 'pass_mark' => max(0, min(100, (int) ($c['pass_mark'] ?? 70))), 'job' => $job, 'variants' => [], 'steps' => $steps, 'workbench' => $wb] + ($outcome ? ['outcome' => $outcome] : []), $problems];
    }

    /** P2b-3: the goals a Git job can set; each is checked on the repository's end state. */
    public const GIT_GOALS = ['committed', 'clean', 'branch', 'no-branch', 'on', 'merged', 'pushed', 'pr', 'no-markers', 'remote-has'];

    /** P4-2: what each business step asks (the same words as web/src/sim/biz/practice.ts). */
    public const BIZ_STEPS = [
        'fixed' => ['fix', 'What are the total fixed costs per month? (rands)', ['Add up every cost that stays the same each month, however much you sell.']],
        'contribution' => ['con', 'How much does each sale contribute? (price minus the cost of that sale, in rands)', ['Contribution = selling price − cost of one sale.']],
        'breakeven' => ['brk', 'How many sales a month to break even? (round up)', ['Break-even = fixed costs ÷ contribution per sale. Round up: half a sale is not enough.']],
        'worst' => ['wst', 'Worst case: profit per month if sales are only 70% of what the owner expects? (rands)', ['Worst-case sales = 70% of expected sales (round down). Profit = sales × contribution − fixed costs.']],
        'capital' => ['cap', 'How much start-up capital is needed? (rands)', ['Add up everything the owner must buy before the first sale.']],
        'decision' => ['dec', 'Your advice to the owner?', ['Viable when even the worst case makes a profit; with changes when only the expected sales do.']],
    ];

    /**
     * P4-2: a business numbers job. Each case is a seed the business engine turns into a township business; its
     * answers were worked out by the engine and are proven in CI (biz-cases.test.ts). A case is a variant with
     * seven steps (fixed costs, contribution, break-even, worst case, capital, advice, note).
     *
     * @param  array<string, mixed>  $c
     * @return array{0: array<string, mixed>, 1: list<string>}
     */
    private static function cleanBiz(array $c, string $scene): array
    {
        $j = is_array($c['biz'] ?? null) ? $c['biz'] : [];
        $problems = [];
        $s = fn (array $a, string $k, int $max) => mb_substr(trim((string) ($a[$k] ?? '')), 0, $max);
        $task = is_array($j['task'] ?? null) ? $j['task'] : [];
        $outcome = ($c['outcome'] ?? null) ? mb_substr((string) $c['outcome'], 0, 20) : null;
        $cases = [];
        $steps = [];
        foreach (array_slice(is_array($j['cases'] ?? null) ? array_values($j['cases']) : [], 0, 8) as $i => $case) {
            $a = is_array($case['answers'] ?? null) ? $case['answers'] : [];
            if (! is_array($case) || ! is_int($case['seed'] ?? null) || array_filter(array_keys(self::BIZ_STEPS), fn ($k) => trim((string) ($a[$k] ?? '')) === '') !== []) {
                $problems[] = 'Case '.($i + 1).' needs a seed and the answers the business engine worked out.';

                continue;
            }
            $id = 'c'.($i + 1);
            $cases[] = ['id' => $id, 'seed' => (int) $case['seed'], 'answers' => array_map(fn ($v) => mb_substr((string) $v, 0, 120), array_intersect_key($a, self::BIZ_STEPS))];
            $step = fn (string $sid, string $target, string $prompt, string $answer, array $hints) => ['id' => $id.$sid, 'type' => 'type', 'prompt' => $prompt, 'hints' => $hints, 'why' => '',
                'outcome' => $outcome, 'lesson' => null, 'critical' => false, 'only' => [$id], 'sets' => [], 'wrong' => [], 'target' => $target, 'answers' => [$answer]];
            foreach (self::BIZ_STEPS as $target => [$sid, $prompt, $hints]) {
                $steps[] = $step($sid, $target, $prompt, (string) $a[$target], $hints);
            }
            $steps[] = $step('why', 'why', 'Your note to the owner: what the numbers say, and what you advise.', '*', []);
        }
        $biz = ['task' => ['title' => $s($task, 'title', 240), 'detail' => $s($task, 'detail', 400)], 'cases' => $cases];
        $biz['task']['title'] === '' && $problems[] = 'Write the task in one sentence.';
        $cases === [] && $problems[] = 'Add at least one case (the seed of a business).';
        $job = is_array($c['job'] ?? null) ? ['minutes' => max(1, min(120, (int) ($c['job']['minutes'] ?? 15))), 'customer' => $s($c['job'], 'customer', 300)] : null;
        $variants = array_map(fn (array $k) => ['id' => $k['id'], 'label' => 'seed '.$k['seed'], 'start' => []], $cases);

        return [['scene' => $scene, 'pass_mark' => max(0, min(100, (int) ($c['pass_mark'] ?? 70))), 'job' => $job, 'variants' => $variants, 'steps' => $steps, 'biz' => $biz] + ($outcome ? ['outcome' => $outcome] : []), $problems];
    }

    /** U2-4a: the faults the network engine makes (web/src/sim/net/engine.ts). */
    public const NET_FAULTS = ['cable', 'apipa', 'gateway', 'dns', 'clash', 'wifi'];

    /** U2-4a: the steps of a network case: the same words as NET_STEPS in web/src/sim/net/practice.ts. */
    private const NET_STEPS = [
        'fault' => ['Find out what is wrong with the connection. What is the fault?', ['Start with ipconfig /all: is there a cable, an address, a gateway and a DNS server?', 'Then ping step by step: the gateway, the file server by IP, then by name.']],
        'evidence' => ['Which command showed you the fault?', ['Think back: which output first looked wrong?']],
        'fix' => ['Fix it at the PC.', ['Most fixes are one command: ipconfig /renew, netsh interface ip set address … dhcp, netsh interface ip set dns …, or netsh wlan connect.']],
        'test' => ['Prove it works: ping the file server by name and a website by name.', ['A name that answers proves DNS, the gateway and the cable all at once.']],
        'note' => ['Close the ticket: what was wrong, what you did, and how you checked it (for the user, in plain words).', []],
    ];

    /**
     * U2-4a: a network troubleshooting job at the command prompt. Each case is a fault and a seed the network engine
     * turns into an office and a PC; its answers (the fault and the commands that show it) were worked out by the
     * engine and are proven in CI (net-cases.test.ts). The fix and the proof are checked by the engine on the device
     * ("fixed", "ok"); the note is the learner's own words.
     *
     * @param  array<string, mixed>  $c
     * @return array{0: array<string, mixed>, 1: list<string>}
     */
    private static function cleanNet(array $c, string $scene): array
    {
        $j = is_array($c['net'] ?? null) ? $c['net'] : [];
        $problems = [];
        $ticket = is_array($j['ticket'] ?? null) && trim((string) ($j['ticket']['text'] ?? '')) !== '' ? ['text' => mb_substr(trim((string) $j['ticket']['text']), 0, 500)] : null;
        $outcome = ($c['outcome'] ?? null) ? mb_substr((string) $c['outcome'], 0, 20) : null;
        $cases = [];
        $steps = [];
        foreach (array_slice(is_array($j['cases'] ?? null) ? array_values($j['cases']) : [], 0, 12) as $i => $case) {
            $a = is_array($case['answers'] ?? null) ? $case['answers'] : [];
            $evidence = array_values(array_filter(array_map(fn ($e) => mb_substr(trim((string) $e), 0, 20), (array) ($a['evidence'] ?? [])), fn ($e) => $e !== ''));
            if (! is_array($case) || ! in_array($case['fault'] ?? null, self::NET_FAULTS, true) || ! is_int($case['seed'] ?? null) || trim((string) ($a['fault'] ?? '')) === '' || $evidence === []) {
                $problems[] = 'Case '.($i + 1).' needs a fault, a seed and the answers the network engine worked out.';

                continue;
            }
            $id = 'c'.($i + 1);
            $cases[] = ['id' => $id, 'fault' => (string) $case['fault'], 'seed' => (int) $case['seed'], 'answers' => ['fault' => mb_substr((string) $a['fault'], 0, 120), 'evidence' => $evidence]];
            $answers = ['fault' => [(string) $a['fault']], 'evidence' => $evidence, 'fix' => ['fixed'], 'test' => ['ok'], 'note' => ['*']];
            foreach (self::NET_STEPS as $sid => [$prompt, $hints]) {
                $steps[] = ['id' => $id.$sid, 'type' => 'type', 'prompt' => $prompt, 'hints' => $hints, 'why' => '', 'outcome' => $outcome, 'lesson' => null, 'critical' => false,
                    'only' => [$id], 'sets' => [], 'wrong' => [], 'target' => $sid, 'answers' => $answers[$sid]];
            }
        }
        $cases === [] && $problems[] = 'Add at least one case (a fault and its seed).';
        $job = is_array($c['job'] ?? null) ? ['minutes' => max(1, min(120, (int) ($c['job']['minutes'] ?? 15))), 'customer' => mb_substr(trim((string) ($c['job']['customer'] ?? '')), 0, 300)] : null;
        $variants = array_map(fn (array $k) => ['id' => $k['id'], 'label' => $k['fault'], 'start' => []], $cases);

        return [['scene' => $scene, 'pass_mark' => max(0, min(100, (int) ($c['pass_mark'] ?? 70))), 'job' => $job, 'variants' => $variants, 'steps' => $steps, 'net' => ['ticket' => $ticket, 'cases' => $cases]] + ($outcome ? ['outcome' => $outcome] : []), $problems];
    }

    /** U2-4b: the faults the network builder engine puts in a "fix" job (web/src/sim/netbuild/engine.ts). */
    public const NETBUILD_FAULTS = ['uplink', 'dhcp-off', 'printer-in-pool', 'loop', 'guest-open', 'wrong-gateway'];

    /** U2-4b: the same words as NETBUILD_STEPS in web/src/sim/netbuild/practice.ts. */
    private const NETBUILD_STEPS = [
        'connect' => ['Cable the office: every device to a switch, the switches to the router.', ['Tap a device, then "Cable from here", then the device to plug it into.', 'Laptops and phones use the Wi-Fi: cable the access point instead.']],
        'address' => ['Give everyone an address: switch on DHCP, give the printer and server fixed addresses outside the DHCP range, and put the laptops on the right Wi-Fi.', ['Tap the router to switch DHCP on. Its range is .100 to .199, so a fixed address like .20 is outside it.', 'The gateway for a fixed address is the router.', 'Keep guests apart: tick "Keep guests away from the office" on the access point.']],
        'fault' => ['Something is wrong in this network. What is the fault?', ['Read the list of what the office needs: which ones fail?', 'Tap each device: check its cables and its address.']],
        'fix' => ['Fix it.', ['Change one thing at a time and watch the list of needs.']],
        'test' => ['Test it: from a PC, ping the internet and the office (the file server or printer).', ['Tap a PC, then the ping buttons.']],
        'note' => ['Write the handover note: what you set up or fixed, and the addresses the office must keep.', []],
    ];

    /**
     * U2-4b: build an office network, or fix one someone else built. Each case is a kind (build or fix), a level, a
     * seed and (fix) the fault; the builder engine makes the office from them and checks the learner's network on
     * the device ("wired", "ok", "fixed"). A fix case's answer (the fault) is proven in CI (netbuild-cases.test.ts).
     *
     * @param  array<string, mixed>  $c
     * @return array{0: array<string, mixed>, 1: list<string>}
     */
    private static function cleanNetBuild(array $c, string $scene): array
    {
        $j = is_array($c['netbuild'] ?? null) ? $c['netbuild'] : [];
        $problems = [];
        $ticket = is_array($j['ticket'] ?? null) && trim((string) ($j['ticket']['text'] ?? '')) !== '' ? ['text' => mb_substr(trim((string) $j['ticket']['text']), 0, 500)] : null;
        $outcome = ($c['outcome'] ?? null) ? mb_substr((string) $c['outcome'], 0, 20) : null;
        $cases = [];
        $steps = [];
        foreach (array_slice(is_array($j['cases'] ?? null) ? array_values($j['cases']) : [], 0, 12) as $i => $case) {
            $kind = is_array($case) ? ($case['kind'] ?? null) : null;
            $fault = is_array($case) ? ($case['fault'] ?? null) : null;
            $answer = is_array($case) ? trim((string) ($case['answers']['fault'] ?? '')) : '';
            if (! in_array($kind, ['build', 'fix'], true) || ! in_array($case['level'] ?? null, [1, 2, 3, 4], true) || ! is_int($case['seed'] ?? null)
                || ($kind === 'fix' && (! in_array($fault, self::NETBUILD_FAULTS, true) || $answer === ''))) {
                $problems[] = 'Case '.($i + 1).' needs a kind (build or fix), a level, a seed and, to fix, the fault and the answer the engine worked out.';

                continue;
            }
            $id = 'c'.($i + 1);
            $cases[] = ['id' => $id, 'kind' => $kind, 'level' => (int) $case['level'], 'seed' => (int) $case['seed'], 'fault' => $kind === 'fix' ? $fault : null]
                + ($kind === 'fix' ? ['answers' => ['fault' => mb_substr($answer, 0, 120)]] : []);
            $plan = $kind === 'build' ? ['connect' => ['wired'], 'address' => ['ok'], 'test' => ['ok'], 'note' => ['*']] : ['fault' => [$answer], 'fix' => ['fixed'], 'test' => ['ok'], 'note' => ['*']];
            foreach ($plan as $sid => $answers) {
                [$prompt, $hints] = self::NETBUILD_STEPS[$sid];
                $steps[] = ['id' => $id.$sid, 'type' => 'type', 'prompt' => $prompt, 'hints' => $hints, 'why' => '', 'outcome' => $outcome, 'lesson' => null, 'critical' => false,
                    'only' => [$id], 'sets' => [], 'wrong' => [], 'target' => $sid, 'answers' => $answers];
            }
        }
        $cases === [] && $problems[] = 'Add at least one case (build or fix, a level and a seed).';
        $job = is_array($c['job'] ?? null) ? ['minutes' => max(1, min(120, (int) ($c['job']['minutes'] ?? 15))), 'customer' => mb_substr(trim((string) ($c['job']['customer'] ?? '')), 0, 300)] : null;
        $variants = array_map(fn (array $k) => ['id' => $k['id'], 'label' => $k['kind'].($k['fault'] ? ':'.$k['fault'] : ''), 'start' => []], $cases);

        return [['scene' => $scene, 'pass_mark' => max(0, min(100, (int) ($c['pass_mark'] ?? 70))), 'job' => $job, 'variants' => $variants, 'steps' => $steps, 'netbuild' => ['ticket' => $ticket, 'cases' => $cases]] + ($outcome ? ['outcome' => $outcome] : []), $problems];
    }

    /** U2-4c: the faults the Windows engine makes (web/src/sim/win/engine.ts). */
    public const WIN_FAULTS = ['driver', 'spooler', 'disk', 'startup', 'malware', 'service'];

    /** U2-4c: the tools a Windows case's evidence may name (WIN_TOOLS in the engine). */
    public const WIN_TOOLS = ['Device Manager', 'Services', 'Task Manager', 'Storage', 'Event Viewer', 'Windows Security'];

    /** U2-4c: the same words as WIN_STEPS in web/src/sim/win/practice.ts. */
    private const WIN_STEPS = [
        'fault' => ['Find out what is wrong with this PC. What is the fault?', ['Listen to the ticket, then look: Event Viewer shows errors; Device Manager, Services and Task Manager show the rest.']],
        'evidence' => ['Which tool showed you the fault?', ['Which window first showed something wrong?']],
        'fix' => ['Fix it, safely.', ["Change only what is broken. Never end Windows system processes, switch off the antivirus or delete the user's files."]],
        'verify' => ['Check that it works for the user.', ['Use the check button: it tests what the user needed.']],
        'note' => ['Close the ticket: what was wrong, what you did, and how you checked it (in plain words for the user).', []],
    ];

    /**
     * U2-4c: fix a user's Windows PC. Each case is a fault and a seed the Windows engine turns into a PC; its answers
     * (the fault and the tools that show it) are proven in CI (win-cases.test.ts). The fix is a critical step: a
     * dangerous move (ending a system process, deleting the user's files, switching off the antivirus) fails a real job.
     *
     * @param  array<string, mixed>  $c
     * @return array{0: array<string, mixed>, 1: list<string>}
     */
    private static function cleanWin(array $c, string $scene): array
    {
        $j = is_array($c['win'] ?? null) ? $c['win'] : [];
        $problems = [];
        $ticket = is_array($j['ticket'] ?? null) && trim((string) ($j['ticket']['text'] ?? '')) !== '' ? ['text' => mb_substr(trim((string) $j['ticket']['text']), 0, 500)] : null;
        $outcome = ($c['outcome'] ?? null) ? mb_substr((string) $c['outcome'], 0, 20) : null;
        $cases = [];
        $steps = [];
        foreach (array_slice(is_array($j['cases'] ?? null) ? array_values($j['cases']) : [], 0, 12) as $i => $case) {
            $a = is_array($case) && is_array($case['answers'] ?? null) ? $case['answers'] : [];
            $evidence = array_values(array_filter((array) ($a['evidence'] ?? []), fn ($e) => in_array($e, self::WIN_TOOLS, true)));
            if (! is_array($case) || ! in_array($case['fault'] ?? null, self::WIN_FAULTS, true) || ! is_int($case['seed'] ?? null) || trim((string) ($a['fault'] ?? '')) === '' || $evidence === []) {
                $problems[] = 'Case '.($i + 1).' needs a fault, a seed and the answers the Windows engine worked out.';

                continue;
            }
            $id = 'c'.($i + 1);
            $cases[] = ['id' => $id, 'fault' => (string) $case['fault'], 'seed' => (int) $case['seed'], 'answers' => ['fault' => mb_substr((string) $a['fault'], 0, 120), 'evidence' => $evidence]];
            $answers = ['fault' => [(string) $a['fault']], 'evidence' => $evidence, 'fix' => ['fixed'], 'verify' => ['ok'], 'note' => ['*']];
            foreach (self::WIN_STEPS as $sid => [$prompt, $hints]) {
                $steps[] = ['id' => $id.$sid, 'type' => 'type', 'prompt' => $prompt, 'hints' => $hints, 'why' => '', 'outcome' => $outcome, 'lesson' => null, 'critical' => $sid === 'fix',
                    'only' => [$id], 'sets' => [], 'wrong' => [], 'target' => $sid, 'answers' => $answers[$sid]];
            }
        }
        $cases === [] && $problems[] = 'Add at least one case (a fault and its seed).';
        $job = is_array($c['job'] ?? null) ? ['minutes' => max(1, min(120, (int) ($c['job']['minutes'] ?? 15))), 'customer' => mb_substr(trim((string) ($c['job']['customer'] ?? '')), 0, 300)] : null;
        $variants = array_map(fn (array $k) => ['id' => $k['id'], 'label' => $k['fault'], 'start' => []], $cases);

        return [['scene' => $scene, 'pass_mark' => max(0, min(100, (int) ($c['pass_mark'] ?? 70))), 'job' => $job, 'variants' => $variants, 'steps' => $steps, 'win' => ['ticket' => $ticket, 'cases' => $cases]] + ($outcome ? ['outcome' => $outcome] : []), $problems];
    }

    /** U2-4e: the same words as SAFETY_STEPS in web/src/sim/safety/practice.ts. */
    private const SAFETY_STEPS = [
        'spot' => ['Walk the workshop: tap every hazard you see.', ['Look for electricity, heat, liquids, batteries, blocked routes and things that can fall.', 'Some things are fine: a sealed first-aid kit, a labelled e-waste bin, a mat that is earthed.']],
        'act' => ['Make each hazard safe: choose the right action.', ["Remove the danger at its source, and report what you can't fix yourself."]],
        'maint' => ['Do the maintenance job: tap the steps in the right order.', ['Power off and unplug always comes first. Test always comes last.']],
        'log' => ['Write the maintenance and safety log: what you found, what you did, and what still needs someone else.', []],
    ];

    /**
     * U2-4e: a workshop safety walk and preventive maintenance job. Each case is a level and a seed the safety engine
     * turns into a workshop; the engine checks each step on the device ("found", "safe", "done"). Making a hazard
     * safe is a critical step: a dangerous choice fails a real job. CI proves every workshop (safety-cases.test.ts).
     *
     * @param  array<string, mixed>  $c
     * @return array{0: array<string, mixed>, 1: list<string>}
     */
    private static function cleanSafety(array $c, string $scene): array
    {
        $j = is_array($c['safety'] ?? null) ? $c['safety'] : [];
        $problems = [];
        $ticket = is_array($j['ticket'] ?? null) && trim((string) ($j['ticket']['text'] ?? '')) !== '' ? ['text' => mb_substr(trim((string) $j['ticket']['text']), 0, 500)] : null;
        $outcome = ($c['outcome'] ?? null) ? mb_substr((string) $c['outcome'], 0, 20) : null;
        $cases = [];
        $steps = [];
        foreach (array_slice(is_array($j['cases'] ?? null) ? array_values($j['cases']) : [], 0, 12) as $i => $case) {
            if (! is_array($case) || ! in_array($case['level'] ?? null, [1, 2, 3, 4], true) || ! is_int($case['seed'] ?? null)) {
                $problems[] = 'Case '.($i + 1).' needs a level (1 to 4) and a seed.';

                continue;
            }
            $id = 'c'.($i + 1);
            $cases[] = ['id' => $id, 'level' => (int) $case['level'], 'seed' => (int) $case['seed']];
            foreach (['spot' => 'found', 'act' => 'safe', 'maint' => 'done', 'log' => '*'] as $sid => $answer) {
                [$prompt, $hints] = self::SAFETY_STEPS[$sid];
                $steps[] = ['id' => $id.$sid, 'type' => 'type', 'prompt' => $prompt, 'hints' => $hints, 'why' => '', 'outcome' => $outcome, 'lesson' => null, 'critical' => $sid === 'act',
                    'only' => [$id], 'sets' => [], 'wrong' => [], 'target' => $sid, 'answers' => [$answer]];
            }
        }
        $cases === [] && $problems[] = 'Add at least one case (a level and a seed).';
        $job = is_array($c['job'] ?? null) ? ['minutes' => max(1, min(120, (int) ($c['job']['minutes'] ?? 15))), 'customer' => mb_substr(trim((string) ($c['job']['customer'] ?? '')), 0, 300)] : null;
        $variants = array_map(fn (array $k) => ['id' => $k['id'], 'label' => 'L'.$k['level'].' seed '.$k['seed'], 'start' => []], $cases);

        return [['scene' => $scene, 'pass_mark' => max(0, min(100, (int) ($c['pass_mark'] ?? 70))), 'job' => $job, 'variants' => $variants, 'steps' => $steps, 'safety' => ['ticket' => $ticket, 'cases' => $cases]] + ($outcome ? ['outcome' => $outcome] : []), $problems];
    }

    /** U2-4d: the same words as SHIFT_STEPS in web/src/sim/shift/practice.ts. */
    private const SHIFT_STEPS = [
        'prio' => ['Set the priority of this ticket: who is affected (impact) and how soon they need it (urgency).', ['Use the matrix: a whole team with a deadline today is P1; one person with no rush is P4.']],
        'first' => ['Which ticket do you work on first?', ['The highest priority first. With the same priority, the one with less time left.']],
        'fix' => ['Work on the next ticket: open it, fix it at its desk, and get back to the queue.', ['The ticket opens the desk the fault needs: the command prompt, Windows or the network.']],
        'handover' => ['Hand over the shift: what you fixed, what is still open, and anything the next person must watch.', []],
    ];

    /**
     * U2-4d: a help-desk shift. Each case is a level and a seed the shift engine turns into a queue of tickets; its
     * answers (each ticket's priority from the impact × urgency matrix, and the right order) are proven in CI
     * (shift-cases.test.ts). Each ticket is fixed at its own desk and checked there ("fixed"; fixed after its service
     * level counts a mistake); the handover is the learner's own words.
     *
     * @param  array<string, mixed>  $c
     * @return array{0: array<string, mixed>, 1: list<string>}
     */
    private static function cleanShift(array $c, string $scene): array
    {
        $j = is_array($c['shift'] ?? null) ? $c['shift'] : [];
        $problems = [];
        $ticket = is_array($j['ticket'] ?? null) && trim((string) ($j['ticket']['text'] ?? '')) !== '' ? ['text' => mb_substr(trim((string) $j['ticket']['text']), 0, 500)] : null;
        $outcome = ($c['outcome'] ?? null) ? mb_substr((string) $c['outcome'], 0, 20) : null;
        $cases = [];
        $steps = [];
        foreach (array_slice(is_array($j['cases'] ?? null) ? array_values($j['cases']) : [], 0, 12) as $i => $case) {
            $a = is_array($case) && is_array($case['answers'] ?? null) ? $case['answers'] : [];
            $prio = array_values(array_filter((array) ($a['priorities'] ?? []), fn ($p) => in_array($p, ['P1', 'P2', 'P3', 'P4'], true)));
            $order = array_values(array_filter((array) ($a['order'] ?? []), fn ($o) => is_string($o) && preg_match('/^T-\d{3,5}$/', $o) === 1));
            $level = is_array($case) ? ($case['level'] ?? null) : null;
            if (! in_array($level, [1, 2, 3, 4], true) || ! is_int($case['seed'] ?? null) || count($prio) !== $level + 2 || count($order) !== $level + 2) {
                $problems[] = 'Case '.($i + 1).' needs a level, a seed and the answers the shift engine worked out.';

                continue;
            }
            $id = 'c'.($i + 1);
            $cases[] = ['id' => $id, 'level' => $level, 'seed' => (int) $case['seed'], 'answers' => ['priorities' => $prio, 'order' => $order]];
            $plan = [];
            foreach ($prio as $k => $p) {
                $plan['prio'.($k + 1)] = ['prio', [$p]];
            }
            $plan['first'] = ['first', [$order[0]]];
            foreach ($order as $k => $o) {
                $plan['fix'.($k + 1)] = ['fix', ['fixed']];
            }
            $plan['handover'] = ['handover', ['*']];
            foreach ($plan as $sid => [$kind, $answers]) {
                [$prompt, $hints] = self::SHIFT_STEPS[$kind];
                $steps[] = ['id' => $id.$sid, 'type' => 'type', 'prompt' => $prompt, 'hints' => $hints, 'why' => '', 'outcome' => $outcome, 'lesson' => null, 'critical' => false,
                    'only' => [$id], 'sets' => [], 'wrong' => [], 'target' => $sid, 'answers' => $answers];
            }
        }
        $cases === [] && $problems[] = 'Add at least one case (a level and a seed).';
        $job = is_array($c['job'] ?? null) ? ['minutes' => max(1, min(120, (int) ($c['job']['minutes'] ?? 15))), 'customer' => mb_substr(trim((string) ($c['job']['customer'] ?? '')), 0, 300)] : null;
        $variants = array_map(fn (array $k) => ['id' => $k['id'], 'label' => 'L'.$k['level'].' seed '.$k['seed'], 'start' => []], $cases);

        return [['scene' => $scene, 'pass_mark' => max(0, min(100, (int) ($c['pass_mark'] ?? 70))), 'job' => $job, 'variants' => $variants, 'steps' => $steps, 'shift' => ['ticket' => $ticket, 'cases' => $cases]] + ($outcome ? ['outcome' => $outcome] : []), $problems];
    }

    /** P4-1: the attacks the log engine makes (web/src/sim/soc/engine.ts). */
    public const SOC_ATTACKS = ['bruteforce', 'sqli', 'portscan', 'phishing'];

    /** The detail question per attack (the same words as the engine's DETAIL). */
    private const SOC_DETAIL = [
        'bruteforce' => 'Which account did the attacker get into?',
        'sqli' => 'Which page was attacked? (for example /search.php)',
        'portscan' => 'How many different ports were probed?',
        'phishing' => 'Who clicked the link? (the user name)',
    ];

    /**
     * P4-1: a security log investigation. Each case is a seed the log engine turns into a morning of logs with one
     * attack trail; its answers were worked out by the engine and are proven in CI (soc-cases.test.ts). A case is a
     * variant: its six steps (IP, technique, first line, detail, response, incident note) are only for that case.
     *
     * @param  array<string, mixed>  $c
     * @return array{0: array<string, mixed>, 1: list<string>}
     */
    private static function cleanSoc(array $c, string $scene): array
    {
        $j = is_array($c['soc'] ?? null) ? $c['soc'] : [];
        $problems = [];
        $s = fn (array $a, string $k, int $max) => mb_substr(trim((string) ($a[$k] ?? '')), 0, $max);
        $task = is_array($j['task'] ?? null) ? $j['task'] : [];
        $ticket = is_array($j['ticket'] ?? null) && trim((string) ($j['ticket']['text'] ?? '')) !== ''
            ? ['from' => $s($j['ticket'], 'from', 60), 'role' => $s($j['ticket'], 'role', 80), 'text' => $s($j['ticket'], 'text', 500)] : null;
        $outcome = ($c['outcome'] ?? null) ? mb_substr((string) $c['outcome'], 0, 20) : null;
        $cases = [];
        $steps = [];
        foreach (array_slice(is_array($j['cases'] ?? null) ? array_values($j['cases']) : [], 0, 8) as $i => $case) {
            $a = is_array($case['answers'] ?? null) ? $case['answers'] : [];
            if (! is_array($case) || ! in_array($case['attack'] ?? null, self::SOC_ATTACKS, true) || ! is_int($case['seed'] ?? null)
                || array_filter(['ip', 'technique', 'first', 'detail', 'action'], fn ($k) => trim((string) ($a[$k] ?? '')) === '') !== []) {
                $problems[] = 'Case '.($i + 1).' needs an attack, a seed and the answers the log engine worked out.';

                continue;
            }
            $id = 'c'.($i + 1);
            $cases[] = ['id' => $id, 'attack' => (string) $case['attack'], 'seed' => (int) $case['seed'], 'answers' => array_map(fn ($v) => mb_substr((string) $v, 0, 120), array_intersect_key($a, array_flip(['ip', 'technique', 'first', 'detail', 'action'])))];
            $step = fn (string $sid, string $target, string $prompt, string $answer, array $hints = []) => ['id' => $id.$sid, 'type' => 'type', 'prompt' => $prompt, 'hints' => $hints, 'why' => '',
                'outcome' => $outcome, 'lesson' => null, 'critical' => false, 'only' => [$id], 'sets' => [], 'wrong' => [], 'target' => $target, 'answers' => [$answer]];
            array_push($steps,
                $step('ip', 'ip', 'Which IP address is attacking?', (string) $a['ip'], ['Sort out the normal traffic first: office computers use 10.0.1.x addresses.', 'Look for one outside address that appears again and again in a short time.']),
                $step('tech', 'technique', 'What kind of attack is it?', (string) $a['technique'], ['Read what that IP address does in each line: failed logins, odd web addresses, blocked ports, or a mail and a link.']),
                $step('first', 'first', 'Click the first line of the attack, then confirm it.', (string) $a['first'], ['The attacker may look around normally first: find the first line that is clearly harmful.']),
                $step('det', 'detail', self::SOC_DETAIL[$case['attack']], (string) $a['detail'], ['Read the attack lines closely: the answer is written in them.']),
                $step('act', 'action', 'What do you do first?', (string) $a['action'], ['Stop the harm that is happening right now.']),
                $step('why', 'why', 'Your incident note: what happened, and why you responded that way?', '*'),
            );
        }
        $soc = ['task' => ['title' => $s($task, 'title', 240), 'detail' => $s($task, 'detail', 400)], 'ticket' => $ticket, 'cases' => $cases];
        $soc['task']['title'] === '' && $problems[] = 'Write the task in one sentence.';
        $cases === [] && $problems[] = 'Add at least one case (an attack and its seed).';
        $job = is_array($c['job'] ?? null) ? ['minutes' => max(1, min(120, (int) ($c['job']['minutes'] ?? 15))), 'customer' => $s($c['job'], 'customer', 300)] : null;
        $variants = array_map(fn (array $k) => ['id' => $k['id'], 'label' => $k['attack'], 'start' => []], $cases);

        return [['scene' => $scene, 'pass_mark' => max(0, min(100, (int) ($c['pass_mark'] ?? 70))), 'job' => $job, 'variants' => $variants, 'steps' => $steps, 'soc' => $soc] + ($outcome ? ['outcome' => $outcome] : []), $problems];
    }

    /**
     * P2b-3: a Git simulator job. The repository it starts from, the goals checked on its end state (any route that
     * meets them passes), and one scored step built here, so a Git job is scored like every simulator. The reference
     * solution is for the checking engine in CI and never reaches a learner.
     *
     * @param  array<string, mixed>  $c
     * @return array{0: array<string, mixed>, 1: list<string>}
     */
    private static function cleanGit(array $c, string $scene): array
    {
        $g = is_array($c['git'] ?? null) ? $c['git'] : [];
        $problems = [];
        $s = fn (array $a, string $k, int $max) => mb_substr(trim((string) ($a[$k] ?? '')), 0, $max);
        $tree = fn (mixed $t) => array_map(fn ($v) => mb_substr(str_replace("\r", '', (string) $v), 0, 8000), array_slice(is_array($t) ? array_filter($t, fn ($k) => is_string($k) && preg_match('/^[\w.\-\/]{1,60}$/', $k) === 1, ARRAY_FILTER_USE_KEY) : [], 0, 20, true));
        $ref = fn (mixed $v) => is_string($v) && preg_match('/^[\w][\w.\/-]{0,40}$/', $v) === 1;
        $start = is_array($g['start'] ?? null) ? $g['start'] : [];
        $commits = [];
        foreach (array_slice(is_array($start['commits'] ?? null) ? array_values($start['commits']) : [], 0, 40) as $cm) {
            if (is_array($cm) && $ref($cm['id'] ?? null)) {
                $commits[] = ['id' => (string) $cm['id'], 'parents' => array_values(array_filter((array) ($cm['parents'] ?? []), $ref)), 'message' => $s($cm, 'message', 120),
                    'author' => $s($cm, 'author', 40) ?: 'Team', 'tree' => $tree($cm['tree'] ?? [])];
            }
        }
        $refs = fn (mixed $m) => array_filter(is_array($m) ? $m : [], fn ($v, $k) => $ref($k) && $ref($v), ARRAY_FILTER_USE_BOTH);
        $task = is_array($g['task'] ?? null) ? $g['task'] : [];
        $ticket = is_array($g['ticket'] ?? null) && trim((string) ($g['ticket']['text'] ?? '')) !== ''
            ? ['from' => $s($g['ticket'], 'from', 60), 'role' => $s($g['ticket'], 'role', 80), 'text' => $s($g['ticket'], 'text', 500)] : null;
        $goals = [];
        foreach (array_slice(is_array($g['goals'] ?? null) ? array_values($g['goals']) : [], 0, 10) as $goal) {
            if (is_array($goal) && in_array($goal['kind'] ?? null, self::GIT_GOALS, true)) {
                $goals[] = array_map(fn ($v) => is_bool($v) ? $v : mb_substr((string) $v, 0, 200), array_intersect_key($goal, array_flip(['kind', 'path', 'contains', 'branch', 'name', 'from', 'into', 'merged'])));
            }
        }
        $git = [
            'task' => ['title' => $s($task, 'title', 240), 'detail' => $s($task, 'detail', 400)],
            'ticket' => $ticket,
            'requirements' => array_values(array_filter(array_map(fn ($r) => mb_substr(trim((string) $r), 0, 200), array_slice((array) ($g['requirements'] ?? []), 0, 8)), fn ($r) => $r !== '')),
            'start' => ['files' => $tree($start['files'] ?? []), 'commits' => $commits, 'branches' => $refs($start['branches'] ?? []),
                'head' => $ref($start['head'] ?? null) ? (string) $start['head'] : 'main', 'remote' => is_array($start['remote'] ?? null) ? $refs($start['remote']) : null],
            'goals' => $goals,
            'hints' => array_values(array_filter(array_map(fn ($h) => mb_substr(trim((string) $h), 0, 300), array_slice((array) ($g['hints'] ?? []), 0, 3)), fn ($h) => $h !== '')),
            'solution' => array_values(array_filter(array_map(fn ($st) => is_array($st) ? ['edit' => (string) ($st['edit'] ?? ''), 'content' => (string) ($st['content'] ?? '')] : mb_substr((string) $st, 0, 300), array_slice(is_array($g['solution'] ?? null) ? $g['solution'] : [], 0, 40)))),
        ];
        $git['task']['title'] === '' && $problems[] = 'Write the task in one sentence.';
        $goals === [] && $problems[] = 'Add at least one goal the repository must meet.';
        $git['solution'] === [] && $problems[] = 'Add the reference solution (the commands the checking engine plays).';
        $outcome = ($c['outcome'] ?? null) ? mb_substr((string) $c['outcome'], 0, 20) : null;
        $step = ['id' => 'gitdone', 'type' => 'type', 'prompt' => $git['task']['title'] ?: 'Meet every goal.', 'hints' => $git['hints'], 'why' => '', 'outcome' => $outcome,
            'lesson' => null, 'critical' => false, 'only' => [], 'sets' => [], 'wrong' => [], 'target' => 'git', 'answers' => ['pass']];
        $job = is_array($c['job'] ?? null) ? ['minutes' => max(1, min(120, (int) ($c['job']['minutes'] ?? 15))), 'customer' => $s($c['job'], 'customer', 300)] : null;

        return [['scene' => $scene, 'pass_mark' => max(0, min(100, (int) ($c['pass_mark'] ?? 70))), 'job' => $job, 'variants' => [], 'steps' => [$step], 'git' => $git] + ($outcome ? ['outcome' => $outcome] : []), $problems];
    }

    /**
     * Workbench checks: a name, a call evaluated in the code's scope, and the expected value.
     *
     * @return list<array{name: string, call: string, expect: mixed}>
     */
    private static function wbTests(mixed $list): array
    {
        $out = [];
        foreach (array_slice(is_array($list) ? array_values($list) : [], 0, self::WB_MAX_TESTS) as $t) {
            if (is_array($t) && trim((string) ($t['call'] ?? '')) !== '' && array_key_exists('expect', $t)) {
                $out[] = ['name' => mb_substr(trim((string) ($t['name'] ?? $t['call'])), 0, 120), 'call' => mb_substr(trim((string) $t['call']), 0, 400), 'expect' => $t['expect']];
            }
        }

        return $out;
    }

    /**
     * The steps of one run: all of them, or for a branching scenario those of the chosen cause.
     *
     * @param  array<string, mixed>  $content
     * @return list<array<string, mixed>>
     */
    public static function stepsFor(array $content, ?string $variant): array
    {
        return array_values(array_filter((array) ($content['steps'] ?? []), fn ($st) => ($st['only'] ?? []) === [] || in_array($variant, $st['only'], true)));
    }

    /**
     * The text a learner sees in a language: reviewed translations only, otherwise English.
     *
     * @param  array<string, mixed>  $content
     * @return array<string, mixed>
     */
    public static function localise(array $content, string $locale): array
    {
        $tr = isset($content['review'][$locale]['by']) ? (array) ($content['i18n'][$locale] ?? []) : [];
        $out = array_intersect_key($content, array_flip(['scene', 'pass_mark', 'job', 'variants', 'steps', 'voice', 'workbench', 'git', 'soc', 'biz', 'net', 'netbuild', 'win', 'shift', 'safety']));
        foreach ((array) ($out['biz']['cases'] ?? []) as $i => $case) {
            unset($out['biz']['cases'][$i]['answers']); // P4-2: like a log case, the answers stay on the server
        }
        // P4-1: a log case's answers stay on the server (the steps carry what the learner must match).
        foreach ((array) ($out['soc']['cases'] ?? []) as $i => $case) {
            unset($out['soc']['cases'][$i]['answers']);
        }
        foreach ((array) ($out['net']['cases'] ?? []) as $i => $case) {
            unset($out['net']['cases'][$i]['answers']); // U2-4a: like a log case
        }
        foreach ((array) ($out['netbuild']['cases'] ?? []) as $i => $case) {
            unset($out['netbuild']['cases'][$i]['answers']); // U2-4b
        }
        foreach ((array) ($out['win']['cases'] ?? []) as $i => $case) {
            unset($out['win']['cases'][$i]['answers']); // U2-4c
        }
        foreach ((array) ($out['shift']['cases'] ?? []) as $i => $case) {
            unset($out['shift']['cases'][$i]['answers']); // U2-4d
        }
        // P2b-3: a Git job's reference solution never leaves the server.
        if (isset($out['git']) && is_array($out['git'])) {
            unset($out['git']['solution']);
        }
        // P2a: the reference solution never leaves the server.
        if (isset($out['workbench']) && is_array($out['workbench'])) {
            unset($out['workbench']['solution']);
            foreach ((array) ($out['workbench']['notebook']['cells'] ?? []) as $i => $cell) {
                unset($out['workbench']['notebook']['cells'][$i]['solution']);
            }
        }
        // Learners never see what each cause is called: that would give the answer away.
        $out['variants'] = array_map(fn (array $v) => ['id' => $v['id'], 'start' => $v['start']], (array) ($out['variants'] ?? []));
        if (isset($tr['job']['customer'], $out['job'])) {
            $out['job']['customer'] = (string) $tr['job']['customer'];
        }
        $out['steps'] = array_map(function (array $st) use ($tr) {
            $t = (array) ($tr['steps'][$st['id']] ?? []);
            foreach (['prompt', 'why'] as $f) {
                isset($t[$f]) && $st[$f] = (string) $t[$f];
            }
            isset($t['line'], $st['line']) && $st['line'] = (string) $t['line'];
            foreach (['hints', 'options'] as $f) {
                isset($t[$f], $st[$f]) && is_array($t[$f]) && count($t[$f]) === count($st[$f]) && $st[$f] = array_values(array_map('strval', $t[$f]));
            }
            foreach ((array) ($t['wrong'] ?? []) as $i => $msg) {
                isset($st['wrong'][$i]) && $st['wrong'][$i]['message'] = (string) $msg;
            }

            return $st;
        }, (array) ($out['steps'] ?? []));

        return $out;
    }

    /**
     * Score an attempt from the learner's events. Events are walked in order against the steps: a hint or a
     * wrong move on the current step counts against it; the right move moves on. Events for other steps are
     * ignored, so a replayed or tampered log cannot skip steps.
     *
     * Each step is worth 1, less 0.25 per mistake and 0.15 per hint (never below 0). Passed means every step was
     * done and the score reaches the pass mark; in real-job mode a mistake on a critical (safety) step also fails.
     *
     * @param  array<string, mixed>  $content
     * @param  mixed  $events  list of {step, action: tap|choose|place|hint, value}
     * @param  string|null  $variant  the cause played, for branching scenarios
     * @return array{completed: bool, score: int, passed: bool, critical: bool, steps: array<string, array{mistakes: int, hints: int, done: bool}>}
     */
    public static function score(array $content, mixed $events, string $mode, ?string $variant = null): array
    {
        $ids = array_column((array) ($content['variants'] ?? []), 'id');
        // A branching scenario must say which cause was played; an unknown cause scores nothing.
        $steps = $ids === [] ? self::stepsFor($content, null) : (in_array($variant, $ids, true) ? self::stepsFor($content, $variant) : []);
        $per = [];
        foreach ($steps as $st) {
            $per[$st['id']] = ['mistakes' => 0, 'hints' => 0, 'done' => false];
        }
        $i = 0;
        $critical = false;
        foreach (array_slice(is_array($events) ? $events : [], 0, 2000) as $e) {
            if ($i >= count($steps) || ! is_array($e) || ($e['step'] ?? null) !== $steps[$i]['id']) {
                continue;
            }
            $st = $steps[$i];
            $action = (string) ($e['action'] ?? '');
            if ($action === 'coach') {
                // Asking the coach for help costs like a hint; asking "why" after a mistake is free.
                ($e['value'] ?? '') === 'help' && $per[$st['id']]['hints']++;

                continue;
            }
            if ($action === 'hint') {
                $per[$st['id']]['hints']++;

                continue;
            }
            if (self::isRight($st, $action, (string) ($e['value'] ?? ''))) {
                $per[$st['id']]['done'] = true;
                $i++;
            } else {
                $per[$st['id']]['mistakes']++;
                $critical = $critical || ($st['critical'] ?? false);
            }
        }
        $completed = $steps !== [] && $i === count($steps);
        $points = array_sum(array_map(fn ($p) => $p['done'] ? max(0, 1 - 0.25 * $p['mistakes'] - 0.15 * $p['hints']) : 0, $per));
        $score = $steps === [] ? 0 : (int) round(100 * $points / count($steps));
        $passed = $completed && $score >= (int) ($content['pass_mark'] ?? 70) && ! ($mode === 'job' && $critical);

        return ['completed' => $completed, 'score' => $score, 'passed' => $passed, 'critical' => $critical, 'steps' => $per];
    }

    /** Trim, lowercase and collapse spaces; formulas (starting with "=") also drop all spaces. */
    public static function normaliseTyped(string $text): string
    {
        // Same as normaliseTyped() in packages/core/src/scenario.ts.
        $t = (string) preg_replace('/\s+/u', ' ', mb_strtolower(trim($text)));

        return mb_substr(str_starts_with($t, '=') ? str_replace(' ', '', $t) : $t, 0, 200);
    }

    /** @param array<string, mixed> $step */
    public static function isRight(array $step, string $action, string $value): bool
    {
        return match ($step['type']) {
            'tap' => $action === 'tap' && $value === $step['target'],
            'choose' => $action === 'choose' && $value === (string) $step['answer'],
            'place' => $action === 'place' && $value === $step['target'].'>'.$step['slot'],
            'type' => $action === 'type' && str_starts_with($value, $step['target'].'=')
                && (in_array('*', (array) ($step['answers'] ?? []), true) ? mb_strlen(self::normaliseTyped(substr($value, strlen($step['target']) + 1))) >= self::FREE_TEXT_MIN : in_array(self::normaliseTyped(substr($value, strlen($step['target']) + 1)), array_map(self::normaliseTyped(...), (array) ($step['answers'] ?? [])), true)),
            default => false,
        };
    }
}
