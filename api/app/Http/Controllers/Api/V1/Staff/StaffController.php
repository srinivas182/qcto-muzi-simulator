<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Staff;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Staff\StaffToday;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The staff app's home (Sprint 8.4). */
final class StaffController extends Controller
{
    public function today(Request $request, StaffToday $today): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json(['data' => $today->for($user)])->header('Cache-Control', 'no-store');
    }
}
