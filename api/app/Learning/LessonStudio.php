<?php

declare(strict_types=1);

namespace App\Learning;

use App\Ai\Claude;
use App\Audit\AuditLogger;
use App\Models\Activity;
use App\Models\ProgrammeVersion;
use App\Models\User;
use App\Programmes\Crosswalk;
use App\Programmes\PilotLive;
use App\Programmes\SourceExcerpts;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Course Studio (HQ). A lesson is edited as a draft:
 *   1. AI drafts it from the programme's outcomes (or an author writes it);
 *   2. AI drafts isiZulu, isiXhosa and Afrikaans translations;
 *   3. a subject expert marks each language as reviewed (content.review);
 *   4. it is published (content.publish): English must be reviewed; learners see only reviewed translations.
 * Any change to the text of a language clears that language's review.
 */
final class LessonStudio
{
    private const LANGUAGE_NAMES = ['zu' => 'isiZulu', 'xh' => 'isiXhosa', 'af' => 'Afrikaans'];

    public function __construct(
        private readonly Claude $ai,
        private readonly ActivityCatalogue $catalogue,
        private readonly AuditLogger $audit,
    ) {}

    /** @return array{blocks: list<array<string, mixed>>, i18n: array<string, mixed>, review: array<string, mixed>} */
    public static function draftOf(Activity $a): array
    {
        $d = $a->draft ?? $a->content;

        return ['blocks' => (array) ($d['blocks'] ?? []), 'i18n' => (array) ($d['i18n'] ?? []), 'review' => (array) ($d['review'] ?? [])];
    }

    /** @param array<string, mixed> $input */
    public function save(Activity $a, array $input, User $actor): Activity
    {
        $draft = self::draftOf($a);
        if (array_key_exists('blocks', $input)) {
            [$blocks] = LessonContent::clean($input['blocks']);
            $words = fn (array $all) => array_map(fn (array $x) => array_diff_key($x, ['video_asset_id' => 1, 'low_asset_id' => 1]), $all);
            if ($words($blocks) !== $words($draft['blocks'])) {
                $draft['review'] = []; // the English text changed: every language needs another look (a new video is not new text)
            }
            $draft['blocks'] = $blocks;
            $draft['i18n'] = LessonContent::cleanI18n($draft['i18n'], $blocks);
        }
        if (array_key_exists('i18n', $input)) {
            $new = LessonContent::cleanI18n($input['i18n'], $draft['blocks']);
            foreach (LessonContent::LOCALES as $loc) {
                if (($new[$loc] ?? []) !== ($draft['i18n'][$loc] ?? [])) {
                    unset($draft['review'][$loc]);
                }
            }
            $draft['i18n'] = $new;
        }
        $meta = array_intersect_key($input, array_flip(['title', 'summary', 'minutes', 'weight', 'required']));
        $a->fill($meta + ['draft' => $draft, 'draft_updated_at' => now(), 'updated_by' => $actor->id])->save();

        return $a;
    }

