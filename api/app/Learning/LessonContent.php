<?php

declare(strict_types=1);

namespace App\Learning;

use App\Programmes\SourceExcerpts;
use Illuminate\Support\Str;

/**
 * The shape of a lesson: short blocks that work on a small phone screen and on little data.
 *
 *   text       {body}                       short paragraph (simple Markdown: **bold**, lists)
 *   keypoints  {items[]}                    up to 6 key points
 *   image      {asset_id, alt}              picture with a description (read aloud for low-literacy learners)
 *   narration  {script, audio_asset_id?}    what the narrator says; audio is optional
 *   video      {asset_id, low_asset_id?, text}  optional avatar or demo video; text is the alternative on data saver
 *   check      {prompt, options[], answer, explain, hint?, outcome?}  a quick question that feeds progress; a wrong
 *                                       first answer gets the hint and one more try ("Fix it")
 *   try        {activity_code}              "try it in the simulator"
 *   explainer  {icons[], captions[], highlights[]}  W4: an animated explainer, up to 6 scenes drawn on the phone
 *                                       (an icon from the library, a caption read aloud, an optional highlight word)
 *   avatar     {script, presenter, video_asset_id?, low_asset_id?}  W4: the presenter's intro; a real avatar video
 *                                       when HQ has made one, otherwise the animated narrator speaks the script
 *   cards      {fronts[], backs[]}          W4: flashcards for spaced review (check blocks also become cards)
 *   mistakes   {wrongs[], rights[], whys[]} P3-1: common mistakes, each with the right way and why (up to 6)
 *
 * P3-1 classroom lessons: explanation, demo (explainer), common mistakes, tips (keypoints), recap (cards), and a
 * question bank: check blocks marked `bank` are not shown in the lesson; they feed the unit's practice tests and
 * recaps (and P5's mastery quizzes), so each topic has many questions without making the lesson long.
 *
 * Translations are stored per language as {blockId: {field: text}}; only text fields can be translated.
 */
final class LessonContent
{
    public const TYPES = ['text', 'keypoints', 'image', 'narration', 'video', 'check', 'try', 'explainer', 'avatar', 'cards', 'mistakes', 'classroom'];

    /** V-1: a classroom video's scenes: the presenter on camera, or a slide the presenter's voice talks over. */
    public const SCENE_KINDS = ['presenter', 'slide'];

    public const SCENE_LAYOUTS = ['title', 'bullets', 'steps', 'mistakes', 'check'];

    public const MAX_SCENES = 16;

    /** The explainer's picture library (drawn on the phone; keep in step with packages/core/src/explainer.ts). */
    public const ICONS = ['tool', 'screwdriver', 'phone', 'laptop', 'monitor', 'printer', 'network', 'server', 'cloud', 'lock', 'shield', 'warning', 'fire', 'plug', 'battery', 'bolt', 'chip', 'drone', 'robot', 'code', 'bug', 'chart', 'database', 'headset', 'chat', 'person', 'team', 'customer', 'clock', 'calendar', 'money', 'receipt', 'checklist', 'ticket', 'mail', 'idea', 'check', 'cross', 'search', 'gear', 'recycle', 'glove', 'goggles', 'map', 'wind', 'star', 'rocket', 'handshake'];

    public const PRESENTERS = ['thandi', 'sipho'];

    /** Translatable fields per block type. */
    public const TEXT_FIELDS = [
        'text' => ['body'], 'keypoints' => ['items', 'examples'], 'image' => ['alt'], 'narration' => ['script'],
        'video' => ['text'], 'check' => ['prompt', 'options', 'explain', 'hint'], 'try' => [],
        'explainer' => ['captions', 'highlights'], 'avatar' => ['script'], 'cards' => ['fronts', 'backs'],
        'mistakes' => ['wrongs', 'rights', 'whys'], 'classroom' => [],
    ];

    public const LOCALES = ['zu', 'xh', 'af'];

    /** P3-1: room for a question bank (about 20 bank checks) besides the lesson itself. */
    public const MAX_BLOCKS = 60;

