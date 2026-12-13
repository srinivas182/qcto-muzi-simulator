<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Programmes;

use App\Http\Controllers\Controller;
use App\Models\Programme;
use App\Models\User;
use App\Programmes\Crosswalk;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Sprint C6c: the crosswalk from the outcomes a programme's content was tagged with to its curriculum's outcomes.
 * HQ asks the AI to propose; an expert (content.review) confirms, rejects or adds each link. Thin: rules in Crosswalk.
 */
final class CrosswalkController extends Controller
{
    public function __construct(private readonly Crosswalk $crosswalk) {}

    public function show(Programme $programme): JsonResponse
    {
        return response()->json(['data' => $this->crosswalk->view($programme)]);
    }

    public function propose(Request $request, Programme $programme): JsonResponse
    {
        $n = $this->crosswalk->propose($programme, $this->actor($request));

        return response()->json(['data' => $this->crosswalk->view($programme), 'proposed' => $n]);
    }

    public function confirm(Request $request, Programme $programme): JsonResponse
    {
        $data = $this->pair($request);
        $this->crosswalk->confirm($programme, $data['from'], $data['to'], $this->actor($request));

        return $this->show($programme);
    }

    public function confirmAll(Request $request, Programme $programme): JsonResponse
    {
        $n = $this->crosswalk->confirmAll($programme, $this->actor($request));

        return response()->json(['data' => $this->crosswalk->view($programme), 'confirmed' => $n]);
    }

    public function reject(Request $request, Programme $programme): JsonResponse
    {
        $data = $this->pair($request);
        $this->crosswalk->reject($programme, $data['from'], $data['to'], $this->actor($request));

        return $this->show($programme);
    }

    /** @return array{from: string, to: string} */
    private function pair(Request $request): array
    {
        /** @var array{from: string, to: string} */
        return $request->validate(['from' => ['required', 'string', 'max:20'], 'to' => ['required', 'string', 'max:20']]);
    }

    private function actor(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
