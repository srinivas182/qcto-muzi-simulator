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
     * U1-3 "Ask about this lesson": in a lesson the answer comes from the lesson's own text only. Without the AI key (or
     * when the AI is down) the coach still answers in a lesson, with the lesson's passages that match the question
     * (source "lesson"; an empty answer means the lesson doesn't cover it).
     *
     * @return array{answer: string, left: int, source: 'ai'|'lesson'}
     */
    public function ask(Enrolment $e, string $question, ?Activity $lesson, ?int $unit, string $locale): array
    {
        $key = 'coach:'.$e->id.':'.now()->toDateString();
        $used = (int) Cache::get($key, 0);
        if ($used >= self::DAILY) {
            return ['answer' => '', 'left' => 0, 'source' => 'ai'];
        }
        if (! $this->ai->configured()) {
            if ($lesson === null) {
                throw new RuntimeException('The coach is not available right now.');
            }
            Cache::put($key, $used + 1, now()->endOfDay());

            return ['answer' => self::passages($this->material($e, $lesson, null), $question), 'left' => self::DAILY - $used - 1, 'source' => 'lesson'];
        }
        $material = $this->material($e, $lesson, $unit);
        $language = self::LANGUAGES[$locale] ?? 'English';
        $scope = $lesson !== null
            ? 'Answer ONLY from the lesson text given. If the lesson does not cover the question, say so in one sentence and suggest asking the trainer. '
            : 'Answer using the course material given. Do not invent facts beyond common knowledge of the occupation. ';
        try {
            $data = $this->ai->json(
                'You are a friendly coach for South African learners on the occupational programme "'.Str::limit((string) $e->programme->title, 120, '').'". Answer the learner\'s question '
                .'in simple '.$language.' (short sentences, everyday words), in at most 120 words. Explain why, and give a tiny real-workplace example where it helps. '
                .$scope.'If the question is not about the course, say kindly that you can only help with this course. Never write anything unsafe.',
                "Course material:\n".$material."\n\nLearner's question: ".Str::limit($question, 500, '')
                ."\n\nReturn {\"answer\":\"...\"}.",
                700,
            );
        } catch (RuntimeException $ex) {
            if ($lesson === null) {
                throw $ex;
            }
            $data = null; // the AI is down: answer from the lesson's passages instead
        }
        Cache::put($key, $used + 1, now()->endOfDay());
        if ($data === null) {
            return ['answer' => self::passages($material, $question), 'left' => self::DAILY - $used - 1, 'source' => 'lesson'];
        }
        $answer = trim((string) ($data['answer'] ?? ''));
        if ($answer === '') {
            throw new RuntimeException('The coach could not answer. Try asking in a different way.');
        }

        return ['answer' => Str::limit($answer, 1500, '…'), 'left' => self::DAILY - $used - 1, 'source' => 'ai'];
    }

    private const STOP = ['the', 'and', 'for', 'are', 'what', 'why', 'how', 'when', 'where', 'who', 'which', 'does', 'did', 'can', 'you', 'your', 'with', 'this', 'that',
        'from', 'into', 'have', 'has', 'was', 'were', 'will', 'should', 'would', 'could', 'about', 'there', 'their', 'they', 'them', 'then', 'than', 'its', 'not', 'but', 'any', 'all'];

    /**
     * U1-3: the lesson passage (sentence) that shares the most words with the question (two when they tie); empty
     * when none do. No AI: the words are the lesson's own.
     */
    public static function passages(string $material, string $question): string
    {
        $words = static fn (string $t): array => array_values(array_unique(array_filter(
            preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($t)) ?: [],
            fn (string $w) => mb_strlen($w) >= 3 && ! in_array($w, self::STOP, true),
        )));
        $asked = $words($question);
        if ($asked === []) {
            return '';
        }
        $pieces = [];
        foreach (preg_split('/\n+/', $material) ?: [] as $para) {
            foreach (preg_split('/(?<=[.!?])\s+(?=[A-Z0-9])/u', trim($para)) ?: [] as $sentence) {
                $sentence = trim($sentence);
                if (mb_strlen($sentence) >= 20 && ! str_starts_with($sentence, 'Lesson: ')) {
                    $pieces[] = $sentence;
                }
            }
        }
        $scored = [];
        foreach ($pieces as $i => $p) {
            $hit = count(array_intersect($asked, $words($p)));
            $hit > 0 && $scored[] = [$hit, $i, $p];
        }
        usort($scored, fn ($a, $b) => $b[0] <=> $a[0] ?: $a[1] <=> $b[1]);
        // The best passage, and the next one only when it matches as well.
        $best = array_values(array_filter(array_slice($scored, 0, 2), fn (array $x) => $x[0] === $scored[0][0]));
        usort($best, fn ($a, $b) => $a[1] <=> $b[1]); // in the lesson's order

        return Str::limit(implode("\n\n", array_column($best, 2)), 1500, '…');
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
