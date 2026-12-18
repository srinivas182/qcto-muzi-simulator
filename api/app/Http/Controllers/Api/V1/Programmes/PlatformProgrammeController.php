<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Programmes;

use App\Audit\AuditLogger;
use App\Http\Controllers\Controller;
use App\Models\Programme;
use App\Models\ProgrammeVersion;
use App\Models\User;
use App\Programmes\PilotLive;
use App\Programmes\ProgrammeLaunch;
use App\Programmes\ProgrammePresenter;
use App\Programmes\ProgrammeRoute;
use App\Programmes\ProgrammeStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** HQ view of the catalogue: every programme and every version, drafts included. */
final class PlatformProgrammeController extends Controller
{
    public function index(): JsonResponse
    {
        $programmes = Programme::query()
            ->with([
                'published' => fn ($q) => $q->withCount(['dutyAreas', 'outcomes', 'evidence']),
                'openDraft:id,programme_id,number,status',
            ])
            ->orderBy('position')
            ->get()
            ->map(fn (Programme $p) => ProgrammePresenter::summary($p, $p->published) + [
                'status' => $p->status, 'route' => $p->route, 'quality_body' => $p->quality_body,
                'draft' => $p->openDraft ? ['version' => $p->openDraft->number, 'status' => $p->openDraft->status] : null,
            ]);

        return response()->json(['data' => $programmes]);
    }

    /**
     * U5-3 (preview H1, "+ New programme"): HQ adds a programme by its name and short code, then imports its curriculum
     * or module pack on Build a programme. It has no version until the import publishes one.
     */
    public function store(Request $request, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'min:3', 'max:150'],
            'prefix' => ['required', 'string', 'regex:/^[A-Z][A-Z0-9]{1,9}$/', Rule::unique('programmes', 'prefix')],
            'family' => ['nullable', 'string', 'max:120'],
        ]);
        $base = Str::slug((string) $data['title']) ?: strtolower((string) $data['prefix']);
        $code = $base;
        for ($i = 2; Programme::query()->where('code', $code)->exists(); $i++) {
            $code = "{$base}-{$i}";
        }
        $programme = Programme::query()->create(['code' => Str::limit($code, 60, ''), 'prefix' => $data['prefix'], 'title' => $data['title'],
            'family' => (string) ($data['family'] ?? 'Information technology'), 'position' => (int) Programme::query()->max('position') + 1, 'status' => 'active']);
        /** @var User $actor */
        $actor = $request->user();
        $audit->record('programme.created', $programme, null, ['code' => $programme->code], $actor);

        return response()->json(['data' => ['code' => $programme->code]], 201);
    }

    /** Pilot go-live: HQ puts the programme's content live before the experts' review (they review afterwards). */
    public function pilot(Request $request, Programme $programme, PilotLive $pilot): JsonResponse
    {
        $on = (bool) $request->validate(['on' => ['required', 'boolean']])['on'];
        /** @var User $actor */
        $actor = $request->user();
        $result = $pilot->set($programme, $on, $actor);

        return response()->json(['data' => ['pilot_live' => $on], 'published' => $result]);
    }

    /** U7-0: HQ sets or confirms the programme's route to certification and who certifies it. */
    public function route(Request $request, Programme $programme, ProgrammeRoute $routes): JsonResponse
    {
        $data = $request->validate([
            'route' => ['required', Rule::in(ProgrammeRoute::ROUTES)],
            'quality_body' => ['nullable', 'string', 'max:80'],
            'quality_partner' => ['nullable', 'string', 'max:120'],
            'last_enrolment' => ['nullable', 'date_format:Y-m-d'],
        ]);
        /** @var User $actor */
        $actor = $request->user();

        return response()->json(['data' => ProgrammeRoute::present($routes->set($programme, $data, $actor))]);
    }

    /** Pause or resume a programme for academies (ProgrammeStatus). */
    public function status(Request $request, Programme $programme, ProgrammeStatus $status): JsonResponse
    {
        $data = $request->validate(['status' => ['required', 'in:active,paused'], 'reason' => ['nullable', 'string', 'max:300']]);
        /** @var User $actor */
        $actor = $request->user();
        $status->set($programme, (string) $data['status'], isset($data['reason']) ? (string) $data['reason'] : null, $actor);

        return response()->json(['data' => ['status' => $programme->status]]);
    }

    /** One-click launch (ProgrammeLaunch): its checklist while it runs, and starting it. */
    public function launchState(Programme $programme, ProgrammeLaunch $launch): JsonResponse
    {
        return response()->json(['data' => $launch->state($programme)]);
    }

    public function launch(Request $request, Programme $programme, ProgrammeLaunch $launch): JsonResponse
    {
        $videos = (bool) ($request->validate(['videos' => ['sometimes', 'boolean']])['videos'] ?? false);
        /** @var User $actor */
        $actor = $request->user();

        return response()->json(['data' => $launch->start($programme, $actor, $videos)], 202);
    }

    public function show(Programme $programme): JsonResponse
    {
        $versions = $programme->versions()->get(['id', 'programme_id', 'number', 'status', 'change_notes', 'published_at', 'retired_at', 'created_at'])
            ->map(fn (ProgrammeVersion $v) => [
                'version' => $v->number, 'status' => $v->status, 'change_notes' => $v->change_notes,
                'published_at' => $v->published_at?->toIso8601String(), 'created_at' => $v->created_at?->toIso8601String(),
            ]);
        $current = $programme->openDraft ?? $programme->published ?? $programme->versions()->first();

        return response()->json(['data' => [
            'programme' => ['code' => $programme->code, 'prefix' => $programme->prefix, 'title' => $programme->title, 'family' => $programme->family, 'status' => $programme->status,
                'pilot_live' => $programme->pilot_live, // pilot go-live: content live before the experts' review
                'route' => ProgrammeRoute::present($programme)], // U7-0: QCTO or legacy, and who certifies it
            'versions' => $versions,
            'current' => $current ? ProgrammePresenter::studio($current) : null,
        ]]);
    }

    public function version(Programme $programme, int $number): JsonResponse
    {
        $version = ProgrammeVersion::query()->where('programme_id', $programme->id)->where('number', $number)->firstOrFail();

        return response()->json(['data' => ProgrammePresenter::studio($version)]);
    }
}
