<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Studio;

use App\Audit\AuditLogger;
use App\Http\Controllers\Controller;
use App\Jobs\ImportModulePack;
use App\Models\EvidenceRequirement;
use App\Models\Programme;
use App\Models\User;
use App\Programmes\CurriculumImport;
use App\Programmes\ModulePack;
use App\Programmes\PackCheck;
use App\Programmes\PackImports;
use App\Programmes\ProgrammeBuild;
use App\Programmes\ProgrammePlan;
use App\Programmes\ProgrammePresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * B1 "Build a programme in one go": import the curriculum, generate the lesson, simulator and assessment for every
 * outcome, then review and publish them on one page.
 */
final class ProgrammeBuildController extends Controller
{
    public function __construct(private readonly CurriculumImport $import, private readonly ProgrammeBuild $build) {}

    public function show(Programme $programme): JsonResponse
    {
        return response()->json(['data' => $this->build->board($programme)]);
    }

    /** Reads the uploaded curriculum into a preview. Nothing is saved yet. */
    public function read(Request $request, Programme $programme): JsonResponse
    {
        $request->validate(['file' => ['required', 'file', 'max:'.CurriculumImport::MAX_KB, 'mimes:pdf,docx,txt,md']]);

        return response()->json(['data' => $this->import->read($request->file('file'), $programme)]);
    }

    /**
     * P1b: imports a module pack (.zip): the structure read word for word with QCTO codes, the documents kept as
     * source material. Nothing is launched.
     */
    public function pack(Request $request, Programme $programme, PackImports $imports): JsonResponse
    {
        $data = $request->validate(['file' => ['required', 'file', 'max:'.ModulePack::MAX_KB, 'mimes:zip'], 'publish' => ['sometimes', 'boolean']]);
        /** @var User $actor */
        $actor = $request->user();
        $file = $request->file('file');
        abort_unless($file instanceof UploadedFile, 422);
        if ($imports->running($programme)) {
            throw ValidationException::withMessages(['file' => 'An import of this programme is already running. Wait for it to finish.']);
        }
        // 16 Dec 2026: the worker imports it (a big pack takes longer than a web request may run); the page follows it.
        $path = (string) $file->storeAs(PackImports::DIR, Str::uuid().'.zip', 'local');
        $publish = (bool) ($data['publish'] ?? false);
        $imports->put($programme->id, ['status' => 'queued', 'file' => $file->getClientOriginalName(), 'publish' => $publish]);
        ImportModulePack::dispatch($programme->id, $path, $file->getClientOriginalName(), $publish, $actor->id);

        return response()->json(['data' => $imports->state($programme)], 202);
    }

    /** The latest pack import of this programme: queued, reading, done (with its report) or failed (with why). */
    public function packStatus(Programme $programme, PackImports $imports): JsonResponse
    {
        return response()->json(['data' => $imports->state($programme)])->header('Cache-Control', 'no-store');
    }

    /** U4-3: what a new pack would change against the published curriculum (new, removed, reworded), nothing saved. */
    public function packDiff(Request $request, Programme $programme, ModulePack $pack): JsonResponse
    {
        $request->validate(['file' => ['required', 'file', 'max:'.ModulePack::MAX_KB, 'mimes:zip']]);
        $file = $request->file('file');
        abort_unless($file instanceof UploadedFile, 422);

        return response()->json(['data' => $pack->preview($programme, (string) $file->getRealPath(), $file->getClientOriginalName())]);
    }

