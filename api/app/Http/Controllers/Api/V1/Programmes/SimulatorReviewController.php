<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Programmes;

use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\ContentComment;
use App\Models\User;
use App\Programmes\ReviewQueue;
use App\Programmes\SimulatorReviews;
use App\Programmes\WebsitePreview;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Sprint V1: an expert validates a published simulator from the gallery. Thin: the rules live in SimulatorReviews. */
final class SimulatorReviewController extends Controller
{
    public function __construct(private readonly SimulatorReviews $reviews, private readonly ReviewQueue $queue, private readonly WebsitePreview $preview) {}

    public function show(Activity $activity): JsonResponse
    {
        abort_if($activity->kind !== Activity::SCENARIO || $activity->status !== Activity::PUBLISHED, 404);

        return response()->json(['data' => $this->reviews->status($activity) + ['reports' => $this->queue->comments('activity', $activity->id),
            'preview' => $this->preview->chosen($activity)]]);
    }

    public function report(Request $request, Activity $activity): JsonResponse
    {
        $data = $request->validate([
            'step' => ['nullable', 'string', 'max:34'], 'body' => ['required', 'string', 'min:2', 'max:2000'],
            'shot' => ['nullable', 'string', 'max:2200000'],
        ]);
        $c = $this->reviews->report($activity, $data['step'] ?? null, trim($data['body']), $data['shot'] ?? null, $this->actor($request));

        return response()->json(['data' => ReviewQueue::present($c)], 201);
    }

    public function approve(Request $request, Activity $activity): JsonResponse
    {
        $this->reviews->validate($activity, $this->actor($request));

        return $this->show($activity->refresh());
    }

    public function requestChanges(Request $request, Activity $activity): JsonResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:2000']]);
        $this->reviews->requestChanges($activity, isset($data['note']) ? trim($data['note']) : null, $this->actor($request));

        return $this->show($activity);
    }

    /** C6a: HQ chooses whether the academy's website offers this simulator before enrolment. */
    public function setPreview(Request $request, Activity $activity): JsonResponse
    {
        $data = $request->validate(['level' => ['present', 'nullable', Rule::in(WebsitePreview::LEVELS)]]);
        $this->preview->set($activity, $data['level'], $this->actor($request));

        return $this->show($activity);
    }

    public function shot(ContentComment $comment): BinaryFileResponse
    {
        $path = $this->reviews->shotPath($comment);
        abort_if($path === null, 404);

        return response()->file($path, ['Cache-Control' => 'private, max-age=3600']);
    }

    private function actor(Request $request): User
    {
        /** @var User $u */
        $u = $request->user();

        return $u;
    }
}
