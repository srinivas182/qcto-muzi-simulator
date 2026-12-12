<?php

declare(strict_types=1);

namespace App\Learning;

use App\Ai\Claude;
use App\Models\Activity;
use App\Models\DutyArea;
use App\Models\Enrolment;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Sprint J1: "Ask the coach" in lessons, practice tests and recaps. Answers the learner's question about the
 * material in front of them, in their language, briefly, and stays on the course. Never used in real assessments
 * (the test screens don't offer it). Only the material and the question go to the AI: no name, no ID. Questions are
 * not stored, only a daily count per learner.
 */
final class LearnCoach
{
    public const DAILY = 30;

    private const LANGUAGES = ['en' => 'English', 'zu' => 'isiZulu', 'xh' => 'isiXhosa', 'af' => 'Afrikaans'];

    public function __construct(private readonly Claude $ai) {}

    /**
     * @return array{answer: string, left: int}
     */
    public function ask(Enrolment $e, string $question, ?Activity $lesson, ?int $unit, string $locale): array
    {
        if (! $this->ai->configured()) {
            throw new RuntimeException('The coach is not available right now.');
        }
        $key = 'coach:'.$e->id.':'.now()->toDateString();
        $used = (int) Cache::get($key, 0);
        if ($used >= self::DAILY) {
            return ['answer' => '', 'left' => 0];
        }
        $material = $this->material($e, $lesson, $unit);
        $language = self::LANGUAGES[$locale] ?? 'English';
        $data = $this->ai->json(
            'You are a friendly coach for South African learners on a workplace IT technical support programme. Answer the learner\'s question '
            .'using the course material given, in simple '.$language.' (short sentences, everyday words), in at most 120 words. Explain why, and give a '
            .'tiny real-workplace example where it helps. If the question is not about the course or IT support work, say kindly that you can only help with this course. '
            .'Never write anything unsafe. Do not invent facts beyond common IT knowledge.',
            "Course material:\n".$material."\n\nLearner's question: ".Str::limit($question, 500, '')
            ."\n\nReturn {\"answer\":\"...\"}.",
            700,
        );
        Cache::put($key, $used + 1, now()->endOfDay());
        $answer = trim((string) ($data['answer'] ?? ''));
        if ($answer === '') {
            throw new RuntimeException('The coach could not answer. Try asking in a different way.');
        }

        return ['answer' => Str::limit($answer, 1500, '…'), 'left' => self::DAILY - $used - 1];
    }

    /** The material in front of the learner: the lesson's text, or the unit's outcomes and lesson summaries. */
    private function material(Enrolment $e, ?Activity $lesson, ?int $unit): string
    {
        if ($lesson !== null) {
            $parts = collect(LessonContent::localise($lesson->content ?? [], 'en'))->map(fn ($b) => match ($b['type'] ?? '') {
                'text' => (string) ($b['body'] ?? ''),
                'video' => (string) ($b['text'] ?? ''),
                'keypoints' => implode('; ', array_map('strval', (array) ($b['items'] ?? []))),
                'avatar', 'narration' => (string) ($b['script'] ?? ''),
                'check' => 'Question: '.($b['prompt'] ?? '').' Explanation: '.($b['explain'] ?? ''),
                default => '',
            })->filter()->implode("\n");

            return Str::limit("Lesson: {$lesson->title}\n".$parts, 12000, '');
        }
        $area = $unit === null ? null : DutyArea::query()->where('programme_version_id', $e->programme_version_id)->where('number', $unit)->with('outcomes')->first();
        if ($area === null) {
            return 'Programme: '.$e->programme->title;
        }
        $codes = $area->outcomes->pluck('code')->all();
        $lessons = Progress::activities($e)->where('kind', Activity::LESSON)->filter(fn (Activity $a) => array_intersect($a->outcomeCodes(), $codes) !== []);

        return Str::limit("Unit: {$area->title}\nOutcomes:\n- ".$area->outcomes->pluck('statement')->implode("\n- ")
            ."\nLessons:\n- ".$lessons->map(fn (Activity $a) => $a->title.': '.$a->summary)->implode("\n- "), 12000, '');
    }
}
