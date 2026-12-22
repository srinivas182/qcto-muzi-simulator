<?php

declare(strict_types=1);

namespace App\Learning;

use App\Ai\Claude;
use App\Audit\AuditLogger;
use App\CodeRun\PracticeJobs;
use App\Models\Activity;
use App\Models\Programme;
use App\Models\ProgrammeVersion;
use App\Models\User;
use App\Programmes\ClassTasks;
use App\Programmes\PilotLive;
use App\Programmes\SourceExcerpts;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Scenario Studio (HQ): build a simulator scenario with forms on a ready-made scene, preview it, translate it,
 * have each language reviewed, and publish. Same review rules as Course Studio: an English change clears every
 * review, a translation change clears that language's review, and learners see only reviewed languages.
 */
final class ScenarioStudio
{
    private const LANGUAGE_NAMES = ['zu' => 'isiZulu', 'xh' => 'isiXhosa', 'af' => 'Afrikaans'];

    public function __construct(
        private readonly Claude $ai,
        private readonly ActivityCatalogue $catalogue,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Sprint 6.4: an AI first draft of a scenario in a chosen scene, for the activity's outcomes. Only the scene's
     * own objects may be used, and the step types fit the kit (3D bench, desktop, conversation). The draft is
     * cleaned like any other and marked as an AI draft: an SME must review it before it can be published.
     */
    public function aiDraft(Activity $a, string $scene, User $actor): Activity
    {
        $objects = ScenarioContent::scenes()[$scene] ?? null;
        if ($objects === null) {
            throw ValidationException::withMessages(['scene' => 'Choose a scene.']);
        }
        if (! $this->ai->configured()) {
            throw ValidationException::withMessages(['ai' => 'AI drafting is not set up: add ANTHROPIC_API_KEY.']);
        }
        $kit = ScenarioContent::sceneKits()[$scene] ?? 'bench';
        $outcomes = DB::table('outcomes')->where('programme_version_id', $a->programme_version_id)->whereIn('code', $a->outcomeCodes())->orderBy('position')->get(['code', 'statement']);
        $shapes = match ($kit) {
            'talk' => 'Every step is a customer turn: {"id":"greet","type":"choose","line":"what the customer says (empty for the opening)","prompt":"short instruction","options":["best reply","wrong reply","wrong reply"],"answer":0,"moment":"greet|verify|empathise|resolve|close|comply","why":"why it matters","outcome":"code","critical":false,"wrong":[{"on":"option:1","effect":"customer","message":"what happens"}]}. Mark identity checks and rules (receipts, privacy) as critical.',
            'desk' => 'Step shapes: {"id":"open","type":"tap","target":"object","prompt":"...","why":"...","outcome":"code"}, {"id":"total","type":"type","target":"object","answers":["accepted answer","another accepted form"],"prompt":"...","why":"...","outcome":"code"}, {"id":"cause","type":"choose","prompt":"...","options":["..."],"answer":0,"why":"...","outcome":"code"}.',
            default => 'Step shapes: {"id":"unplug","type":"tap","target":"object","prompt":"...","why":"...","outcome":"code","critical":true}, {"id":"fitram","type":"place","target":"object to move","slot":"where it goes","prompt":"...","why":"...","outcome":"code"}, {"id":"cause","type":"choose","prompt":"...","options":["..."],"answer":0,"why":"...","outcome":"code"}. Mark safety steps as critical.',
        };
        $data = $this->ask(
            PlainWords::AI_RULES.'You design short, realistic workplace simulator scenarios for South African learners on QCTO occupational programmes. Plain words, short sentences, '
            .'real South African workplaces and customers. Every step has a "why" that explains why it matters on the job. Wrong moves have a realistic consequence. Never invent laws or standards.',
            "Programme: {$a->version->programme->title}\nScenario: {$a->title}\nAim: ".($a->summary ?? '')."\nScene: {$scene} ({$kit})\nObjects you may use (ids): ".implode(', ', $objects)
            ."\nOutcomes it must practise:\n".$outcomes->map(fn ($o) => "- {$o->code}: {$o->statement}")->implode("\n")
            ."\n\nReturn {\"job\":{\"minutes\":10,\"customer\":\"one sentence about the customer\"},\"steps\":[...]} with 5 to 9 steps in order. Step ids: 4 to 12 lowercase letters or digits. "
            .$shapes,
        );
        [$scenario, $problems] = ScenarioContent::clean(['scene' => $scene, 'pass_mark' => 70, 'job' => $data['job'] ?? null, 'variants' => [], 'steps' => PlainWords::fitScreen($scene, array_values(array_filter((array) ($data['steps'] ?? []), 'is_array')))]);
        if ($scenario['steps'] === []) {
            throw ValidationException::withMessages(['ai' => 'The AI draft had no usable steps. Try again.']);
        }
        $a = $this->save($a, ['scenario' => $scenario], $actor);
        $draft = self::draftOf($a);
        $a->update(['draft' => $draft['scenario'] + ['i18n' => $draft['i18n'], 'review' => ['en' => ['ai' => true]] + $draft['review']]]);
        $this->audit->record('activities.ai_drafted', $a, null, ['steps' => count($scenario['steps']), 'scene' => $scene, 'problems' => count($problems)], $actor);

        return $a->refresh();
    }

    /**
     * W11: a whole simulator from one description ("A customer's phone gets hot while charging…"). The AI picks the
     * scene, the outcomes, a title, a skill family and a difficulty, and drafts the steps. It is created as a draft
     * (never published) and marked as an AI draft, so it goes through preview, SME review and publishing like any other.
     */
    /**
     * @param  array{task: array<string, mixed>, excerpts: list<array{filename: string, kind: string, module: string|null, text: string}>}|null  $class
     *                                                                                                                                                   U6-1: the class task this job is built from (ClassTasks), with the pages it comes from
     */
    public function fromDescription(Programme $programme, string $description, User $actor, ?string $outcome = null, ?array $class = null): Activity
    {
        if (! $this->ai->configured()) {
            throw ValidationException::withMessages(['ai' => 'AI drafting is not set up: add the AI key in HQ → Settings.']);
        }
        $version = $programme->published()->first();
        if (! $version instanceof ProgrammeVersion) {
            throw ValidationException::withMessages(['programme' => 'Publish the programme first.']);
        }
        $outcomes = DB::table('outcomes')->where('programme_version_id', $version->id)->orderBy('position')->get(['code', 'statement']);
        $existing = Activity::query()->where('programme_version_id', $version->id)->where('kind', Activity::SCENARIO)->get(['content', 'family', 'title']);
        // Scenes this programme already uses, plus the two conversation scenes; all scenes if it has none yet.
        $used = $existing->map(fn (Activity $a) => (string) ($a->content['scene'] ?? ''))->filter()->unique()->values()->all();
        $allowed = $used === [] ? array_keys(ScenarioContent::scenes()) : array_values(array_unique([...$used, 'phone-call', 'shop-counter']));
        $allowed = array_values(array_filter($allowed, fn (string $sc) => isset(ScenarioContent::scenes()[$sc])));
        $families = $existing->pluck('family')->filter()->unique()->values()->all();
        $scenes = implode("\n", array_map(fn (string $sc) => "- {$sc} (".(ScenarioContent::sceneKits()[$sc] ?? 'bench').'): '.implode(', ', ScenarioContent::scenes()[$sc]), $allowed));
        // A real hands-on job from this programme, so the AI copies the shape: actions in the 3D workplace, few questions.
        $example = $this->handsOnExample($version->id);

        $data = $this->ask(
            PlainWords::AI_RULES.'You design short, realistic workplace simulator scenarios for South African learners on QCTO occupational programmes. Plain words, short sentences, '
            .'real South African workplaces and customers. Every step has a "why" that explains why it matters on the job. Wrong moves have a realistic consequence. Never invent laws or standards.',
            "Programme: {$programme->title}\nWhat HQ wants learners to practise:\n".mb_substr(trim($description), 0, 1500)
            ."\n\nChoose ONE scene from this list (id, kit, and the object ids you may use):\n{$scenes}"
            ."\n\nThe programme's outcomes (link the steps to the ones this job practises):\n".$outcomes->map(fn ($o) => "- {$o->code}: {$o->statement}")->implode("\n")
            ."\n\nSkill families already used: ".($families === [] ? '(none yet)' : implode('; ', $families)).'. Reuse one if it fits.'
            ."\nTitles already used (don't repeat): ".$existing->pluck('title')->implode('; ')
            .($example === null ? '' : "\n\nA good published job from this programme, to copy the style and the mix of actions (don't copy its content):\n{$example}")
            .($class === null ? '' : self::classPrompt($class))
            ."\n\n".self::HANDS_ON
            ."\n\nReturn {\"title\":\"short job title\",\"summary\":\"one sentence\",\"minutes\":8,\"scene\":\"scene id\",\"family\":\"skill family\",\"difficulty\":\"easy|medium|tough\","
            .'"outcomes":["codes"],"job":{"minutes":8,"customer":"one sentence about the customer"},'.($class === null ? '' : '"variants":[...],').'"steps":[...]} with 5 to 10 steps in order. '
            .'Step ids: 4 to 12 lowercase letters or digits. Use only the chosen scene’s object ids. '.self::SHAPES,
        );
        $scene = in_array($data['scene'] ?? null, $allowed, true) ? (string) $data['scene'] : null;
        if ($scene === null) {
            throw ValidationException::withMessages(['ai' => 'The AI chose a scene this programme can’t use. Try again, or say which workplace it happens in.']);
        }
        $source = $class === null ? null : ['file' => (string) ($class['task']['source']['file'] ?? ''), 'where' => (string) ($class['task']['source']['where'] ?? ''), 'task' => (string) ($class['task']['title'] ?? '')];
        [$scenario] = ScenarioContent::clean(['scene' => $scene, 'pass_mark' => 70, 'job' => $data['job'] ?? null,
            'variants' => $class === null ? [] : array_values(array_filter((array) ($data['variants'] ?? []), 'is_array')),
            'steps' => PlainWords::fitScreen($scene, array_values(array_filter((array) ($data['steps'] ?? []), 'is_array'))), 'source' => $source]);
        $scenario = $this->handsOnOrRetry($scenario, $data);
        if ($scenario['steps'] === []) {
            throw ValidationException::withMessages(['ai' => 'The AI draft had no usable steps. Try again with a little more detail.']);
        }
        $known = $outcomes->pluck('code')->all();
        $linked = array_values(array_unique(array_filter([...(array) ($data['outcomes'] ?? []), ...array_column($scenario['steps'], 'outcome')], fn ($c) => is_string($c) && in_array($c, $known, true))));
        // B1: a simulator made for one outcome always practises it.
        if ($outcome !== null && in_array($outcome, $known, true)) {
            $linked = array_values(array_unique([$outcome, ...$linked]));
        }
        if ($linked === []) {
            $linked = [$known[0]];
        }
        $n = Activity::query()->where('programme_version_id', $version->id)->where('kind', Activity::SCENARIO)->count() + 1;
        do {
            $code = sprintf('%s-S%02d', $programme->prefix, $n++);
        } while (Activity::query()->where('programme_version_id', $version->id)->where('code', $code)->exists());
        $a = app(ActivityCatalogue::class)->create($version, [
            'kind' => Activity::SCENARIO, 'code' => $code, 'title' => mb_substr(trim((string) ($data['title'] ?? 'New simulator')), 0, 200) ?: 'New simulator',
            'summary' => mb_substr(trim((string) ($data['summary'] ?? '')), 0, 500) ?: null, 'minutes' => max(3, min(30, (int) ($data['minutes'] ?? 8))),
            'family' => mb_substr(trim((string) ($data['family'] ?? '')), 0, 60) ?: null,
            'difficulty' => in_array($data['difficulty'] ?? null, Activity::DIFFICULTIES, true) ? $data['difficulty'] : null,
        ], $linked, $actor);
        $a = $this->save($a, ['scenario' => $scenario], $actor);
        $draft = self::draftOf($a);
        $a->update(['draft' => $draft['scenario'] + ['i18n' => $draft['i18n'], 'review' => ['en' => ['ai' => true]], 'prompt' => mb_substr(trim($description), 0, 1500)]]);
        $this->audit->record('activities.ai_described', $a, null, ['code' => $code, 'scene' => $scene, 'steps' => count($scenario['steps'])], $actor);

        return $a->refresh();
    }

    /** U6-1b: the class task kinds that become engine jobs, with their scene. */
    public const ENGINES = ['network' => ['net', 'net-cli', 'Network troubleshooting (command prompt)'], 'windows' => ['win', 'win-desk', 'Windows fix-it'],
        'network-build' => ['netbuild', 'net-build', 'Network building']];

    /** Cases per engine job: each a fault and a fresh random seed, so learners rarely meet the same office or PC twice. */
    public const ENGINE_CASES = 8;

    /**
     * U6-1b (Srini, 18 Dec 2026): a network, Windows or network-building practical becomes a job in its engine. The AI
     * reads the class task and picks the faults it practises and writes the user's ticket in the class's words; the
     * server draws fresh random seeds for each fault, so every case is a different office or PC, and takes each fault's
     * answers from the table the engines prove in CI (web/src/test/engine-answers.test.ts).
     *
     * @param  array<string, mixed>  $task  a class task (ClassTasks)
     * @param  list<array{filename: string, kind: string, module: string|null, text: string}>  $excerpts
     */
    public function fromEngine(Programme $programme, array $task, string $outcome, User $actor, array $excerpts = []): Activity
    {
        [$engine, $scene, $family] = self::ENGINES[(string) ($task['kind'] ?? '')] ?? throw ValidationException::withMessages(['kind' => 'This task is not an engine job.']);
        $version = $programme->published()->first();
        if (! $version instanceof ProgrammeVersion) {
            throw ValidationException::withMessages(['programme' => 'Publish the programme first.']);
        }
        /** @var array<string, array<string, array<string, mixed>>> $table */
        $table = json_decode((string) file_get_contents(database_path('data/engine-answers.json')), true, 16, JSON_THROW_ON_ERROR);
        $faults = $table[$engine];
        $catalogue = implode("\n", array_map(fn (string $f, array $a) => "- {$f}: {$a['fault']}", array_keys($faults), $faults));
        $data = $this->ask(
            PlainWords::AI_RULES.'You turn a South African QCTO class practical into a realistic IT support job for a simulator. Plain words. Never invent tasks the class did not practise.',
            "Programme: {$programme->title}\nWhat the learners did in class: {$task['title']}. ".($task['what'] ?? '')
            ."\nSteps as taught:\n".implode("\n", array_map(fn ($x) => "- {$x}", (array) ($task['steps'] ?? [])))
            ."\nHow a real workplace makes it tougher: ".($task['tough'] ?? '')
            .SourceExcerpts::prompt(array_slice($excerpts, 0, 2))
            ."\n\nThe simulator can set up these faults (id: what is wrong):\n{$catalogue}"
            .($engine === 'netbuild' ? "\nIt can also ask the learner to build the office network from scratch (\"build\")." : '')
            ."\n\nPick the 2 to 4 faults".($engine === 'netbuild' ? ' (or "build")' : '').' this practical trains, and write the ticket a South African user or manager '
            .'sends, in their own words, without naming the cause. Return {"title":"short job title","summary":"one sentence","difficulty":"easy|medium|tough",'
            .'"minutes":12,"faults":["ids"],"ticket":"what the user says"'.($engine === 'netbuild' ? ',"level":1' : '').'}.',
        );
        $picked = array_values(array_unique(array_filter((array) ($data['faults'] ?? []), fn ($f) => is_string($f) && (isset($faults[$f]) || ($engine === 'netbuild' && $f === 'build')))));
        if ($picked === []) {
            throw ValidationException::withMessages(['ai' => 'The AI did not pick a fault this simulator can set up. Try again.']);
        }
        $level = max(1, min(4, (int) ($data['level'] ?? 1)));
        $cases = [];
        $seeds = [];
        for ($i = 0; $i < self::ENGINE_CASES; $i++) {
            $f = $picked[$i % count($picked)];
            do {
                $seed = random_int(100, 99_999);
            } while (isset($seeds[$seed]));
            $seeds[$seed] = true;
            $cases[] = match ($engine) {
                'netbuild' => $f === 'build' ? ['kind' => 'build', 'level' => $level, 'seed' => $seed, 'fault' => null]
                    : ['kind' => 'fix', 'level' => $level, 'seed' => $seed, 'fault' => $f, 'answers' => $faults[$f]],
                default => ['fault' => $f, 'seed' => $seed, 'answers' => $faults[$f]],
            };
        }
        $minutes = max(5, min(45, (int) ($data['minutes'] ?? 12)));
        $ticket = mb_substr(trim((string) ($data['ticket'] ?? '')), 0, 500);
        $content = ['scene' => $scene, 'pass_mark' => 70, 'outcome' => $outcome, 'job' => ['minutes' => $minutes, 'customer' => ''],
            $engine => ['ticket' => $ticket === '' ? null : ['text' => $ticket], 'cases' => $cases],
            'source' => ['file' => (string) ($task['source']['file'] ?? ''), 'where' => (string) ($task['source']['where'] ?? ''), 'task' => (string) ($task['title'] ?? '')]];
        [$scenario, $problems] = ScenarioContent::clean($content);
        if ($problems !== []) {
            throw ValidationException::withMessages(['ai' => 'The engine job did not pass its checks: '.$problems[0]]);
        }
        $n = Activity::query()->where('programme_version_id', $version->id)->where('kind', Activity::SCENARIO)->count() + 1;
        do {
            $code = sprintf('%s-S%02d', $programme->prefix, $n++);
        } while (Activity::query()->where('programme_version_id', $version->id)->where('code', $code)->exists());
        $a = app(ActivityCatalogue::class)->create($version, [
            'kind' => Activity::SCENARIO, 'code' => $code, 'title' => mb_substr(trim((string) ($data['title'] ?? $task['title'])), 0, 200) ?: (string) $task['title'],
            'summary' => mb_substr(trim((string) ($data['summary'] ?? '')), 0, 500) ?: null, 'minutes' => $minutes, 'family' => $family,
            'difficulty' => in_array($data['difficulty'] ?? null, Activity::DIFFICULTIES, true) ? $data['difficulty'] : null,
        ], [$outcome], $actor);
        $a = $this->save($a, ['scenario' => $scenario], $actor);
        $draft = self::draftOf($a);
        $a->update(['draft' => $draft['scenario'] + ['i18n' => $draft['i18n'], 'review' => ['en' => ['ai' => true]]]]);
        $this->audit->record('activities.ai_engine', $a, null, ['code' => $code, 'engine' => $engine, 'cases' => count($cases)], $actor);

        return $a->refresh();
    }

    /**
     * U6-1c: a coding practical becomes a workbench job in the language of the programme's published coding job,
     * proven by the code runner (the solution passes every check, the starting code fails one). Fresh practice jobs
     * (PracticeJobs) then give each learner new ones aimed at their mistakes, so no two attempts are the same.
     *
     * @param  array<string, mixed>  $task  a class task (ClassTasks)
     * @param  list<array{filename: string, kind: string, module: string|null, text: string}>  $excerpts
     */
    public function fromCode(Programme $programme, array $task, string $outcome, User $actor, array $excerpts = []): ?Activity
    {
        $version = $programme->published()->first();
        $source = $version instanceof ProgrammeVersion ? Activity::query()->where('programme_version_id', $version->id)->where('kind', Activity::SCENARIO)
            ->where('status', Activity::PUBLISHED)->get()->first(fn (Activity $a) => PracticeJobs::eligible($a)) : null;
        $practice = app(PracticeJobs::class);
        if (! $source instanceof Activity || ! $practice->available()) {
            return null; // no coding job to take the language from, or no code runner: made as a desk job instead
        }
        try {
            $content = $practice->fromClassTask($source, $task, SourceExcerpts::prompt(array_slice($excerpts, 0, 2)));
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['ai' => $e->getMessage()]);
        }
        $title = (string) $content['title'];
        unset($content['title'], $content['ai']);
        $content['outcome'] = $outcome;
        $content['source'] = ['file' => (string) ($task['source']['file'] ?? ''), 'where' => (string) ($task['source']['where'] ?? ''), 'task' => (string) ($task['title'] ?? '')];
        $n = Activity::query()->where('programme_version_id', $version->id)->where('kind', Activity::SCENARIO)->count() + 1;
        do {
            $code = sprintf('%s-S%02d', $programme->prefix, $n++);
        } while (Activity::query()->where('programme_version_id', $version->id)->where('code', $code)->exists());
        $a = app(ActivityCatalogue::class)->create($version, ['kind' => Activity::SCENARIO, 'code' => $code, 'title' => $title !== '' ? $title : (string) $task['title'],
            'summary' => mb_substr((string) ($task['what'] ?? ''), 0, 500) ?: null, 'minutes' => 15, 'family' => $source->family, 'difficulty' => $source->difficulty], [$outcome], $actor);
        $a = $this->save($a, ['scenario' => $content], $actor);
        $draft = self::draftOf($a);
        $a->update(['draft' => $draft['scenario'] + ['i18n' => $draft['i18n'], 'review' => ['en' => ['ai' => true]]]]);
        $this->audit->record('activities.ai_code', $a, null, ['code' => $code, 'language' => $content['workbench']['language'] ?? null], $actor);

        return $a->refresh();
    }

