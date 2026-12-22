<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Studio;

use App\Http\Controllers\Controller;
use App\Learning\PlainWords;
use App\Learning\SimulatorLock;
use App\Models\Activity;
use App\Models\ProgrammeVersion;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * SC-1 (Srini, 21 Dec 2026): one place for HQ to test every live simulator of every programme (the browser plays
 * each one, as learners would get it), see learners' open problem reports per simulator, and lock or unlock editing.
 */
final class SimulatorHealthController extends Controller
{
    public function __construct(private readonly SimulatorLock $lock, private readonly TenantContext $context) {}

    public function show(): JsonResponse
    {
        $versions = ProgrammeVersion::query()->where('status', ProgrammeVersion::PUBLISHED)->with('programme:id,code,title,status')->get()
            ->filter(fn (ProgrammeVersion $v) => $v->programme->status !== 'paused')->keyBy('id');
        $sims = Activity::query()->whereIn('programme_version_id', $versions->keys())->where('kind', Activity::SCENARIO)->where('status', '<>', 'retired')
            ->orderBy('position')->get(['id', 'programme_version_id', 'code', 'title', 'content', 'draft', 'updated_by', 'content_version', 'status']);
        // Open problem reports from learners and testers, per simulator (all academies; counts only).
        $reports = $this->context->runAs(null, fn () => DB::table('content_feedback')->whereNull('resolved_at')->whereIn('activity_id', $sims->pluck('id'))
            ->where('verdict', '<>', 'right')->select('activity_id', DB::raw('count(*) as n'))->groupBy('activity_id')->pluck('n', 'activity_id')->all(), platform: true);

        return response()->json(['data' => [
            'locked' => $this->lock->locked(),
            'programmes' => $versions->sortBy(fn (ProgrammeVersion $v) => $v->programme->title)->values()->map(fn (ProgrammeVersion $v) => [
                'code' => $v->programme->code, 'title' => $v->programme->title,
                'simulators' => $sims->where('programme_version_id', $v->id)->values()->map(fn (Activity $a) => [
                    'id' => $a->id, 'code' => $a->code, 'title' => $a->title, 'content' => $a->content, 'version' => $a->content_version,
                    // Changed by a person in HQ: updates no longer bring it up to its file.
                    'edited' => $a->updated_by !== null, 'reports' => (int) ($reports[$a->id] ?? 0),
                    // SL-4: what a person would find hard to read or impossible to do (the robot check can't see these).
                    'reading' => PlainWords::problems((array) $a->content),
                ])->all(),
            ])->filter(fn (array $p) => $p['simulators'] !== [])->values()->all(),
        ]])->header('Cache-Control', 'no-store');
    }

    public function editing(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->lock->set((bool) $request->validate(['editing' => ['required', 'boolean']])['editing'], $user);

        return response()->json(['data' => ['locked' => $this->lock->locked()]]);
    }
}
