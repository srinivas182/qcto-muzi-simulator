<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Programmes;

use App\Http\Controllers\Controller;
use App\Models\Programme;
use App\Models\User;
use App\Programmes\UnitStandards;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** SF-4a-2: HQ keeps a legacy programme's unit standards (for the SETA's SoR and transcript sheets). */
final class UnitStandardController extends Controller
{
    public function __construct(private readonly UnitStandards $unitStandards) {}

    public function show(Programme $programme): JsonResponse
    {
        $list = $this->unitStandards->for($programme);
        $curriculum = UnitStandards::fromCurriculum($programme);

        // From the curriculum: what it lists (HQ can load it when a level or credits were missing), and whether the list matches it.
        return response()->json(['data' => $list, 'curriculum' => $curriculum,
            'from_curriculum' => $list !== [] && array_column($list, 'saqa_id') === array_column($curriculum, 'saqa_id')]);
    }

    public function update(Request $request, Programme $programme): JsonResponse
    {
        $request->validate([
            'rows' => ['present', 'array', 'max:120'],
            'rows.*.saqa_id' => ['required', 'string', 'regex:/^\d{3,6}$/'],
            'rows.*.title' => ['required', 'string', 'min:3', 'max:255'],
            'rows.*.nqf_level' => ['required', 'integer', 'min:1', 'max:10'],
            'rows.*.credits' => ['required', 'integer', 'min:1', 'max:240'],
            'rows.*.kind' => ['nullable', Rule::in(UnitStandards::KINDS)],
        ]);
        /** @var list<array{saqa_id: string, title: string, nqf_level: int, credits: int, kind?: string|null}> $rows */
        $rows = array_values((array) $request->input('rows'));
        /** @var User $actor */
        $actor = $request->user();

        return response()->json(['data' => $this->unitStandards->replace($programme, $rows, $actor)]);
    }

    /** Read a pasted list (from Excel or the SAQA site) without saving, for HQ to check first. */
    public function parse(Request $request): JsonResponse
    {
        $data = $request->validate(['text' => ['required', 'string', 'max:60000']]);

        return response()->json(['data' => UnitStandards::parse((string) $data['text'])]);
    }
}