    /**
     * W11: improve the draft with HQ's (or a reviewer's) feedback, instead of starting again. The AI gets the whole
     * current draft and the feedback, and returns the revised scenario in the same scene. It replaces the draft and
     * needs a fresh review; the published version learners use doesn't change until it is published again.
     */
    public function aiImprove(Activity $a, string $feedback, User $actor): Activity
    {
        if (! $this->ai->configured()) {
            throw ValidationException::withMessages(['ai' => 'AI drafting is not set up: add the AI key in HQ → Settings.']);
        }
        $draft = self::draftOf($a);
        $history = (array) (((array) ($a->draft ?? []))['feedback'] ?? []);
        $prompt = ((array) ($a->draft ?? $a->content ?? []))['prompt'] ?? null;
        $scene = (string) ($draft['scenario']['scene'] ?? '');
        $objects = ScenarioContent::scenes()[$scene] ?? [];
        $outcomes = DB::table('outcomes')->where('programme_version_id', $a->programme_version_id)->orderBy('position')->get(['code', 'statement']);
        $data = $this->ask(
            PlainWords::AI_RULES.'You improve workplace simulator scenarios for South African learners on QCTO occupational programmes, following the reviewer’s feedback exactly. '
            .'Keep what the feedback doesn’t mention. Plain words, short sentences, a "why" on every step, realistic consequences for wrong moves. Never invent laws or standards.',
            "Programme: {$a->version->programme->title}\nSimulator: {$a->title}\nScene: {$scene} (".(ScenarioContent::sceneKits()[$scene] ?? 'bench').'). Objects you may use: '.implode(', ', $objects)
            ."\nOutcomes: ".$outcomes->map(fn ($o) => "{$o->code}: {$o->statement}")->implode('; ')
            ."\n\nCurrent scenario (JSON):\n".json_encode(array_intersect_key($draft['scenario'], array_flip(['job', 'variants', 'steps', 'pass_mark'])), JSON_UNESCAPED_UNICODE)
            ."\n\nFeedback to apply:\n".mb_substr(trim($feedback), 0, 1500)
            ."\n\n".self::HANDS_ON
            ."\n\nReturn the whole revised scenario: {\"job\":{...},\"variants\":[...],\"steps\":[...]} in the same shapes. ".self::SHAPES,
        );
        [$scenario] = ScenarioContent::clean(['scene' => $scene, 'pass_mark' => (int) ($data['pass_mark'] ?? $draft['scenario']['pass_mark'] ?? 70), 'job' => $data['job'] ?? $draft['scenario']['job'] ?? null,
            'variants' => array_values(array_filter((array) ($data['variants'] ?? []), 'is_array')), 'steps' => PlainWords::fitScreen($scene, array_values(array_filter((array) ($data['steps'] ?? []), 'is_array')))]);
        $scenario = $this->handsOnOrRetry($scenario, $data);
        if ($scenario['steps'] === []) {
            throw ValidationException::withMessages(['ai' => 'The AI couldn’t apply that feedback. Try saying it a little differently.']);
        }
        $a = $this->save($a, ['scenario' => $scenario], $actor);
        $now = self::draftOf($a);
        $a->update(['draft' => $now['scenario'] + ['i18n' => $now['i18n'], 'review' => ['en' => ['ai' => true]], 'prompt' => $prompt, 'feedback' => [...array_slice($history, -9), ['text' => mb_substr(trim($feedback), 0, 1500), 'by' => $actor->name, 'at' => now()->toIso8601String()]]]]);
        $this->audit->record('activities.ai_improved', $a, null, ['code' => $a->code, 'steps' => count($scenario['steps'])], $actor);

        return $a->refresh();
    }