    /** Draft the lesson's English blocks from its linked outcomes. Only programme content is sent to the AI. */
    public function aiDraft(Activity $a, User $actor): Activity
    {
        $outcomes = DB::table('outcomes')->where('programme_version_id', $a->programme_version_id)->whereIn('code', $a->outcomeCodes())
            ->orderBy('position')->get(['code', 'statement', 'plain_words']);
        $programme = $a->version->programme;
        $codes = Activity::query()->where('programme_version_id', $a->programme_version_id)->where('kind', Activity::SCENARIO)->pluck('title', 'code');
        $system = PlainWords::AI_RULES.'You write short, practical lessons for South African learners on QCTO occupational programmes. Learners use cheap phones, '
            .'often on little data, and many read English as a second language: use plain words, short sentences, and real workplace examples from South Africa. '
            .'Never invent facts about laws or standards. The lesson itself takes 6 to 10 minutes; its question bank is practised later.';
        $prompt = "Programme: {$programme->title}\nLesson title: {$a->title}\nLesson aim: ".($a->summary ?? '')."\nOutcomes it must teach:\n"
            .$outcomes->map(fn ($o) => "- {$o->code}: {$o->statement}")->implode("\n")
            ."\nSimulators learners can try afterwards (code: title):\n".$codes->map(fn ($t, $c) => "- {$c}: {$t}")->implode("\n")
            // P3-1: a classroom lesson (explanation, demo, common mistakes, tips, recap) and a question bank for practice.
            ."\n\nReturn {\"blocks\": [...]}: a classroom lesson, in this order: one avatar (the presenter's friendly 2-3 sentence intro that starts with a real person and their problem, for example \"Thandi's PC works again. Now you tell her what happened.\"); "
            .'one explainer, the demo (3 to 5 scenes that show the idea or the task step by step, each a short caption with an icon from: '.implode(', ', LessonContent::ICONS).'); '
            .'one or two text blocks that explain; one mistakes block (3 to 5 common mistakes learners make here, each with the right way and why); '
            .'one keypoints block of practical tips, each with an example of exactly what to say or do (SL-3: no tip without an example); two check blocks (multiple choice, 3 or 4 options, answer = index of the correct option, explain = why); '
            .'one cards block as the recap (4 to 8 flashcards: a short question or term on the front, the answer on the back); if a listed simulator fits, a try block; '
            .'then a question bank: 10 more check blocks with "bank": true, spread across the outcomes and across easy, medium and hard, each about a different point. '
            .'Block shapes: {"type":"text","body":"..."} {"type":"keypoints","items":["..."],"examples":["the example for each item, same order"]} {"type":"narration","script":"..."} '
            .'{"type":"check","prompt":"...","options":["..."],"answer":0,"explain":"...","outcome":"code","bank":false} {"type":"try","activity_code":"..."} '
            .'{"type":"avatar","script":"...","presenter":"thandi"} {"type":"explainer","icons":["..."],"captions":["..."],"highlights":["one key word per scene"]} {"type":"cards","fronts":["..."],"backs":["..."]} '
            .'{"type":"mistakes","wrongs":["what learners do wrong"],"rights":["the right way"],"whys":["why it matters"]}. Do not use image or video blocks.';
        // SS-2: the provider's own guides for these outcomes, so the lesson follows the material learners are trained on.
        // U6-3: and its summative assessment and memo, so the question bank asks what the provider asks, each question
        // naming the page it tests; a bank question that names no page of the material is left out.
        $excerpts = app(SourceExcerpts::class)->for($programme->id, $outcomes, [...SourceExcerpts::LESSON_KINDS, 'assessment', 'memo'], 2600);
        $prompt .= SourceExcerpts::prompt($excerpts).($excerpts === [] ? '' : "\nFor the check blocks:".SourceExcerpts::CITE);
        $data = $this->ask($system, $prompt, 9000);
        $files = array_values(array_unique(array_column($excerpts, 'filename')));
        $raw = [];
        foreach ((array) ($data['blocks'] ?? []) as $b) {
            if (! is_array($b) || ! in_array($b['type'] ?? '', ['text', 'keypoints', 'narration', 'check', 'try', 'avatar', 'explainer', 'cards', 'mistakes'], true)) {
                continue;
            }
            if ($b['type'] === 'check' && $files !== []) {
                $b['source'] = SourceExcerpts::ref($b['source'] ?? null, $files);
                if ($b['source'] === null && ($b['bank'] ?? false) === true) {
                    continue;
                }
            }
            $raw[] = $b;
        }
        [$blocks] = LessonContent::clean($raw);
        if ($blocks === []) {
            throw ValidationException::withMessages(['ai' => 'The AI draft was empty. Try again.']);
        }
        $a = $this->save($a, ['blocks' => $blocks], $actor);
        $draft = self::draftOf($a);
        $draft['review']['en'] = ['ai' => true];
        $a->update(['draft' => $draft]);
        $this->audit->record('activities.ai_drafted', $a, null, ['blocks' => count($blocks)], $actor);

        return $a;
    }