    /**
     * V-1: a classroom video's scenes, cleaned: kind, layout, title, up to 6 points (with optional details) and the
     * words spoken. A check slide keeps which point is the right answer.
     *
     * @return list<array{kind: string, layout: string, title: string, points: list<string>, details: list<string>, say: string, answer?: int, picture?: string}>
     */
    public static function cleanScenes(mixed $scenes): array
    {
        $out = [];
        foreach (array_slice(is_array($scenes) ? array_values($scenes) : [], 0, self::MAX_SCENES) as $x) {
            if (! is_array($x)) {
                continue;
            }
            $say = mb_substr(trim((string) preg_replace('/\s+/', ' ', (string) ($x['say'] ?? ''))), 0, 2000);
            $title = mb_substr(trim((string) ($x['title'] ?? '')), 0, 90);
            if ($say === '' || $title === '') {
                continue;
            }
            $points = array_values(array_filter(array_map(fn ($p) => mb_substr(trim((string) $p), 0, 120), array_slice((array) ($x['points'] ?? []), 0, 6)), fn ($p) => $p !== ''));
            $details = array_map(fn ($i) => mb_substr(trim((string) (((array) ($x['details'] ?? []))[$i] ?? '')), 0, 120), array_keys($points));
            $kind = in_array($x['kind'] ?? '', self::SCENE_KINDS, true) ? (string) $x['kind'] : 'slide';
            $layout = in_array($x['layout'] ?? '', self::SCENE_LAYOUTS, true) ? (string) $x['layout'] : ($kind === 'presenter' ? 'title' : 'bullets');
            $scene = ['kind' => $kind, 'layout' => $layout, 'title' => $title, 'points' => $points, 'details' => $details, 'say' => $say];
            // V-3: words to find the slide's picture (a stock photo, or an AI picture when stock has none).
            $picture = mb_substr(trim((string) ($x['picture'] ?? '')), 0, 80);
            $picture !== '' && $kind === 'slide' && $scene['picture'] = $picture;
            if ($layout === 'check') {
                $scene['answer'] = max(0, min(count($points) - 1, (int) ($x['answer'] ?? 0)));
            }
            $out[] = $scene;
        }

        return $out;
    }

