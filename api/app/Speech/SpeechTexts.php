<?php

declare(strict_types=1);

namespace App\Speech;

use App\Learning\LessonContent;
use App\Learning\ScenarioContent;
use App\Models\Activity;
use App\Models\AssessmentTask;

/**
 * What gets a voice (Sprints W2.2 and W2.4). Simulators: each step's instruction in the narrator's voice and each
 * customer line in the customer's voice. Lessons: every readable block, split into pieces the voice services
 * accept. Tests: each question and each choice on its own, because choices are shuffled per learner. Only
 * English and the translations an expert has reviewed (the ones learners see).
 */
final class SpeechTexts
{
    /** Longest piece sent to a voice service at once; longer text is split at sentence ends. */
    public const PIECE = 600;

    /** @return list<array{lang: string, text: string, gender: string}> */
    public static function forActivity(Activity $activity): array
    {
        return match ($activity->kind) {
            Activity::SCENARIO => self::scenario((array) $activity->content),
            Activity::LESSON => self::lesson((array) $activity->content),
            default => [],
        };
    }

    /** @return list<array{lang: string, text: string, gender: string}> */
    public static function forTest(AssessmentTask $task): array
    {
        if ($task->kind !== 'test') {
            return [];
        }
        $content = (array) $task->content;
        $out = [];
        foreach (self::langs($content) as $lang) {
            foreach (self::question($content, $lang) as $q) {
                foreach ([$q['prompt'], ...$q['options']] as $text) {
                    $out[] = ['lang' => $lang, 'text' => $text, 'gender' => 'female'];
                }
            }
        }

        return self::clean($out);
    }

    /**
     * One question in a language: its prompt and options (translation where reviewed, else English).
     *
     * @param  array<string, mixed>  $content
     * @return list<array{id: string, prompt: string, options: list<string>}>
     */
    public static function question(array $content, string $lang): array
    {
        $tr = $lang === 'en' ? [] : (array) ($content['i18n'][$lang] ?? []);

        return array_values(array_map(function ($q) use ($tr): array {
            $q = (array) $q;
            $t = (array) ($tr[$q['id'] ?? ''] ?? []);

            return ['id' => (string) ($q['id'] ?? ''), 'prompt' => (string) ($t['prompt'] ?? $q['prompt'] ?? ''), 'options' => array_values(array_map('strval', (array) ($t['options'] ?? $q['options'] ?? [])))];
        }, (array) ($content['questions'] ?? [])));
    }

    /**
     * The pieces to read for one lesson block, in order. Empty for blocks with nothing to say (a picture, a
     * "try it" button). A narration with its own recorded audio is left to that recording.
     *
     * @param  array<string, mixed>  $b
     * @return list<string>
     */
    public static function blockPieces(array $b): array
    {
        // An explainer is read scene by scene: one clip per caption, so the picture changes with the voice.
        if (($b['type'] ?? null) === 'explainer') {
            return array_values(array_map(fn ($c) => mb_substr(self::sentence(self::plain((string) $c)), 0, self::PIECE), (array) ($b['captions'] ?? [])));
        }
        $text = match ($b['type'] ?? null) {
            'text' => self::plain((string) ($b['body'] ?? '')),
            'keypoints' => implode(' ', array_map(fn ($i) => self::sentence(self::plain((string) $i)), (array) ($b['items'] ?? []))),
            'narration' => isset($b['audio_asset_id']) && $b['audio_asset_id'] ? '' : self::plain((string) ($b['script'] ?? '')),
            'video' => self::plain((string) ($b['text'] ?? '')),
            'avatar' => isset($b['video_asset_id']) && $b['video_asset_id'] ? '' : self::plain((string) ($b['script'] ?? '')),
            'check' => implode(' ', [self::sentence(self::plain((string) ($b['prompt'] ?? ''))), ...array_map(fn ($o) => self::sentence(self::plain((string) $o)), (array) ($b['options'] ?? []))]),
            // P3-1: each common mistake, then the right way and why.
            'mistakes' => implode(' ', array_map(fn ($w, $i) => implode(' ', array_filter([self::sentence(self::plain((string) $w)), self::sentence(self::plain((string) (((array) ($b['rights'] ?? []))[$i] ?? ''))), self::sentence(self::plain((string) (((array) ($b['whys'] ?? []))[$i] ?? '')))])), (array) ($b['wrongs'] ?? []), array_keys((array) ($b['wrongs'] ?? [])))),
            default => '',
        };

        return self::pieces($text);
    }

