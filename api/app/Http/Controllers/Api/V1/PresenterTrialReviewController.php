<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Avatar\PresenterTrials;
use App\Http\Controllers\Controller;
use App\Models\PresenterTrial;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The prospect's blind presenter trial (Sprint A3): opened from HQ's link, no account. Shows each topic as video "A"
 * and video "B" and records which one they prefer. The service names are never sent.
 */
final class PresenterTrialReviewController extends Controller
{
    public function __construct(private readonly PresenterTrials $trials) {}

    public function show(string $token): JsonResponse
    {
        $this->guard($token);

        return response()->json(['data' => ['topics' => $this->trials->blind()]]);
    }

    public function choose(Request $request, string $token, PresenterTrial $trial): JsonResponse
    {
        $this->guard($token);
        $data = $request->validate(['choice' => ['required', Rule::in(['a', 'b'])], 'comment' => ['nullable', 'string', 'max:1000']]);
        $this->trials->choose($trial, $data['choice'], $data['comment'] ?? null);

        return response()->json(['data' => ['topics' => $this->trials->blind()]]);
    }

    private function guard(string $token): void
    {
        abort_unless($this->trials->validToken($token), 404, 'This link has expired. Ask for a new one.');
    }
}
