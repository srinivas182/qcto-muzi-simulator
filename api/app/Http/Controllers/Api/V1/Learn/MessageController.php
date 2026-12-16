<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Learn;

use App\Http\Controllers\Controller;
use App\Learning\LearnerMessages;
use App\Models\Enrolment;
use App\Models\Learner;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** U5-1b: facilitator messages (the learner's bell and Coming up; the facilitator's "Message" button). */
final class MessageController extends Controller
{
    public function __construct(private readonly LearnerMessages $messages) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->messages->forLearner($this->learner($request))])->header('Cache-Control', 'no-store');
    }

    public function read(Request $request): JsonResponse
    {
        return response()->json(['data' => ['read' => $this->messages->markRead($this->learner($request))]]);
    }

    public function send(Enrolment $enrolment, Request $request): JsonResponse
    {
        $body = (string) $request->validate(['body' => ['required', 'string', 'min:2', 'max:500']])['body'];
        /** @var User $user */
        $user = $request->user();
        $m = $this->messages->send($enrolment, $user, $body);

        return response()->json(['data' => ['id' => $m->id]], 201);
    }

    private function learner(Request $request): Learner
    {
        /** @var User $user */
        $user = $request->user();

        return Learner::query()->where('user_id', $user->id)->first() ?? throw new NotFoundHttpException;
    }
}
