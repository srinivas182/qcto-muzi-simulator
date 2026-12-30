<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Testing;

use App\Http\Controllers\Controller;
use App\Models\TestOutboxMessage;
use App\Models\User;
use App\Testing\TestOutbox;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Test outbox (test servers only): the academy's staff see what would have been sent, newest first. */
final class TestOutboxController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless(TestOutbox::enabled(), 404);
        abort_unless($user->hasPermission('learners.view') || $user->hasPermission('classes.view'), 403);

        $items = TestOutboxMessage::query()->latest()->limit(100)->get()->map(fn (TestOutboxMessage $m) => [
            'id' => $m->id, 'channel' => $m->channel, 'to' => $m->recipient, 'subject' => $m->subject, 'body' => $m->body, 'at' => $m->created_at->toIso8601String(),
        ])->values()->all();

        return response()->json(['data' => $items])->header('Cache-Control', 'no-store');
    }
}
