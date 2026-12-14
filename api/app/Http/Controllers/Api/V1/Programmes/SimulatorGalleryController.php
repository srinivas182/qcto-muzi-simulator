<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Programmes;

use App\CodeRun\CodeRunner;
use App\Http\Controllers\Controller;
use App\Learning\LearnContent;
use App\Learning\SimulatorGallery;
use App\Models\Activity;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

/** The Simulator gallery (Sprint C1.1), for HQ and provider admins: browse and play any published simulator. */
final class SimulatorGalleryController extends Controller
{
    public function __construct(private readonly SimulatorGallery $gallery) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User|null $u */
        $u = $request->user();
        // V1: HQ content staff (authors, reviewers, publishers) see review status; providers see the sign-off only.
        $staff = $u !== null && $u->isPlatformStaff() && collect(['content.review', 'content.author', 'content.publish'])->contains(fn (string $p) => $u->hasPermission($p));

        return response()->json(['data' => $this->gallery->index($staff)]);
    }

    public function show(Request $request, Activity $activity): JsonResponse
    {
        return response()->json(['data' => $this->gallery->show($activity, LearnContent::locale($request->query('locale')))]);
    }

    /** P2c: play a coding job that runs on the server (C++), with the job's own checks. */
    public function run(Request $request, Activity $activity, CodeRunner $runner): JsonResponse
    {
        abort_if($activity->kind !== Activity::SCENARIO || $activity->status !== Activity::PUBLISHED, 404);
        $data = $request->validate(CodeRunner::rules());
        try {
            return response()->json(['data' => $runner->forJob($activity, (string) $data['code'], $data['which'], (int) ($data['set'] ?? -1))]);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 503);
        }
    }
}