    /**
     * 13 Dec 2026: the presenter's spoken intro for a lesson, written from the lesson itself (title, aim, outcomes
     * and the teaching text), about 30 to 40 seconds when spoken. Only lesson content is sent: no learner data.
     */
    public function avatarScript(Activity $a, string $presenter = 'thandi'): string
    {
        $outcomes = DB::table('outcomes')->where('programme_version_id', $a->programme_version_id)->whereIn('code', $a->outcomeCodes())
            ->orderBy('position')->pluck('statement');
        $teaching = collect(self::draftOf($a)['blocks'])->map(fn (array $b) => match ($b['type']) {
            'text' => (string) ($b['body'] ?? ''),
            'keypoints' => implode('; ', (array) ($b['items'] ?? [])),
            'narration' => (string) ($b['script'] ?? ''),
            'explainer' => implode(' ', (array) ($b['captions'] ?? [])),
            default => '',
        })->filter()->implode("\n");
        $name = ucfirst(in_array($presenter, LessonContent::PRESENTERS, true) ? $presenter : 'thandi');
        $system = "You are {$name}, a warm, encouraging South African workplace trainer who introduces short lessons on video for learners on QCTO occupational programmes. "
            .'Many learners read English as a second language: use plain words and short sentences that are easy to say aloud. '
            .'No headings, lists, emojis, stage directions or sound effects. Never invent facts about laws or standards.';
        $prompt = "Programme: {$a->version->programme->title}\nLesson: {$a->title}\nAim: ".($a->summary ?? '')
            ."\nOutcomes:\n".$outcomes->map(fn ($o) => "- {$o}")->implode("\n")
            ."\nWhat the lesson teaches:\n".mb_substr($teaching, 0, 4000)
            ."\n\nWrite what you say at the start of this lesson, 60 to 90 words: greet the learner and say your name once, say why this matters at work with one real South African example, "
            .'say what they will be able to do by the end, and invite them to start. Return {"script": "..."}.';
        $script = trim((string) ($this->ask($system, $prompt)['script'] ?? ''));
        if ($script === '') {
            throw ValidationException::withMessages(['ai' => 'The AI did not write a script. Try again.']);
        }

        return mb_substr(preg_replace('/\s+/', ' ', $script) ?? $script, 0, 1200);
    }

    /**
     * V-1: a full classroom video script for the lesson (8 to 12 minutes), written from the lesson, its outcomes and
     * the provider's own material: presenter opening, what you will learn, what it is, why it matters (a South African
     * example), the steps, a worked example, common mistakes, tips, a quick check (question and answer), the
     * presenter's recap, and "now practise it". Each scene is a slide (title and short points) and the words spoken.
     * Only lesson content is sent to the AI: no learner data.
     *
     * @return list<array<string, mixed>>
     */
    public function classroomScript(Activity $a, string $presenter = 'thandi'): array
    {
        $outcomes = DB::table('outcomes')->where('programme_version_id', $a->programme_version_id)->whereIn('code', $a->outcomeCodes())
            ->orderBy('position')->get(['code', 'statement', 'plain_words']);
        $programme = $a->version->programme;
        $teaching = collect(self::draftOf($a)['blocks'])->map(fn (array $b) => match ($b['type']) {
            'text' => (string) ($b['body'] ?? ''),
            'keypoints' => 'Tips: '.implode('; ', (array) ($b['items'] ?? [])),
            'narration', 'avatar' => (string) ($b['script'] ?? ''),
            'explainer' => 'Steps: '.implode(' ', (array) ($b['captions'] ?? [])),
            'mistakes' => 'Common mistakes: '.implode('; ', array_map(fn ($w, $r) => "{$w} (right way: {$r})", (array) ($b['wrongs'] ?? []), (array) ($b['rights'] ?? []))),
            'check' => ($b['bank'] ?? false) ? '' : 'Question: '.($b['prompt'] ?? ''),
            default => '',
        })->filter()->implode("\n");
        $sims = Activity::query()->where('programme_version_id', $a->programme_version_id)->where('kind', Activity::SCENARIO)->pluck('title', 'code');
        $name = ucfirst(in_array($presenter, LessonContent::PRESENTERS, true) ? $presenter : 'thandi');
        $system = "You are {$name}, a warm, experienced South African workplace trainer who teaches a full classroom lesson on video to learners on QCTO occupational programmes. "
            .'Many learners read English as a second language: plain words, short sentences that are easy to say aloud, real South African workplaces. '
            .'Never invent facts about laws or standards. No emojis, stage directions or sound effects in what is spoken.';
        $prompt = "Programme: {$programme->title}\nLesson: {$a->title}\nAim: ".($a->summary ?? '')
            ."\nOutcomes it must teach:\n".$outcomes->map(fn ($o) => "- {$o->code}: {$o->statement}")->implode("\n")
            ."\nWhat the lesson already teaches:\n".mb_substr($teaching, 0, 6000)
            ."\nSimulators learners can practise in (code: title):\n".$sims->map(fn ($t, $c) => "- {$c}: {$t}")->implode("\n")
            ."\n\nWrite the full classroom video for this lesson, 1100 to 1500 spoken words in total (about 8 to 11 minutes), as 11 to 14 scenes in this order:\n"
            ."1. presenter, layout title: greet, say your name once, why this lesson matters, what is coming (80-120 words). points: [\"{$programme->title}\"]. This is the only scene with the presenter on camera.\n"
            .'2. slide, bullets: what you will be able to do (4-5 points).'."\n"
            .'3-4. slides: what it is, explained simply (bullets, points with short details).'."\n"
            .'5. slide, bullets: why it matters at work, with one real South African workplace story.'."\n"
            .'6. slide, steps: how to do it, step by step (4-6 steps).'."\n"
            .'7. slide, steps: a worked example of a real job from start to finish.'."\n"
            .'8. slide, mistakes: 4-5 common mistakes (points = the mistake, details = the right way).'."\n"
            .'9. slide, bullets: tips from the workplace (4-5).'."\n"
            .'10. slide, check: a quick-check question as the title, 3 options as points, answer = index of the right one; in say, read the question and options and ask them to pause and think (stop there).'."\n"
            .'11. slide, check: the same question, title and points and answer again; in say, give the answer and explain why.'."\n"
            .'12. slide, bullets, title "Key points": recap the key points in plain words (4-5 points; say 80-120 words).'."\n"
            .'13. slide, title, title "Thank you": thank the learner, name the best simulator from the list to practise in (if one fits) and what to do in it, and say goodbye.'."\n"
            .'Slides show only short words (title up to 60 characters, points up to 90, details up to 90); the full explanation is in say, which talks over the slide in a natural teaching voice, 80 to 160 words per slide. '
            .'Every slide also gets "picture": 3 to 6 plain English words to find a real photo for it in a stock photo library, showing the real thing (people at work, the tool or the part), not an idea (e.g. "technician wearing antistatic wrist strap", "RAM module in motherboard slot"). '
            .'Return {"scenes":[{"kind":"presenter|slide","layout":"title|bullets|steps|mistakes|check","title":"...","points":["..."],"details":["..."],"answer":0,"say":"...","picture":"..."}]}.';
        $prompt .= SourceExcerpts::prompt(app(SourceExcerpts::class)->for($programme->id, $outcomes, SourceExcerpts::LESSON_KINDS));
        $scenes = LessonContent::cleanScenes($this->ask($system, $prompt, 9000)['scenes'] ?? []);
        if (count($scenes) < 4) {
            throw ValidationException::withMessages(['ai' => 'The AI did not write a full classroom script. Try again.']);
        }

        return $scenes;
    }