    /**
     * Splits text at sentence ends into pieces of at most PIECE characters (a very long sentence at spaces).
     *
     * @return list<string>
     */
    public static function pieces(string $text): array
    {
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');
        if ($text === '') {
            return [];
        }
        $out = [];
        $cur = '';
        foreach (preg_split('/(?<=[.!?…])\s+/u', $text) ?: [] as $sentence) {
            while (mb_strlen($sentence) > self::PIECE) {
                $cut = mb_strrpos(mb_substr($sentence, 0, self::PIECE), ' ') ?: self::PIECE;
                $out[] = $cur;
                $out[] = trim(mb_substr($sentence, 0, $cut));
                $cur = '';
                $sentence = trim(mb_substr($sentence, $cut));
            }
            if ($cur !== '' && mb_strlen($cur) + 1 + mb_strlen($sentence) > self::PIECE) {
                $out[] = $cur;
                $cur = $sentence;
            } else {
                $cur = $cur === '' ? $sentence : $cur.' '.$sentence;
            }
        }
        $out[] = $cur;

        return array_values(array_filter($out, fn (string $p) => $p !== ''));
    }

    /** Markdown and links to plain words a voice can read. */
    public static function plain(string $md): string
    {
        $t = preg_replace('/!\[[^\]]*\]\([^)]*\)/u', '', $md) ?? $md;            // pictures
        $t = preg_replace('/\[([^\]]+)\]\([^)]*\)/u', '$1', $t) ?? $t;           // links keep their words
        $t = preg_replace('/^\s{0,3}(#{1,6}|>|[-*+]|\d+[.)])\s+/mu', '', $t) ?? $t; // headings, quotes, list marks
        $t = preg_replace('/(\*\*|__|\*|_|`)/u', '', $t) ?? $t;                  // emphasis and code marks
        $t = preg_replace('/\R+/u', ' ', $t) ?? $t;

        return trim($t);
    }

    /**
     * @param  array<string, mixed>  $content
     * @return list<array{lang: string, text: string, gender: string}>
     */
    private static function scenario(array $content): array
    {
        $customer = in_array($content['voice'] ?? null, ['female', 'male'], true) ? (string) $content['voice'] : 'female';
        $out = [];
        foreach (self::langs($content) as $lang) {
            foreach ((array) (ScenarioContent::localise($content, $lang)['steps'] ?? []) as $step) {
                $out[] = ['lang' => $lang, 'text' => (string) ($step['prompt'] ?? ''), 'gender' => 'female'];
                $out[] = ['lang' => $lang, 'text' => (string) ($step['line'] ?? ''), 'gender' => $customer];
            }
        }

        return self::clean($out);
    }

    /**
     * @param  array<string, mixed>  $content
     * @return list<array{lang: string, text: string, gender: string}>
     */
    private static function lesson(array $content): array
    {
        $out = [];
        foreach (self::langs($content) as $lang) {
            foreach (LessonContent::localise($content, $lang) as $b) {
                if (($b['bank'] ?? false) === true) {
                    continue; // P3-1: bank questions are not read aloud in the lesson
                }
                foreach (self::blockPieces((array) $b) as $piece) {
                    $out[] = ['lang' => $lang, 'text' => $piece, 'gender' => 'female'];
                }
            }
        }

        return self::clean($out);
    }

    /**
     * @param  array<string, mixed>  $content
     * @return list<string>
     */
    private static function langs(array $content): array
    {
        return array_values(array_filter(Speech::LANGS, fn (string $l) => $l === 'en' || isset($content['review'][$l]['by'])));
    }

    private static function sentence(string $s): string
    {
        $s = trim($s);

        return $s === '' || preg_match('/[.!?…:]$/u', $s) === 1 ? $s : $s.'.';
    }

    /**
     * @param  list<array{lang: string, text: string, gender: string}>  $list
     * @return list<array{lang: string, text: string, gender: string}>
     */
    private static function clean(array $list): array
    {
        $seen = [];

        return array_values(array_filter($list, function (array $t) use (&$seen): bool {
            $k = $t['lang'].'|'.$t['gender'].'|'.$t['text'];
            if (trim($t['text']) === '' || isset($seen[$k])) {
                return false;
            }
            $seen[$k] = true;

            return true;
        }));
    }
}
