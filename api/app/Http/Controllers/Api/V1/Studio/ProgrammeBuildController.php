<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Studio;

use App\Http\Controllers\Controller;
use App\Models\EvidenceRequirement;
use App\Models\Programme;
use App\Models\User;
use App\Programmes\CurriculumImport;
use App\Programmes\ModulePack;
use App\Programmes\ProgrammeBuild;
use App\Programmes\ProgrammeLaunch;
use App\Programmes\ProgrammePresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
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
    public function pack(Request $request, Programme $programme, ModulePack $pack, ProgrammeLaunch $launch): JsonResponse
    {
        $data = $request->validate(['file' => ['required', 'file', 'max:'.ModulePack::MAX_KB, 'mimes:zip'], 'publish' => ['sometimes', 'boolean']]);
        /** @var User $actor */
        $actor = $request->user();
        $file = $request->file('file');
        abort_unless($file instanceof UploadedFile, 422);

        $publish = (bool) ($data['publish'] ?? false);
        $report = $pack->import($programme, (string) $file->getRealPath(), $file->getClientOriginalName(), $publish, $actor);
        // U2-3 (Srini, 15 Dec 2026): "Import, build and publish" is the only click: lessons, simulators and quizzes
        // are built with AI and go live in the background (no videos: they cost money and stay a separate button).
        if ($publish && ($report['status'] ?? null) === 'published' && $actor->hasPermission('roles.manage_platform')) {
            try {
                $launch->start($programme->refresh(), $actor);
                $report['launched'] = true;
            } catch (ValidationException) {
                $report['launched'] = false; // already building, or paused: the Launch card says which
            }
        }

        return response()->json(['data' => $report], 201);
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

    /** Publishes every item a subject expert has reviewed. */
    public function publish(Request $request, Programme $programme): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        return response()->json(['data' => $this->build->publishReviewed($programme, $actor)]);
    }
}
