<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Learn;

use App\Http\Controllers\Controller;
use App\Learning\Flashcards;
use App\Learning\LearnContent;
use App\Learning\Recap;
use App\Models\Enrolment;
use App\Models\Learner;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Learner: flashcards with spaced review, and the recap on home (Sprint W4.1). */
final class FlashcardController extends Controller
{
    public function session(Request $request, Enrolment $enrolment): JsonResponse
    {
        $this->own($request, $enrolment);

        return response()->json(['data' => Flashcards::session($enrolment, LearnContent::locale($request->query('locale')))])->header('Cache-Control', 'private, no-store');
    }

    public function review(Request $request, Enrolment $enrolment): JsonResponse
    {
        $this->own($request, $enrolment);
        $data = $request->validate([
            'reviews' => ['required', 'array', 'min:1', 'max:200'],
            'reviews.*.client_id' => ['required', 'uuid', 'distinct'],
            'reviews.*.card' => ['required', 'string', 'max:80', 'regex:/^[0-9a-f-]{36}:[a-z0-9]{4,12}:\d{1,2}$/'],
            'reviews.*.grade' => ['required', Rule::in(['again', 'good'])],
            'reviews.*.at' => ['nullable', 'date'],
        ]);
        $n = Flashcards::review($enrolment, $data['reviews']);
        $s = Flashcards::session($enrolment, LearnContent::locale($request->query('locale')));

        return response()->json(['data' => ['recorded' => $n, 'stats' => $s['stats']]]);
    }

    public function recap(Request $request, Enrolment $enrolment, Recap $recap): JsonResponse
    {
        $this->own($request, $enrolment);

        return response()->json(['data' => $recap->for($enrolment, LearnContent::locale($request->query('locale')))])->header('Cache-Control', 'private, no-store');
    }

    private function own(Request $request, Enrolment $enrolment): void
    {
        $user = $request->user();
        if ($user === null || ! Learner::query()->whereKey($enrolment->learner_id)->where('user_id', $user->getKey())->exists()) {
            throw new NotFoundHttpException;
        }
    }
}