    /**
     * U6-1: what the learners did in class, so the job practises exactly that, then varies it. The variants run from
     * the set-up taught in class (first) to the toughest with the workplace twist (last); guided mode uses the first,
     * practice the easier ones and the real job any of them (packages/core scenario.ts pickVariant).
     *
     * @param  array{task: array<string, mixed>, excerpts: list<array{filename: string, kind: string, module: string|null, text: string}>}  $class
     */
    private static function classPrompt(array $class): string
    {
        $t = $class['task'];
        $steps = implode("\n", array_map(fn ($x, $i) => ($i + 1).'. '.$x, (array) ($t['steps'] ?? []), array_keys((array) ($t['steps'] ?? []))));

        return "\n\nWHAT THE LEARNERS DID IN CLASS (build the job on exactly this: the class's tools, terms and steps, in a real workplace):"
            ."\nTask: {$t['title']}. ".($t['what'] ?? '')
            ."\nSteps as taught:\n{$steps}"
            ."\nFrom: ".ClassTasks::label((array) ($t['source'] ?? []))
            ."\nHow a real workplace makes it tougher: ".(($t['tough'] ?? '') !== '' ? $t['tough'] : 'a second fault or a customer in a hurry')
            .SourceExcerpts::prompt(array_slice($class['excerpts'], 0, 3))
            ."\n\nVARIANTS: write 3 or 4 variants, so every attempt is different: different causes, parts, values or set-ups of the same task. "
            .'Each is {"id":"2 to 12 lowercase letters or digits","label":"what is different, in a few words","start":{"object id":"its state at the start"}}. '
            .'Order them: the first is the set-up practised in class; the last is the toughest, with the workplace twist. A step that only applies to some '
            .'variants lists them in "only":["id"]; every variant must still have its own complete set of steps from start to finish.';
    }