    /**
     * Normalise blocks and list what is wrong (for saving a draft, problems are allowed; for publishing, not).
     *
     * @return array{0: list<array<string, mixed>>, 1: list<string>}
     */
    public static function clean(mixed $blocks): array
    {
        $out = [];
        $problems = [];
        foreach (array_slice(is_array($blocks) ? array_values($blocks) : [], 0, self::MAX_BLOCKS) as $i => $b) {
            if (! is_array($b) || ! in_array($b['type'] ?? null, self::TYPES, true)) {
                $problems[] = 'Block '.($i + 1).' has an unknown type.';

                continue;
            }
            $n = $i + 1;
            $s = fn (string $k, int $max) => mb_substr(trim((string) ($b[$k] ?? '')), 0, $max);
            $id = preg_match('/^[a-z0-9]{6,12}$/', (string) ($b['id'] ?? '')) === 1 ? (string) $b['id'] : Str::lower(Str::random(8));
            $block = ['id' => $id, 'type' => $b['type']];
            switch ($b['type']) {
                case 'text':
                    $block['body'] = $s('body', 1500);
                    $block['body'] === '' && $problems[] = "Block {$n}: write the text.";
                    break;
                case 'keypoints':
                    $block['items'] = array_values(array_filter(array_map(fn ($x) => mb_substr(trim((string) $x), 0, 140), array_slice((array) ($b['items'] ?? []), 0, 6)), fn ($x) => $x !== ''));
                    $block['items'] === [] && $problems[] = "Block {$n}: add at least one key point.";
                    // SL-3: an example per point (what to say or do), kept only when there is at least one.
                    $examples = array_map(fn ($i) => mb_substr(trim((string) (((array) ($b['examples'] ?? []))[$i] ?? '')), 0, 200), array_keys($block['items']));
                    array_filter($examples, fn ($x) => $x !== '') === [] || $block['examples'] = $examples;
                    break;
                case 'image':
                    $block['asset_id'] = (string) ($b['asset_id'] ?? '');
                    $block['alt'] = $s('alt', 300);
                    ($block['asset_id'] === '' || $block['alt'] === '') && $problems[] = "Block {$n}: choose a picture and describe it.";
                    break;
                case 'narration':
                    $block['script'] = $s('script', 1200);
                    $block['audio_asset_id'] = isset($b['audio_asset_id']) && $b['audio_asset_id'] !== '' ? (string) $b['audio_asset_id'] : null;
                    $block['script'] === '' && $problems[] = "Block {$n}: write what the narrator says.";
                    break;
                case 'video':
                    $block['asset_id'] = (string) ($b['asset_id'] ?? '');
                    $block['low_asset_id'] = isset($b['low_asset_id']) && $b['low_asset_id'] !== '' ? (string) $b['low_asset_id'] : null;
                    $block['text'] = $s('text', 1500);
                    ($block['asset_id'] === '' || $block['text'] === '') && $problems[] = "Block {$n}: upload the video and write the text shown on data saver.";
                    break;
                case 'check':
                    $block['prompt'] = $s('prompt', 300);
                    $block['options'] = array_values(array_map(fn ($x) => mb_substr(trim((string) $x), 0, 200), array_slice((array) ($b['options'] ?? []), 0, 5)));
                    $block['answer'] = (int) ($b['answer'] ?? -1);
                    $block['explain'] = $s('explain', 500);
                    $block['hint'] = $s('hint', 200); // optional: shown after a wrong first answer, before one more try
                    $block['outcome'] = isset($b['outcome']) && $b['outcome'] !== '' ? (string) $b['outcome'] : null;
                    // P3-1: a bank question is not shown in the lesson; it feeds practice tests and recaps.
                    ($b['bank'] ?? false) === true && $block['bank'] = true;
                    // U6-3: where the question comes from in the learners' own material.
                    ($ref = SourceExcerpts::ref($b['source'] ?? null)) !== null && $block['source'] = $ref;
                    if ($block['prompt'] === '' || count(array_filter($block['options'], fn ($o) => $o !== '')) < 2 || ! array_key_exists($block['answer'], $block['options']) || $block['options'][$block['answer']] === '' || $block['explain'] === '') {
                        $problems[] = "Block {$n}: a check needs a question, at least two answers, the right one marked, and why it is right.";
                    }
                    break;
                case 'try':
                    $block['activity_code'] = $s('activity_code', 30);
                    $block['activity_code'] === '' && $problems[] = "Block {$n}: choose the simulator to try.";
                    break;
                case 'explainer':
                    $caps = array_slice(array_map(fn ($x) => mb_substr(trim((string) $x), 0, 200), (array) ($b['captions'] ?? [])), 0, 6);
                    $block['captions'] = array_values($caps);
                    $block['icons'] = array_map(fn ($i) => in_array(($v = (string) (((array) ($b['icons'] ?? []))[$i] ?? '')), self::ICONS, true) ? $v : 'idea', array_keys($caps));
                    $block['highlights'] = array_map(fn ($i) => mb_substr(trim((string) (((array) ($b['highlights'] ?? []))[$i] ?? '')), 0, 40), array_keys($caps));
                    (count(array_filter($caps, fn ($c) => $c !== '')) < 2 || in_array('', $caps, true)) && $problems[] = "Block {$n}: an explainer needs 2 to 6 scenes, each with a caption.";
                    break;
                case 'avatar':
                    $block['script'] = $s('script', 900);
                    $block['presenter'] = in_array($b['presenter'] ?? '', self::PRESENTERS, true) ? (string) $b['presenter'] : 'thandi';
                    $block['video_asset_id'] = isset($b['video_asset_id']) && $b['video_asset_id'] !== '' ? (string) $b['video_asset_id'] : null;
                    $block['low_asset_id'] = isset($b['low_asset_id']) && $b['low_asset_id'] !== '' ? (string) $b['low_asset_id'] : null;
                    $block['script'] === '' && $problems[] = "Block {$n}: write what the presenter says.";
                    break;
                case 'classroom':
                    $block['presenter'] = in_array($b['presenter'] ?? '', self::PRESENTERS, true) ? (string) $b['presenter'] : 'thandi';
                    $block['scenes'] = self::cleanScenes($b['scenes'] ?? []);
                    $block['video_asset_id'] = isset($b['video_asset_id']) && $b['video_asset_id'] !== '' ? (string) $b['video_asset_id'] : null;
                    $block['seconds'] = isset($b['seconds']) ? max(0, (int) $b['seconds']) : null;
                    // V-2: a low-data copy (360p) for data saver, and captions (WebVTT).
                    $block['low_asset_id'] = isset($b['low_asset_id']) && $b['low_asset_id'] !== '' ? (string) $b['low_asset_id'] : null;
                    $block['captions_asset_id'] = isset($b['captions_asset_id']) && $b['captions_asset_id'] !== '' ? (string) $b['captions_asset_id'] : null;
                    $block['scenes'] === [] && $problems[] = "Block {$n}: a classroom video needs its script (use Write with AI).";
                    break;
                case 'cards':
                    $fronts = array_slice(array_map(fn ($x) => mb_substr(trim((string) $x), 0, 200), (array) ($b['fronts'] ?? [])), 0, 12);
                    $block['fronts'] = array_values($fronts);
                    $block['backs'] = array_map(fn ($i) => mb_substr(trim((string) (((array) ($b['backs'] ?? []))[$i] ?? '')), 0, 300), array_keys($fronts));
                    ($fronts === [] || in_array('', $block['fronts'], true) || in_array('', $block['backs'], true)) && $problems[] = "Block {$n}: every card needs a front and a back.";
                    break;
                case 'mistakes':
                    $wrongs = array_slice(array_map(fn ($x) => mb_substr(trim((string) $x), 0, 200), (array) ($b['wrongs'] ?? [])), 0, 6);
                    $block['wrongs'] = array_values($wrongs);
                    $block['rights'] = array_map(fn ($i) => mb_substr(trim((string) (((array) ($b['rights'] ?? []))[$i] ?? '')), 0, 200), array_keys($wrongs));
                    $block['whys'] = array_map(fn ($i) => mb_substr(trim((string) (((array) ($b['whys'] ?? []))[$i] ?? '')), 0, 300), array_keys($wrongs));
                    ($wrongs === [] || in_array('', $block['wrongs'], true) || in_array('', $block['rights'], true)) && $problems[] = "Block {$n}: every mistake needs the right way too.";
                    break;
            }
            $out[] = $block;
        }
        if ($out === []) {
            $problems[] = 'Add at least one block.';
        }

        return [$out, $problems];
    }

