<?php

declare(strict_types=1);

namespace App\Speech;

use App\Learning\ScenarioContent;
use App\Models\Activity;

/**
 * What gets a voice in an activity (Sprint W2.2): each step's instruction, in the narrator's voice, and each
 * customer line, in the customer's voice. Only English and the translations an expert has reviewed (the ones
 * learners see). Lessons follow in W2.4.
 */
final class SpeechTexts
{
    /** @return list<array{lang: string, text: string, gender: string}> */
    public static function forActivity(Activity $activity): array
    {
        if ($activity->kind !== Activity::SCENARIO) {
            return [];
        }
        $content = (array) $activity->content;
        $customer = in_array($content['voice'] ?? null, ['female', 'male'], true) ? (string) $content['voice'] : 'female';
        $out = [];
        foreach (Speech::LANGS as $lang) {
            if ($lang !== 'en' && ! isset($content['review'][$lang]['by'])) {
                continue;
            }
            foreach ((array) (ScenarioContent::localise($content, $lang)['steps'] ?? []) as $step) {
                $out[] = ['lang' => $lang, 'text' => (string) ($step['prompt'] ?? ''), 'gender' => 'female'];
                if (($step['line'] ?? '') !== '') {
                    $out[] = ['lang' => $lang, 'text' => (string) $step['line'], 'gender' => $customer];
                }
            }
        }

        return array_values(array_filter($out, fn (array $t) => $t['text'] !== ''));
    }
}