    /**
     * V-1/V-2: writes the classroom script with AI and puts it in the lesson's classroom block (made after the
     * presenter intro when there is none). The lesson is saved as a draft; in a pilot programme a live lesson is
     * published again so the script is kept with it.
     */
    public function writeClassroom(Activity $a, string $presenter, User $actor): Activity
    {
        $scenes = $this->classroomScript($a, $presenter);
        $blocks = self::draftOf($a)['blocks'];
        $at = collect($blocks)->search(fn (array $b) => $b['type'] === 'classroom');
        if ($at === false) {
            $after = collect($blocks)->search(fn (array $b) => $b['type'] === 'avatar');
            array_splice($blocks, $after === false ? 0 : $after + 1, 0, [['id' => Str::lower(Str::random(8)), 'type' => 'classroom', 'presenter' => $presenter, 'scenes' => $scenes, 'video_asset_id' => null]]);
        } else {
            $blocks[$at] = ['scenes' => $scenes, 'presenter' => $presenter] + $blocks[$at];
        }
        $saved = $this->save($a, ['blocks' => $blocks], $actor);
        $this->audit->record('activities.classroom_script_drafted', $saved, null, ['scenes' => count($scenes)], $actor);

        return $saved;
    }

    /**
     * Draft translations of the current English text. They are marked as AI drafts until reviewed.
     *
     * @param  list<string>  $locales
     */
    public function aiTranslate(Activity $a, array $locales, User $actor): Activity
    {
        $draft = self::draftOf($a);
        $source = [];
        foreach ($draft['blocks'] as $b) {
            $fields = array_intersect_key($b, array_flip(LessonContent::TEXT_FIELDS[$b['type']]));
            if ($fields !== []) {
                $source[$b['id']] = $fields;
            }
        }
        if ($source === []) {
            throw ValidationException::withMessages(['ai' => 'Write the English lesson first.']);
        }
        foreach (array_intersect($locales, LessonContent::LOCALES) as $loc) {
            $data = $this->ask(
                'You translate short workplace training lessons for South African learners. Use everyday, natural '.self::LANGUAGE_NAMES[$loc]
                .' as spoken today, not formal or archaic language. Keep technical terms that workers really use in English (for example RAM, Wi-Fi, ticket) in English. Keep the same meaning and the same number of list items.',
                'Translate every value into '.self::LANGUAGE_NAMES[$loc].". Keep the keys and structure exactly.\n".json_encode(['blocks' => $source], JSON_UNESCAPED_UNICODE),
            );
            $draft['i18n'][$loc] = (array) ($data['blocks'] ?? []);
            $draft['i18n'] = LessonContent::cleanI18n($draft['i18n'], $draft['blocks']);
            $draft['review'][$loc] = ['ai' => true];
        }
        $a->update(['draft' => $draft, 'draft_updated_at' => now()]);
        $this->audit->record('activities.ai_translated', $a, null, ['locales' => $locales], $actor);

        return $a;
    }

