<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Learn;

use App\Http\Controllers\Controller;
use App\Learning\LearnCoach;
use App\Learning\LearnContent;
use App\Learning\LearningPath;
use App\Learning\Mastery;
use App\Learning\UnitBadges;
use App\Models\Activity;
use App\Models\Enrolment;
use App\Models\Learner;
use App\Models\UnitBadge;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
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
            'answers' => ['required', 'array', 'min:1', 'max:'.LearningPath::MOCK_QUESTIONS],
            'answers.*.key' => ['required', 'string', 'max:90'],
            'answers.*.choice' => ['required', 'integer', 'between:0,9'],
            // J2: a test taken offline is sent later with the moment it was taken (up to two weeks back).
            'done_at' => ['sometimes', 'nullable', 'date', 'before_or_equal:now', 'after:-15 days'],
        ]);
        $doneAt = isset($data['done_at']) ? Carbon::parse($data['done_at']) : null;

        return response()->json(['data' => LearningPath::submit($enrolment, $kind, $number, array_values($data['answers']), $doneAt)], 201);
    }

    /** P5-1: the learner's mastery of every outcome (quizzes for knowledge, clean passes for practical work). */
    public function mastery(Request $request, Enrolment $enrolment): JsonResponse
    {
        $this->own($request, $enrolment);

        return response()->json(['data' => Mastery::for($enrolment)])->header('Cache-Control', 'private, no-store');
    }

    public function masteryQuestions(Request $request, Enrolment $enrolment, string $code): JsonResponse
    {
        $this->own($request, $enrolment);

        return response()->json(['data' => ['questions' => Mastery::questions($enrolment, $code, LearnContent::locale($request->query('locale')))]])->header('Cache-Control', 'private, no-store');
    }

    public function masterySubmit(Request $request, Enrolment $enrolment, string $code): JsonResponse
    {
        $this->own($request, $enrolment);
        $data = $request->validate(['answers' => ['required', 'array', 'min:1', 'max:'.Mastery::QUIZ_SIZE], 'answers.*.key' => ['required', 'string', 'max:90'], 'answers.*.choice' => ['required', 'integer', 'between:0,9']]);

        return response()->json(['data' => Mastery::submit($enrolment, $code, array_values($data['answers']))], 201);
    }

    /** P5-2: how sure the learner feels about an outcome (the confidence meter). */
    public function masteryConfidence(Request $request, Enrolment $enrolment, string $code): JsonResponse
    {
        $this->own($request, $enrolment);
        Mastery::rate($enrolment, $code, (int) $request->validate(['level' => ['required', 'integer', 'between:1,3']])['level']);

        return response()->json(['data' => Mastery::for($enrolment)]);
    }

    /** J2: the learner's unit badges. */
    public function badges(Request $request, Enrolment $enrolment): JsonResponse
    {
        $this->own($request, $enrolment);

        return response()->json(['data' => UnitBadge::query()->where('enrolment_id', $enrolment->id)->orderBy('unit')->get()
            ->map(fn (UnitBadge $b) => UnitBadges::present($b))->values()->all()]);
    }

    /** J2: share a badge's link, or stop sharing it. */
    public function shareBadge(Request $request, Enrolment $enrolment, UnitBadge $badge): JsonResponse
    {
        $this->own($request, $enrolment);
        abort_unless($badge->enrolment_id === $enrolment->id, 404);
        $data = $request->validate(['shared' => ['required', 'boolean']]);
        $badge->update(['hidden_at' => $data['shared'] ? null : now()]);

        return response()->json(['data' => UnitBadges::present($badge)]);
    }

    /** J2: the public check of a badge link (no sign-in). */
    public function checkBadge(string $token): JsonResponse
    {
        $badge = UnitBadges::check($token);

        return $badge === null ? response()->json(['message' => 'This badge link is not valid, or the learner stopped sharing it.'], 404)
            : response()->json(['data' => $badge])->header('Cache-Control', 'no-store');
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
        if ($answer['left'] === 0 && $answer['answer'] === '' && $answer['source'] === 'ai') {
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
