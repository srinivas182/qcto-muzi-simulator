<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Programmes;

use App\Http\Controllers\Controller;
use App\Models\Programme;
use App\Programmes\ProductionBoard;
use Illuminate\Http\JsonResponse;

/** HQ production board (Sprint 6.4): outcomes × lesson / simulator / questions / translations, and quality gates. */
final class ProductionController extends Controller
{
    public function show(Programme $programme, ProductionBoard $board): JsonResponse
    {
        return response()->json(['data' => $board->forProgramme($programme)]);
    }
}