    /** Saves the previewed curriculum as the next version (a platform admin may publish it at once). */
    public function apply(Request $request, Programme $programme): JsonResponse
    {
        $data = $request->validate([
            'publish' => ['boolean'],
            'fresh' => ['sometimes', 'boolean'], // B2, retired in C6c: accepted for older clients; content always comes across
            'structure' => ['required', 'array'],
            'structure.summary' => ['nullable', 'string', 'max:1000'],
            'structure.purpose' => ['nullable', 'string', 'max:2000'],
            'structure.file' => ['nullable', 'string', 'max:200'],
            'structure.to_confirm' => ['array', 'max:50'],
            'structure.to_confirm.*' => ['string', 'max:300'],
            'structure.qualifications' => ['array', 'max:3'],
            'structure.qualifications.*.kind' => ['nullable', 'string', 'max:60'],
            'structure.qualifications.*.title' => ['nullable', 'string', 'max:200'],
            'structure.qualifications.*.saqa_id' => ['nullable', 'string', 'regex:/^\d{3,8}$/'],
            'structure.qualifications.*.nqf_level' => ['nullable', 'integer', 'between:1,10'],
            'structure.qualifications.*.credits' => ['nullable', 'integer', 'between:1,1000'],
            'structure.qualifications.*.source_text' => ['nullable', 'string', 'max:1000'],
            'structure.duty_areas' => ['required', 'array', 'min:1', 'max:'.CurriculumImport::MAX_AREAS],
            'structure.duty_areas.*.title' => ['required', 'string', 'max:200'],
            'structure.duty_areas.*.credits' => ['nullable', 'integer', 'between:1,200'], // J1
            'structure.duty_areas.*.outcomes' => ['required', 'array', 'min:1', 'max:'.CurriculumImport::MAX_OUTCOMES],
            'structure.duty_areas.*.outcomes.*.statement' => ['required', 'string', 'max:1000'],
            'structure.duty_areas.*.outcomes.*.plain_words' => ['nullable', 'string', 'max:300'],
            'structure.duty_areas.*.evidence' => ['array', 'max:10'],
            'structure.duty_areas.*.evidence.*.description' => ['required', 'string', 'max:500'],
            'structure.duty_areas.*.evidence.*.type' => ['required', Rule::in(EvidenceRequirement::TYPES)],
            'structure.duty_areas.*.evidence.*.min_count' => ['nullable', 'integer', 'between:1,20'],
        ]);
        /** @var User $actor */
        $actor = $request->user();
        $version = $this->import->apply($programme, $data['structure'], (bool) ($data['publish'] ?? false), $actor, (bool) ($data['fresh'] ?? false));

        return response()->json(['data' => ProgrammePresenter::studio($version)], 201);
    }

    /** Starts generating what is missing, for every outcome. */
    public function start(Request $request, Programme $programme): JsonResponse
    {
        $data = $request->validate(['kinds' => ['required', 'array', 'min:1'], 'kinds.*' => [Rule::in(ProgrammeBuild::KINDS)], 'videos' => ['sometimes', 'boolean'],
            'outcomes' => ['sometimes', 'array', 'min:1', 'max:100'], 'outcomes.*' => ['string', 'max:20']]);
        /** @var User $actor */
        $actor = $request->user();

        return response()->json(['data' => $this->build->start($programme, array_values(array_unique($data['kinds'])), $actor, (bool) ($data['videos'] ?? true),
            isset($data['outcomes']) ? array_values(array_unique($data['outcomes'])) : null)], 202);
    }

    /** U6-4: what the build will make and what it costs: the AI, and presenter videos separately. */
    public function plan(Programme $programme, ProgrammePlan $plan): JsonResponse
    {
        return response()->json(['data' => $plan->for($programme)])->header('Cache-Control', 'no-store');
    }

    /** U6-2: which documents each module has, and how many outcomes have class tasks. */
    public function packCheck(Programme $programme, PackCheck $check): JsonResponse
    {
        return response()->json(['data' => $check->for($programme)])->header('Cache-Control', 'no-store');
    }

    /** U6-2: add or replace one document of the pack, without importing the whole pack again. */
    public function addSource(Request $request, Programme $programme, PackCheck $check, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate(['file' => ['required', 'file', 'max:'.PackCheck::MAX_KB], 'module' => ['nullable', 'string', 'max:10'], 'kind' => ['nullable', 'string', Rule::in(PackCheck::UPLOAD_KINDS)]]);
        /** @var UploadedFile $file */
        $file = $request->file('file');
        $added = $check->add($programme, $file, $data['module'] ?? null, $data['kind'] ?? null);
        $audit->record('programmes.source_added', $programme, null, $added);

        return response()->json(['data' => ['added' => $added] + $check->for($programme)], 201);
    }

    /** U6-0: pause, resume or stop the programme's build. */
    public function control(Request $request, Programme $programme, string $action): JsonResponse
    {
        abort_unless(in_array($action, ['pause', 'resume', 'stop'], true), 404);
        /** @var User $actor */
        $actor = $request->user();

        return response()->json(['data' => $this->build->control($programme, $action, $actor)]);
    }

    /** Publishes every item a subject expert has reviewed. */
    public function publish(Request $request, Programme $programme): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        return response()->json(['data' => $this->build->publishReviewed($programme, $actor)]);
    }
}
