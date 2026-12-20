<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Staff;

use App\Http\Controllers\Controller;
use App\Learning\LearnerNudges;
use App\Models\Application;
use App\Models\User;
use App\Staff\StaffToday;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The staff app's home (Sprint 8.4). */
final class StaffController extends Controller
{
    /**
     * 20 Dec 2026 (Srini): numbers on the menu for what is waiting for a person, e.g. new applications to call.
     * Keyed by the menu item's id; only items this person can open.
     */
    public function counts(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $out = [];
        if ($user->hasPermission('learners.manage')) {
            $out['admin.applications'] = Application::query()->where('status', 'new')->count();
        }

        return response()->json(['data' => $out]);
    }

    public function today(Request $request, StaffToday $today): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json(['data' => $today->for($user)])->header('Cache-Control', 'no-store');
    }

    /**
     * U3-1: "Remind them" on the home: the standard reminder to every quiet learner this person looks after, within the
     * same limits as the daily reminders (once a week, three in a row, never when the learner turned them off).
     */
    public function nudgeQuiet(Request $request, StaffToday $today, LearnerNudges $nudges, TenantContext $context): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $tenant = $context->tenant() ?? abort(404);
        $sent = 0;
        $skipped = 0;
        foreach ($today->quiet($today->scope($user)->with(['learner.user', 'programme'])) as $e) {
            $due = $e->reminders_sent < LearnerNudges::MAX_IN_A_ROW && ($e->reminded_at === null || $e->reminded_at->lt(now()->subDays(LearnerNudges::EVERY_DAYS)));
            $due && $nudges->send($tenant, $e, $user) ? $sent++ : $skipped++;
        }

        return response()->json(['data' => ['sent' => $sent, 'skipped' => $skipped]]);
    }
}