    /** Simulators are practice in the 3D workplace, not quizzes. */
    private const HANDS_ON = 'HANDS-ON RULES: this is a 3D workplace simulator, not a quiz. Pick a bench or desk scene unless the whole job is only talking to a customer. '
        .'In a bench or desk scene, at least two thirds of the steps must be "tap" or "place" actions on the scene objects (switch off, put on the strap, pick up the tool, '
        .'open, disconnect, fit, test), in the order a technician really does them, with "sets" showing what changes. Use "choose" only for a real decision or what to tell the '
        .'customer, at most 3 times, never for an action the learner can do with their hands. Every target and slot must be one of the scene object ids listed.';

    /**
     * Drop steps that point at objects the scene doesn't have, and if a bench or desk job came back mostly as questions,
     * tell the AI once what is wrong and take its corrected version.
     *
     * @param  array<string, mixed>  $scenario
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function handsOnOrRetry(array $scenario, array $data, bool $retried = false): array
    {
        $scene = (string) $scenario['scene'];
        $objects = ScenarioContent::scenes()[$scene] ?? [];
        $talk = (ScenarioContent::sceneKits()[$scene] ?? 'bench') === 'talk';
        $ok = fn (array $st) => $st['type'] === 'choose' || (in_array($st['target'] ?? '', $objects, true) && ($st['type'] !== 'place' || in_array($st['slot'] ?? '', $objects, true)));
        $scenario['steps'] = array_values(array_filter($scenario['steps'], $ok));
        $hands = count(array_filter($scenario['steps'], fn (array $st) => $st['type'] !== 'choose'));
        if ($talk || $retried || $scenario['steps'] === [] || $hands * 3 >= count($scenario['steps']) * 2) {
            return $scenario;
        }
        $fixed = $this->ask(
            PlainWords::AI_RULES.'You fix 3D workplace simulator scenarios so the learner does the job with their hands. Keep the same job, customer and scene.',
            'This draft has too many question steps and too few actions. Rewrite it so at least two thirds of the steps are "tap" or "place" actions on these scene objects: '
            .implode(', ', $objects).". Keep at most 3 \"choose\" steps for real decisions or what to tell the customer.\n\nDraft:\n"
            .json_encode(['job' => $data['job'] ?? null, 'steps' => $scenario['steps']], JSON_UNESCAPED_UNICODE)
            ."\n\nReturn {\"job\":{...},\"steps\":[...]}. ".self::SHAPES,
        );
        [$again] = ScenarioContent::clean(['scene' => $scene, 'pass_mark' => $scenario['pass_mark'], 'job' => $fixed['job'] ?? $scenario['job'], 'variants' => $scenario['variants'],
            'steps' => array_values(array_filter((array) ($fixed['steps'] ?? []), 'is_array'))]);
        $again = $this->handsOnOrRetry($again, $fixed, true);

        return $again['steps'] === [] ? $scenario : $again;
    }

    /** A published hands-on job of this programme (bench or desk, most actions), trimmed, as a style example. */
    private function handsOnExample(string $versionId): ?string
    {
        $best = null;
        $bestHands = 0;
        foreach (Activity::query()->where('programme_version_id', $versionId)->where('kind', Activity::SCENARIO)->where('status', Activity::PUBLISHED)->get(['content']) as $a) {
            $c = (array) $a->content;
            if ((ScenarioContent::sceneKits()[(string) ($c['scene'] ?? '')] ?? 'talk') === 'talk') {
                continue;
            }
            $hands = count(array_filter((array) ($c['steps'] ?? []), fn ($st) => is_array($st) && ($st['type'] ?? '') !== 'choose'));
            if ($hands > $bestHands) {
                [$best, $bestHands] = [$c, $hands];
            }
        }
        if ($best === null) {
            return null;
        }
        $steps = array_map(fn (array $st) => array_intersect_key($st, array_flip(['type', 'target', 'slot', 'prompt', 'why', 'options', 'answer', 'critical', 'sets'])), array_slice(array_values((array) $best['steps']), 0, 10));

        return json_encode(['scene' => $best['scene'], 'steps' => $steps], JSON_UNESCAPED_UNICODE) ?: null;
    }

