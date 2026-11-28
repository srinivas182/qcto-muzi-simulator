<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Programmes;

use App\Http\Controllers\Controller;
use App\Models\ContentComment;
use App\Models\User;
use App\Programmes\ReviewQueue;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** HQ review queue and SME comments (Sprint 6.4c). */
final class ReviewQueueController extends Controller
{
    public function __construct(private readonly ReviewQueue $queue) {}

    public function index(): JsonResponse
    {
        return response()->json(['data' => $this->queue->items()]);
    }

    public function comments(string $type, string $id): JsonResponse
    {
        return response()->json(['data' => $this->queue->comments($type, $id)]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'subject_type' => ['required', Rule::in(ContentComment::SUBJECTS)], 'subject_id' => ['required', 'uuid'],
            'ref' => ['nullable', 'string', 'max:40'], 'body' => ['required', 'string', 'min:2', 'max:2000'],
        ]);
        /** @var User $actor */
        $actor = $request->user();
        $c = $this->queue->add($data['subject_type'], $data['subject_id'], $data['ref'] ?? null, trim($data['body']), $actor);

        return response()->json(['data' => ReviewQueue::present($c)], 201);
    }

    public function resolve(Request $request, ContentComment $comment): JsonResponse
    {
        $data = $request->validate(['resolved' => ['required', 'boolean']]);
        /** @var User $actor */
        $actor = $request->user();

        return response()->json(['data' => ReviewQueue::present($this->queue->resolve($comment, (bool) $data['resolved'], $actor))]);
    }
}
