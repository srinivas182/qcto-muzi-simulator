<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Programmes;

use App\Ai\Claude;
use App\Http\Controllers\Controller;
use App\Jobs\DraftDutyArea;
use App\Learning\ScenarioContent;
use App\Models\Programme;
use App\Models\User;
use App\Programmes\BatchDrafting;
use App\Programmes\ProductionBoard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** HQ production board (Sprint 6.4): outcomes × lesson / simulator / questions / translations, and quality gates. */
final class ProductionController extends Controller
{
    public function show(Programme $programme, ProductionBoard $board): JsonResponse
    {
        return response()->json(['data' => $board->forProgramme($programme)]);
    }

    /**
     * Draft what a duty area is missing with AI, in the background (lessons, a scenario in the chosen scene,
     * questions). Everything made is an AI draft that needs an SME's review. 202: watch the board for progress.
     */
    public function draft(Request $request, Programme $programme, Claude $ai): JsonResponse
    {
        $version = $programme->published()->first() ?? throw ValidationException::withMessages(['programme' => 'Publish the programme version first.']);
        $data = $request->validate([
            'duty_area' => ['required', 'uuid', Rule::exists('duty_areas', 'id')->where('programme_version_id', $version->id)],
            'scene' => ['nullable', 'string', Rule::in(array_keys(ScenarioContent::scenes()))],
        ]);
        if (! $ai->configured()) {
            throw ValidationException::withMessages(['ai' => 'AI drafting is not set up: add ANTHROPIC_API_KEY.']);
        }
        $running = BatchDrafting::progress($programme->id, $data['duty_area']);
        if (in_array($running['status'] ?? null, ['queued', 'running'], true)) {
            throw ValidationException::withMessages(['duty_area' => 'This duty area is already being drafted.']);
        }
        /** @var User $actor */
        $actor = $request->user();
        $state = ['status' => 'queued', 'made' => [], 'failed' => [], 'at' => now()->toIso8601String()];
        Cache::put(BatchDrafting::key($programme->id, $data['duty_area']), $state, now()->addDay());
        DraftDutyArea::dispatch($programme, (string) $data['duty_area'], $data['scene'] ?? null, $actor);

        return response()->json(['data' => BatchDrafting::progress($programme->id, $data['duty_area']) ?? $state], 202);
    }
}