    /** The step shapes the AI must use, for every kit (bench, desk and conversation). */
    private const SHAPES = 'Step shapes: bench and desk: {"id":"unplug","type":"tap","target":"object","prompt":"...","why":"...","outcome":"code","critical":true}, '
        .'{"id":"fitram","type":"place","target":"object to move","slot":"where it goes","prompt":"...","why":"...","outcome":"code"}, '
        .'{"id":"total","type":"type","target":"object","answers":["accepted answer"],"prompt":"...","why":"...","outcome":"code"} (desk only), '
        .'{"id":"cause","type":"choose","prompt":"...","options":["right answer first","wrong","wrong"],"answer":0,"why":"...","outcome":"code","wrong":[{"on":"option:1","effect":"none","message":"what happens"}]}. '
        .'Conversation scenes (phone-call, shop-counter): every step is "choose" with "line" (what the customer says) and "moment" (greet|verify|empathise|resolve|close|comply). '
        .'Give every step "hints": one or two short nudges that help without giving the answer away. '
        .'Mark safety steps and identity checks as critical. Put the right option first (answer 0); the app shuffles them.';

    /** @return array{scenario: array<string, mixed>, i18n: array<string, mixed>, review: array<string, mixed>, checked: string|null, played: string|null} */
    public static function draftOf(Activity $a): array
    {
        $d = $a->draft ?? $a->content ?? [];
        // P2a-3: keep the customer's voice, a coding job's workbench and its outcome (they were dropped before).
        $scenario = array_intersect_key((array) $d, array_flip(['scene', 'pass_mark', 'job', 'variants', 'steps', 'voice', 'workbench', 'git', 'outcome', 'source', 'net', 'win', 'netbuild', 'soc', 'biz', 'safety', 'shift']));

        return [
            'scenario' => $scenario + ['scene' => 'pc-bench', 'pass_mark' => 70, 'job' => null, 'variants' => [], 'steps' => []],
            'i18n' => (array) ($d['i18n'] ?? []), 'review' => (array) ($d['review'] ?? []),
            'checked' => is_string($d['checked'] ?? null) ? $d['checked'] : null,
            // SC-3: every step of this exact draft was played through in the author's browser (all causes).
            'played' => is_string($d['played'] ?? null) ? $d['played'] : null,
        ];
    }

