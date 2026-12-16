<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Studio;

use App\Ai\AiUsage;
use App\Http\Controllers\Controller;
use App\Models\Programme;
use App\Models\User;
use App\Platform\PlatformSettings;
use App\Programmes\ProgrammeBuild;
use App\Programmes\Readiness;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** U4-1: the readiness grid, the cost of generating what is missing, and HQ's monthly AI budget. */
final class ReadinessController extends Controller
{
    public function index(Readiness $readiness, AiUsage $usage): JsonResponse
    {
        return response()->json(['data' => ['programmes' => $readiness->grid(), 'month' => $usage->month()]])->header('Cache-Control', 'private, no-store');
    }

    public function estimate(Request $request, Programme $programme, ProgrammeBuild $build): JsonResponse
    {
        $data = $request->validate(['kinds' => ['required', 'array', 'min:1'], 'kinds.*' => [Rule::in(ProgrammeBuild::KINDS)], 'outcomes' => ['sometimes', 'array', 'max:100'], 'outcomes.*' => ['string', 'max:20']]);

        return response()->json(['data' => $build->estimate($programme, array_values(array_unique($data['kinds'])), isset($data['outcomes']) ? array_values($data['outcomes']) : null)])->header('Cache-Control', 'private, no-store');
    }

    /** U4-2: the programme's topics for the one-page builder, each with what it has and its open feedback. */
    public function topics(Programme $programme, Readiness $readiness): JsonResponse
    {
        return response()->json(['data' => $readiness->topics($programme)])->header('Cache-Control', 'private, no-store');
    }

    public function budget(Request $request, PlatformSettings $settings, AiUsage $usage): JsonResponse
    {
        $zar = $request->validate(['zar' => ['present', 'nullable', 'numeric', 'min:0', 'max:10000000']])['zar'];
        /** @var User $actor */
        $actor = $request->user();
        $settings->put(AiUsage::SETTING_BUDGET, $zar === null ? null : (string) round((float) $zar, 2), $actor);

        return response()->json(['data' => $usage->month()]);
    }
}