    /** A subject expert marks a language as reviewed (or takes it back). */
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
        $a->update(['draft' => $draft]);
        $this->audit->record($reviewed ? 'activities.reviewed' : 'activities.review_withdrawn', $a, null, ['locale' => $locale], $actor);
        // Pilot go-live: the lesson is already live, so an expert's review of its review copy takes effect at once.
        if ($live) {
            try {
                $this->publish($a->refresh(), $actor);
            } catch (ValidationException) {
                $a->update(['draft' => (array) $a->draft + ['live' => true]]);
            }
        }

        return $a;
    }

    /** Publish the draft. Learners get only the languages a subject expert has reviewed. */
    public function publish(Activity $a, User $actor): Activity
    {
        $draft = self::draftOf($a);
        [$blocks, $problems] = LessonContent::clean($draft['blocks']);
        $reviewed = fn (string $l) => isset($draft['review'][$l]['by']);
        $pilot = PilotLive::allows($a);
        if (! $reviewed('en') && ! $pilot) {
            $problems[] = 'A subject expert must review the English lesson before it is published.';
        }
        foreach ($blocks as $b) {
            if ($b['type'] === 'try' && ! Activity::query()->where('programme_version_id', $a->programme_version_id)->where('code', $b['activity_code'])->where('kind', Activity::SCENARIO)->exists()) {
                $problems[] = "The simulator {$b['activity_code']} does not exist in this programme.";
            }
        }
        if ($problems !== []) {
            throw ValidationException::withMessages(['publish' => $problems]);
        }
        // Every translation is kept (so review can continue); learners see only reviewed ones (LessonContent::localise).
        $content = ['blocks' => $blocks, 'i18n' => $draft['i18n'], 'review' => $draft['review']];
        $changed = $content !== $a->content;
        // Pilot go-live: an unreviewed lesson keeps its draft, so it stays in the experts' review queue.
        $a->fill(['content' => $content, 'draft' => $reviewed('en') ? null : $draft + ['live' => true], 'content_version' => $a->status === Activity::PUBLISHED && $changed ? $a->content_version + 1 : $a->content_version])->save();
        $this->catalogue->publish($a, $actor);

        return $a;
    }

    /** @return array<string, mixed> */
    private function ask(string $system, string $prompt, int $maxTokens = 4000): array
    {
        try {
            return $this->ai->json($system, $prompt, $maxTokens);
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['ai' => $e->getMessage()]);
        }
    }

    /**
     * When a new programme version is published, its lessons and scenarios carry forward, keeping links only to
     * outcomes that still exist. Learners on the old version keep the old copies.
     */
    public static function carryForward(ProgrammeVersion $from, ProgrammeVersion $to): int
    {
        $n = 0;
        foreach (Activity::query()->where('programme_version_id', $from->id)->where('status', '<>', 'retired')->get() as $old) {
            if (Activity::query()->where('programme_version_id', $to->id)->where('code', $old->code)->exists()) {
                continue;
            }
            // C6c: links the new version has are kept, plus confirmed crosswalk links; the other codes stay as sources.
            $codes = array_values(array_unique(array_merge((array) $old->source_outcomes, $old->outcomeCodes())));
            $copy = $old->replicate();
            $copy->programme_version_id = $to->id;
            $copy->source_outcomes = Crosswalk::sourcesFor($to, $codes);
            $copy->save();
            DB::table('activity_outcomes')->insert(array_map(fn ($c) => ['activity_id' => $copy->id, 'outcome_code' => $c], Crosswalk::linksFor($to, $codes)));
            $n++;
        }
        Crosswalk::syncCoverage($to);

        return $n;
    }
}