    /**
     * SC-3 (Srini, 22 Dec 2026): the fingerprint of a scenario's steps, causes and scene as cleaned. Saving after the
     * Studio has played every step records it; publishing needs it to match, so any change means playing again.
     * Coding jobs have their own check (checkHash).
     *
     * @param  array<string, mixed>  $scenario  a cleaned scenario
     */
    public static function playHash(array $scenario): ?string
    {
        return self::checkHash($scenario) === null ? hash('sha256', (string) json_encode(self::canonical($scenario), JSON_THROW_ON_ERROR)) : null;
    }

    /**
     * P2a-3: the fingerprint of a coding job as cleaned. "Check this job" records it; publishing needs it to match,
     * so any edit after the check means checking again.
     *
     * @param  array<string, mixed>  $scenario  a cleaned scenario
     */
    public static function checkHash(array $scenario): ?string
    {
        return isset($scenario['workbench']) ? hash('sha256', (string) json_encode(self::canonical([$scenario['workbench'], $scenario['steps'] ?? []]), JSON_THROW_ON_ERROR)) : null;
    }

    /** Keys in a fixed order, so the fingerprint is the same however the database stored the JSON. */
    private static function canonical(mixed $v): mixed
    {
        if (! is_array($v)) {
            return $v;
        }
        $v = array_map(self::canonical(...), $v);
        array_is_list($v) || ksort($v);

        return $v;
    }

    /**
     * The checked stamp, carried over when a draft is rewritten.
     *
     * @param  array{checked: string|null, played?: string|null}  $draft
     * @return array{checked?: string, played?: string}
     */
    private static function stamp(array $draft): array
    {
        return ($draft['checked'] !== null ? ['checked' => $draft['checked']] : []) + (($draft['played'] ?? null) !== null ? ['played' => $draft['played']] : []);
    }