    /**
     * Keep only translations of existing blocks' text fields.
     *
     * @param  list<array<string, mixed>>  $blocks
     * @return array<string, array<string, array<string, mixed>>>
     */
    public static function cleanI18n(mixed $i18n, array $blocks): array
    {
        $byId = [];
        foreach ($blocks as $b) {
            $byId[$b['id']] = self::TEXT_FIELDS[$b['type']];
        }
        $out = [];
        foreach (self::LOCALES as $loc) {
            foreach ((array) (((array) $i18n)[$loc] ?? []) as $id => $fields) {
                foreach ((array) $fields as $field => $value) {
                    if (in_array($field, $byId[$id] ?? [], true)) {
                        $out[$loc][$id][$field] = is_array($value) ? array_values(array_map(fn ($x) => mb_substr((string) $x, 0, 300), $value)) : mb_substr((string) $value, 0, 1500);
                    }
                }
            }
        }

        return $out;
    }

    /**
     * The text a learner sees in a language: the translation if a subject expert has reviewed it, otherwise English.
     *
     * @param  array<string, mixed>  $content
     * @return list<array<string, mixed>>
     */
    public static function localise(array $content, string $locale): array
    {
        $blocks = $content['blocks'] ?? [];
        $tr = isset($content['review'][$locale]['by']) ? ($content['i18n'][$locale] ?? []) : [];

        return array_map(fn (array $b) => array_merge($b, array_intersect_key((array) ($tr[$b['id']] ?? []), array_flip(self::TEXT_FIELDS[$b['type']] ?? []))), $blocks);
    }
}
