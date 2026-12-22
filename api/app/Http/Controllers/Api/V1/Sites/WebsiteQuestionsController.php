<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Sites;

use App\Http\Controllers\Controller;
use App\Models\WebsiteQuestion;
use App\Sites\WebsiteAssistant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** LP-2: HQ's view of what visitors asked "Ask Julo" on the platform website, newest first. */
final class WebsiteQuestionsController extends Controller
{
    public function index(Request $request, WebsiteAssistant $julo): JsonResponse
    {
        $only = $request->query('show') === 'unanswered';
        $rows = WebsiteQuestion::query()->when($only, fn ($q) => $q->where('answered', false))->latest('created_at')->limit(200)
            ->get(['id', 'question', 'answer', 'answered', 'created_at'])
            ->map(fn (WebsiteQuestion $w) => ['id' => $w->id, 'question' => $w->question, 'answer' => $w->answer, 'answered' => $w->answered, 'asked_at' => $w->created_at->toIso8601String()]);
        $since = now()->subDays(30);

        return response()->json(['data' => $rows, 'meta' => [
            'available' => $julo->available(),
            'last_30_days' => WebsiteQuestion::query()->where('created_at', '>=', $since)->count(),
            'unanswered_30_days' => WebsiteQuestion::query()->where('created_at', '>=', $since)->where('answered', false)->count(),
        ]]);
    }
}