    /**
     * What stops a draft being published, as the author sees it.
     *
     * @param  array{scenario: array<string, mixed>, checked: string|null, played?: string|null}  $draft
     * @return list<string>
     */
    public static function problems(array $draft): array
    {
        [$scenario, $problems] = ScenarioContent::clean($draft['scenario']);
        $hash = self::checkHash($scenario);
        if ($hash !== null && $problems === [] && $draft['checked'] !== $hash) {
            $problems[] = 'Run "Check this job" after your last change, then save.';
        }
        $play = self::playHash($scenario);
        if ($play !== null && $problems === [] && ($draft['played'] ?? null) !== $play) {
            $problems[] = 'Every step must be playable: save again, and fix any step the check says a learner can\'t do.';
        }

        // SL-2: and readable, with actions that fit the screen.
        return [...$problems, ...PlainWords::problems($scenario)];
    }

    /**
     * Keep only translations of text that exists, in the same shape as the English.
     *
     * @param  array<string, mixed>  $scenario
     * @return array<string, mixed>
     */
    public static function cleanI18n(mixed $i18n, array $scenario): array
    {
        $steps = [];
        foreach ((array) ($scenario['steps'] ?? []) as $st) {
            $steps[$st['id']] = $st;
        }
        $txt = fn ($v, int $max) => mb_substr(trim((string) $v), 0, $max);
        $list = fn ($v, int $n, int $max) => array_values(array_map(fn ($x) => mb_substr(trim((string) $x), 0, $max), array_slice((array) $v, 0, $n)));
        $out = [];
        foreach (LessonContent::LOCALES as $loc) {
            $tr = (array) (((array) $i18n)[$loc] ?? []);
            if (isset($tr['job']['customer'], $scenario['job']) && trim((string) $tr['job']['customer']) !== '') {
                $out[$loc]['job']['customer'] = $txt($tr['job']['customer'], 300);
            }
            foreach ((array) ($tr['steps'] ?? []) as $id => $f) {
                $st = $steps[$id] ?? null;
                if ($st === null || ! is_array($f)) {
                    continue;
                }
                $row = [];
                isset($f['prompt']) && $row['prompt'] = $txt($f['prompt'], 300);
                isset($f['why']) && $row['why'] = $txt($f['why'], 400);
                isset($f['line'], $st['line']) && $row['line'] = $txt($f['line'], 400);
                isset($f['hints']) && $row['hints'] = $list($f['hints'], count($st['hints']), 200);
                isset($f['options'], $st['options']) && $row['options'] = $list($f['options'], count($st['options']), 160);
                isset($f['wrong']) && $row['wrong'] = $list($f['wrong'], count($st['wrong']), 300);
                $row = array_filter($row, fn ($v) => $v !== '' && $v !== []);
                if ($row !== []) {
                    $out[$loc]['steps'][$id] = $row;
                }
            }
        }

        return $out;
    }

    /** @param array<string, mixed> $input */
    public function save(Activity $a, array $input, User $actor): Activity
    {
        $draft = self::draftOf($a);
        // P2a-3: checking a published coding job that nobody changed stamps the live job; it is not a new draft.
        if ($a->draft === null && ($input['checked'] ?? false) === true && array_diff_key($input, ['scenario' => 1, 'checked' => 1]) === []) {
            [$scenario] = ScenarioContent::clean($input['scenario'] ?? []);
            [$live] = ScenarioContent::clean($draft['scenario']);
            if (self::canonical($scenario) === self::canonical($live) && ($hash = self::checkHash($live)) !== null) {
                $content = (array) $a->content;
                $content['checked'] = $hash;
                $a->forceFill(['content' => $content])->save();
                $this->audit->record('activities.checked', $a, null, [], $actor);

                return $a;
            }
        }
        if (array_key_exists('scenario', $input)) {
            [$scenario] = ScenarioContent::clean($input['scenario']);
            if ($this->english($scenario) !== $this->english($draft['scenario'])) {
                $draft['review'] = []; // the English words changed: every language needs another look
            } elseif ($scenario !== $draft['scenario']) {
                unset($draft['review']['en']); // the steps or answers changed: the expert checks the scenario again
            }
            $draft['scenario'] = $scenario;
            $draft['i18n'] = self::cleanI18n($draft['i18n'], $scenario);
        }
        // P2a-3: the author's browser proved this coding job with the checking engine just before saving.
        $checked = ($input['checked'] ?? false) === true ? self::checkHash(ScenarioContent::clean($draft['scenario'])[0]) : null;
        if (array_key_exists('i18n', $input)) {
            $new = self::cleanI18n($input['i18n'], $draft['scenario']);
            foreach (LessonContent::LOCALES as $loc) {
                if (($new[$loc] ?? []) !== ($draft['i18n'][$loc] ?? [])) {
                    unset($draft['review'][$loc]);
                }
            }
            $draft['i18n'] = $new;
        }
        $meta = array_intersect_key($input, array_flip(['title', 'summary', 'minutes', 'weight', 'required', 'family', 'difficulty']));
        if (array_key_exists('family', $meta)) {
            $meta['family'] = trim((string) $meta['family']) === '' ? null : mb_substr(trim((string) $meta['family']), 0, 60);
        }
        // W11: keep the description it was made from and the feedback history across edits.
        $keep = array_intersect_key((array) ($a->draft ?? $a->content ?? []), array_flip(['prompt', 'feedback', 'checked', 'played']));
        $checked !== null && $keep['checked'] = $checked;
        // SC-3: the Studio played every step of this draft just before saving (stale stamps simply stop matching).
        if (($input['played'] ?? false) === true && ($play = self::playHash(ScenarioContent::clean($draft['scenario'])[0])) !== null) {
            $keep['played'] = $play;
        }
        $a->fill($meta + ['draft' => $draft['scenario'] + ['i18n' => $draft['i18n'], 'review' => $draft['review']] + $keep, 'draft_updated_at' => now(), 'updated_by' => $actor->id])->save();

        return $a;
    }

