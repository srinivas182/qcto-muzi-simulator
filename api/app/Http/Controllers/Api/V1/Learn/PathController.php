<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Learn;

use App\Http\Controllers\Controller;
use App\Learning\LearnCoach;
use App\Learning\LearnContent;
use App\Learning\LearningPath;
use App\Models\Activity;
use App\Models\Enrolment;
use App\Models\Learner;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Sprint J1, the learning path: units in a fixed rhythm (watch, practise, check), recap checkpoints, the Today card
 * and "Ask the coach". Everything here is the learner's own; practice never counts towards competence.
 */
final class PathController extends Controller
{
    public function path(Request $request, Enrolment $enrolment): JsonResponse
    {
        $this->own($request, $enrolment);

        return response()->json(['data' => LearningPath::for($enrolment)])->header('Cache-Control', 'private, no-cache');
    }

    public function today(Request $request, Enrolment $enrolment): JsonResponse
    {
        $this->own($request, $enrolment);

        return response()->json(['data' => LearningPath::today($enrolment, LearnContent::locale($request->query('locale')))])->header('Cache-Control', 'private, no-cache');
    }

    /** Ten questions for a unit's practice test (kind practice) or a recap checkpoint (kind recap). */
    public function questions(Request $request, Enrolment $enrolment, string $kind, int $number): JsonResponse
    {
        $this->own($request, $enrolment);

        return response()->json(['data' => ['questions' => LearningPath::questions($enrolment, $kind, $number, LearnContent::locale($request->query('locale')))]])
            ->header('Cache-Control', 'private, no-store');
    }

    public function submit(Request $request, Enrolment $enrolment, string $kind, int $number): JsonResponse
    {
        $this->own($request, $enrolment);
        $data = $request->validate([
            'answers' => ['required', 'array', 'min:1', 'max:'.LearningPath::QUESTIONS],
            'answers.*.key' => ['required', 'string', 'max:90'],
            'answers.*.choice' => ['required', 'integer', 'between:0,9'],
        ]);

        return response()->json(['data' => LearningPath::submit($enrolment, $kind, $number, array_values($data['answers']))], 201);
    }

    /** "Ask the coach" about a lesson or a unit. 503 when the AI is not available. */
    public function coach(Request $request, Enrolment $enrolment, LearnCoach $coach): JsonResponse
    {
        $this->own($request, $enrolment);
        $data = $request->validate([
            'question' => ['required', 'string', 'min:3', 'max:500'],
            'lesson_id' => ['nullable', 'uuid'],
            'unit' => ['nullable', 'integer', 'between:0,99'],
            'locale' => ['sometimes', 'string'],
        ]);
        $lesson = null;
        if (($data['lesson_id'] ?? null) !== null) {
            $lesson = Activity::query()->whereKey($data['lesson_id'])->where('programme_version_id', $enrolment->programme_version_id)
                ->where('kind', Activity::LESSON)->where('status', Activity::PUBLISHED)->first() ?? throw new NotFoundHttpException;
        }
        try {
            $answer = $coach->ask($enrolment, $data['question'], $lesson, isset($data['unit']) ? (int) $data['unit'] : null, LearnContent::locale($data['locale'] ?? 'en'));
        } catch (RuntimeException $e) {
            report($e);

            return response()->json(['message' => 'The coach is not available right now. Try again later, or ask your trainer.'], 503);
        }
        if ($answer['left'] === 0 && $answer['answer'] === '') {
            return response()->json(['message' => 'You have asked the coach '.LearnCoach::DAILY.' questions today. Ask again tomorrow, or ask your trainer.'], 429);
        }

        return response()->json(['data' => $answer]);
    }

    private function own(Request $request, Enrolment $enrolment): void
    {
        /** @var User $user */
        $user = $request->user();
        if (! Learner::query()->whereKey($enrolment->learner_id)->where('user_id', $user->id)->exists()) {
            throw new NotFoundHttpException;
        }
    }
}
