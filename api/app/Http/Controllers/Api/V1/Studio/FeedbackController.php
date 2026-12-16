<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Studio;

use App\Http\Controllers\Controller;
use App\Learning\Feedback;
use App\Models\ContentFeedback;
use App\Models\Enrolment;
use App\Models\Learner;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** U2-3b: testers send feedback on a step; HQ reads and resolves it in the feedback inbox. */
final class FeedbackController extends Controller
{
    public function __construct(private readonly Feedback $feedback) {}

    public function store(Request $request, Enrolment $enrolment): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        if (! Learner::query()->whereKey($enrolment->learner_id)->where('user_id', $user->id)->exists()) {
            throw new NotFoundHttpException;
        }
        $data = $request->validate([
            'step' => ['required', 'string', 'max:60'], 'verdict' => ['required', Rule::in(ContentFeedback::VERDICTS)],
            'activity_id' => ['nullable', 'uuid'], 'body' => ['nullable', 'string', 'max:2000', Rule::requiredIf(fn () => $request->input('verdict') !== 'right')],
            'quote' => ['nullable', 'string', 'max:500'],
        ]);
        $f = $this->feedback->add($enrolment, $user, $data);

        return response()->json(['data' => ['id' => $f->id]], 201);
    }

    /** U5-4c: my own feedback on this course and the topics I have signed off. */
    public function mine(Request $request, Enrolment $enrolment): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        if (! Learner::query()->whereKey($enrolment->learner_id)->where('user_id', $user->id)->exists()) {
            throw new NotFoundHttpException;
        }

        return response()->json(['data' => $this->feedback->mine($enrolment, $user)])->header('Cache-Control', 'no-store');
    }

    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->feedback->inbox($request->boolean('resolved'))]);
    }

    public function resolve(Request $request, string $feedback): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->feedback->resolve($feedback, (bool) $request->validate(['resolved' => ['required', 'boolean']])['resolved'], $user);

        return response()->json(['data' => $this->feedback->inbox()]);
    }
}
