<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Projects;

use App\Http\Controllers\Controller;
use App\Models\Centre;
use App\Models\Cohort;
use App\Models\Programme;
use App\Models\Project;
use App\Models\User;
use App\Projects\CentreScope;
use App\Projects\Projects;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * U7-2a: SETA contracts (projects), their tranches and the board. Centre managers see their centres' share.
 */
final class ProjectController extends Controller
{
    public function __construct(private readonly Projects $projects) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => [
            'projects' => $this->projects->board(CentreScope::ids($this->actor($request))),
            'can_manage' => $this->actor($request)->hasPermission('projects.manage'),
            'options' => [
                'types' => Projects::TYPES, 'evidence' => Projects::EVIDENCE, 'counted' => Projects::COUNTED,
                'programmes' => Programme::query()->where('status', 'active')->orderBy('title')->get(['id', 'title', 'code'])->toArray(),
                'centres' => Centre::query()->orderBy('name')->get(['id', 'name'])->toArray(),
            ],
        ]]);
    }

    public function show(Request $request, Project $project): JsonResponse
    {
        $scope = CentreScope::ids($this->actor($request));
        abort_if($scope !== null && $project->centres()->whereIn('centres.id', $scope)->doesntExist(), 404);

        return response()->json(['data' => $this->projects->summary($project->load(['centres', 'tranches']), $scope)
            + ['available_classes' => $this->available($project)]]);
    }

    public function store(Request $request): JsonResponse
    {
        $project = $this->projects->create($this->validated($request, true), $this->actor($request));

        return response()->json(['data' => $this->projects->summary($project->load(['centres', 'tranches']))], 201);
    }

    public function update(Request $request, Project $project): JsonResponse
    {
        $data = $this->validated($request, false) + $request->validate([
            'status' => ['sometimes', Rule::in(['active', 'closed'])],
            'sla' => ['sometimes', 'array', 'max:40'], 'sla.*.key' => ['nullable', 'string', 'max:40'], 'sla.*.label' => ['required', 'string', 'max:160'],
            'sla.*.due_on' => ['required', 'date_format:Y-m-d'], 'sla.*.done_on' => ['nullable', 'date_format:Y-m-d'],
            // U7-3b: an optional short screening test for applicants (up to 10 multiple-choice questions).
            'screening' => ['sometimes', 'nullable', 'array', 'max:10'], 'screening.*.question' => ['required', 'string', 'max:300'],
            'screening.*.options' => ['required', 'array', 'min:2', 'max:6'], 'screening.*.options.*' => ['required', 'string', 'max:160'], 'screening.*.answer' => ['required', 'integer', 'min:0', 'max:5'],
        ]);
        $project = $this->projects->update($project, $data, $this->actor($request));

        return response()->json(['data' => $this->projects->summary($project->load(['centres', 'tranches']))]);
    }

    public function tranches(Request $request, Project $project): JsonResponse
    {
        $data = $request->validate([
            'tranches' => ['present', 'array', 'max:12'], 'tranches.*.id' => ['nullable', 'uuid'], 'tranches.*.name' => ['required', 'string', 'max:160'],
            'tranches.*.percent' => ['nullable', 'numeric', 'min:0', 'max:100'], 'tranches.*.amount' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
            'tranches.*.due_on' => ['nullable', 'date_format:Y-m-d'], 'tranches.*.evidence' => ['array'], 'tranches.*.evidence.*' => [Rule::in(Projects::EVIDENCE)],
            'tranches.*.evidence_done' => ['array'], 'tranches.*.evidence_done.*' => [Rule::in(Projects::EVIDENCE)],
            'tranches.*.status' => ['nullable', Rule::in(['open', 'claimed', 'paid'])],
            'tranches.*.claimed_on' => ['nullable', 'date_format:Y-m-d'], 'tranches.*.paid_on' => ['nullable', 'date_format:Y-m-d'],
        ]);
        /** @var list<array<string, mixed>> $rows */
        $rows = $data['tranches'];
        $this->projects->tranches($project, $rows, $this->actor($request));

        return response()->json(['data' => $this->projects->summary($project->refresh()->load(['centres', 'tranches']))]);
    }

    /** Put a class in a project, or take it out (project_id null). */
    public function assign(Request $request, Cohort $cohort): JsonResponse
    {
        $data = $request->validate(['project_id' => ['nullable', 'uuid']]);
        $project = isset($data['project_id']) ? Project::query()->findOrFail($data['project_id']) : null;
        $this->projects->assignClass($cohort, $project, $this->actor($request));

        return response()->json(['data' => ['id' => $cohort->id, 'project_id' => $cohort->project_id]]);
    }

    /** @return list<array{id: string, name: string, centre: string, in_project: bool}> */
    private function available(Project $project): array
    {
        return Cohort::query()->with('centre')->whereNull('archived_at')->whereIn('programme_id', $project->programme_ids)
            ->whereIn('centre_id', $project->centres->pluck('id'))->where(fn ($q) => $q->whereNull('project_id')->orWhere('project_id', $project->id))
            ->orderBy('name')->get()->map(fn (Cohort $c) => ['id' => $c->id, 'name' => $c->name, 'centre' => $c->centre->name, 'in_project' => $c->project_id === $project->id])->values()->all();
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, bool $creating): array
    {
        $req = $creating ? 'required' : 'sometimes';

        return $request->validate([
            'name' => [$req, 'string', 'max:160'], 'funding_seta' => [$req, 'string', 'max:80'], 'contract_number' => ['nullable', 'string', 'max:80'],
            'type' => [$creating ? 'required' : 'prohibited', Rule::in(Projects::TYPES)],
            'programme_ids' => [$req, 'array', 'min:1', 'max:20'], 'programme_ids.*' => ['uuid'],
            'centre_ids' => [$req, 'array', 'min:1', 'max:50'], 'centre_ids.*' => ['uuid'],
            'intake_target' => [$req, 'integer', 'min:1', 'max:100000'],
            'starts_on' => [$req, 'date_format:Y-m-d'], 'ends_on' => [$req, 'date_format:Y-m-d', ...($creating ? ['after:starts_on'] : [])],
            'allowance' => ['nullable', 'numeric', 'min:0', 'max:1000000'], 'mentor_ratio' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);
    }

    private function actor(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