    /**
     * Draft translations of the scenario's text. Only the scenario's own words are sent to the AI.
     *
     * @param  list<string>  $locales
     */
    public function aiTranslate(Activity $a, array $locales, User $actor): Activity
    {
        $draft = self::draftOf($a);
        $source = ['steps' => []];
        foreach ($draft['scenario']['steps'] as $st) {
            $source['steps'][$st['id']] = array_filter(['prompt' => $st['prompt'], 'why' => $st['why'], 'hints' => $st['hints'], 'options' => $st['options'] ?? null,
                'line' => $st['line'] ?? null, 'wrong' => array_column($st['wrong'], 'message')], fn ($v) => $v !== null && $v !== '' && $v !== []);
        }
        if ($source['steps'] === []) {
            throw ValidationException::withMessages(['ai' => 'Write the English scenario first.']);
        }
        if (($draft['scenario']['job']['customer'] ?? '') !== '') {
            $source['job'] = ['customer' => $draft['scenario']['job']['customer']];
        }
        foreach (array_intersect($locales, LessonContent::LOCALES) as $loc) {
            try {
                $data = $this->ai->json(
                    'You translate instructions for a workplace simulator used by South African learners. Use everyday, natural '.self::LANGUAGE_NAMES[$loc]
                    .' as spoken today. Keep technical terms workers really use in English (RAM, PC, Wi-Fi). Keep the same meaning and the same number of list items.',
                    'Translate every value into '.self::LANGUAGE_NAMES[$loc].". Keep the keys and structure exactly.\n".json_encode($source, JSON_UNESCAPED_UNICODE),
                );
            } catch (RuntimeException $e) {
                throw ValidationException::withMessages(['ai' => $e->getMessage()]);
            }
            $draft['i18n'][$loc] = $data;
            $draft['i18n'] = self::cleanI18n($draft['i18n'], $draft['scenario']);
            $draft['review'][$loc] = ['ai' => true];
        }
        $a->update(['draft' => $draft['scenario'] + ['i18n' => $draft['i18n'], 'review' => $draft['review']] + self::stamp($draft), 'draft_updated_at' => now()]);
        $this->audit->record('activities.ai_translated', $a, null, ['locales' => $locales], $actor);

        return $a;
    }

    public function review(Activity $a, string $locale, bool $reviewed, User $actor): Activity
    {
        $draft = self::draftOf($a);
        if ($locale !== 'en' && ($draft['i18n'][$locale] ?? []) === []) {
            throw ValidationException::withMessages(['locale' => 'There is no translation to review yet.']);
        }
        if ($reviewed) {
            $draft['review'][$locale] = ['by' => $actor->name, 'at' => now()->toIso8601String()];
        } else {
            unset($draft['review'][$locale]);
        }
        $live = ! empty($a->draft['live']);
        $a->update(['draft' => $draft['scenario'] + ['i18n' => $draft['i18n'], 'review' => $draft['review']] + self::stamp($draft)]);
        $this->audit->record($reviewed ? 'activities.reviewed' : 'activities.review_withdrawn', $a, null, ['locale' => $locale], $actor);
        // Pilot go-live: the simulator is already live, so an expert's review of its review copy takes effect at once.
        if ($live) {
            try {
                $this->publish($a->refresh(), $actor);
            } catch (ValidationException) {
                $a->update(['draft' => (array) $a->draft + ['live' => true]]);
            }
        }

        return $a;
    }

    public function publish(Activity $a, User $actor): Activity
    {
        $draft = self::draftOf($a);
        [$scenario] = ScenarioContent::clean($draft['scenario']);
        $problems = self::problems($draft);
        $reviewed = isset($draft['review']['en']['by']);
        if (! $reviewed && ! PilotLive::allows($a)) {
            $problems[] = 'A subject expert must review the English scenario before it is published.';
        }
        $lessons = Activity::query()->where('programme_version_id', $a->programme_version_id)->where('kind', Activity::LESSON)->pluck('code')->all();
        foreach ($scenario['steps'] as $i => $st) {
            if (($st['lesson']['code'] ?? null) !== null && ! in_array($st['lesson']['code'], $lessons, true)) {
                $problems[] = 'Step '.($i + 1).": the lesson {$st['lesson']['code']} does not exist in this programme.";
            }
        }
        if ($problems !== []) {
            throw ValidationException::withMessages(['publish' => $problems]);
        }
        $content = $scenario + ['i18n' => $draft['i18n'], 'review' => $draft['review']] + ($draft['checked'] !== null ? ['checked' => $draft['checked']] : []) + ($draft['played'] !== null ? ['played' => $draft['played']] : []);
        $changed = $content !== $a->content;
        // Pilot go-live: an unreviewed scenario keeps its draft (marked live), so it stays in the experts' review queue.
        $a->fill(['content' => $content, 'draft' => $reviewed ? null : $a->draft + ['live' => true], 'content_version' => $a->status === Activity::PUBLISHED && $changed ? $a->content_version + 1 : $a->content_version])->save();
        $this->catalogue->publish($a, $actor);

        return $a;
    }

    /**
     * The English words of a scenario (what translations depend on).
     *
     * @param  array<string, mixed>  $s
     * @return array<string, mixed>
     */
    private function english(array $s): array
    {
        return ['job' => $s['job']['customer'] ?? null, 'steps' => array_map(fn ($st) => [$st['id'], $st['prompt'], $st['why'], $st['hints'], $st['options'] ?? null, array_column($st['wrong'], 'message'), ...(($st['line'] ?? '') !== '' ? [$st['line']] : [])], (array) ($s['steps'] ?? []))];
    }

    /** @return array<string, mixed> */
    private function ask(string $system, string $prompt): array
    {
        try {
            return $this->ai->json($system, $prompt, 6000);
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['ai' => $e->getMessage()]);
        }
    }
}
