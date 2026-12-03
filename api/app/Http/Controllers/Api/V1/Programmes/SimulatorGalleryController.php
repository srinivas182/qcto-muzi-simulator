<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Programmes;

use App\Http\Controllers\Controller;
use App\Learning\LearnContent;
use App\Learning\SimulatorGallery;
use App\Models\Activity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The Simulator gallery (Sprint C1.1), for HQ and provider admins: browse and play any published simulator. */
final class SimulatorGalleryController extends Controller
{
    public function __construct(private readonly SimulatorGallery $gallery) {}

    public function index(): JsonResponse
    {
        return response()->json(['data' => $this->gallery->index()]);
    }

    public function show(Request $request, Activity $activity): JsonResponse
    {
        return response()->json(['data' => $this->gallery->show($activity, LearnContent::locale($request->query('locale')))]);
    }
}
