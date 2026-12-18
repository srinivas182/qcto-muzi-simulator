<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Apply;

use App\Apply\Interviews;
use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Models\Company;
use App\Models\CompanyAccess;
use App\Models\Interview;
use App\Models\InterviewSlot;
use App\Models\Project;
use App\Models\Tenant;
use App\Models\User;
use App\Projects\Companies;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * U7-3b: interviews for the provider (invite, slots, outcomes) and for a company contact (its own slots and
 * interviews on the project it can see).
 */
final class InterviewController extends Controller
{
    public function __construct(private readonly Interviews $interviews, private readonly Companies $companies) {}

    public function invite(Request $request, Application $application, TenantContext $context): JsonResponse
    {
        $data = $request->validate(['project_id' => ['nullable', 'uuid'], 'company_id' => ['nullable', 'uuid']]);
        $project = isset($data['project_id']) ? Project::query()->findOrFail($data['project_id']) : null;
        $company = isset($data['company_id']) ? Company::query()->findOrFail($data['company_id']) : null;
        /** @var Tenant $tenant */
        $tenant = $context->tenant();
        $r = $this->interviews->invite($tenant, $application->load('programme'), $project, $company, $this->actor($request));

        return response()->json(['data' => ['id' => $r['interview']->id, 'url' => $r['url'], 'channel' => $r['channel']]], 201);
    }

    /** The provider's view of a project's interviews and slots (all interviewers). */
    public function project(Project $project): JsonResponse
    {
        return response()->json(['data' => $this->board($project, null)]);
    }

    public function addSlot(Request $request): JsonResponse
    {
        $slot = $this->interviews->addSlot($this->slotData($request), $this->actor($request));

        return response()->json(['data' => Interviews::slot($slot)], 201);
    }

    public function removeSlot(InterviewSlot $slot): JsonResponse
    {
        $this->interviews->removeSlot($slot);

        return response()->json(['data' => ['removed' => true]]);
    }

    public function outcome(Request $request, Interview $interview): JsonResponse
    {
        $data = $request->validate(['outcome' => ['required', Rule::in(Interviews::OUTCOMES)], 'note' => ['nullable', 'string', 'max:500']]);
        $this->interviews->outcome($interview->load('application'), $data['outcome'], $data['note'] ?? null, $this->actor($request));

        return response()->json(['data' => ['id' => $interview->id, 'outcome' => $interview->outcome]]);
    }

    // ---- The company contact's side (only its own company's slots and interviews on its project).

    public function companyBoard(Request $request, Project $project): JsonResponse
    {
        return response()->json(['data' => $this->board($project, $this->access($request, $project))]);
    }

    public function companyAddSlot(Request $request, Project $project): JsonResponse
    {
        $access = $this->access($request, $project);
        $slot = $this->interviews->addSlot(['project_id' => $project->id, 'company_id' => $access->company_id] + $this->slotData($request, false), $this->actor($request));

        return response()->json(['data' => Interviews::slot($slot)], 201);
    }

    public function companyRemoveSlot(Request $request, Project $project, InterviewSlot $slot): JsonResponse
    {
        abort_unless($slot->company_id === $this->access($request, $project)->company_id, 404);
        $this->interviews->removeSlot($slot);

        return response()->json(['data' => ['removed' => true]]);
    }

    public function companyOutcome(Request $request, Project $project, Interview $interview): JsonResponse
    {
        abort_unless($interview->company_id === $this->access($request, $project)->company_id && $interview->project_id === $project->id, 404);

        return $this->outcome($request, $interview);
    }

    /** @return array<string, mixed> */
    private function board(Project $project, ?CompanyAccess $access): array
    {
        $interviews = Interview::query()->with(['application', 'slot', 'company'])->where('project_id', $project->id)->where('status', '!=', 'cancelled')
            ->when($access !== null, fn ($q) => $q->where('company_id', $access?->company_id))->latest()->get();
        $slots = InterviewSlot::query()->where('project_id', $project->id)->where('starts_at', '>', now()->subDay())
            ->when($access !== null, fn ($q) => $q->where('company_id', $access?->company_id))->orderBy('starts_at')->get();

        return [
            'interviews' => $interviews->map(fn (Interview $i) => ['id' => $i->id, 'name' => $i->application->first_names.' '.$i->application->surname, 'status' => $i->status,
                'outcome' => $i->outcome, 'company' => $i->company?->name, 'slot' => $i->slot !== null ? Interviews::slot($i->slot) : null,
                'screening' => $i->screening !== null ? ['score' => $i->screening['score'], 'of' => $i->screening['of']] : null, 'opened' => $i->verified_at !== null])->values()->all(),
            'slots' => $slots->map(fn (InterviewSlot $s) => Interviews::slot($s) + ['capacity' => $s->capacity, 'booked' => $interviews->where('slot_id', $s->id)->where('status', '!=', 'cancelled')->count(),
                'company_id' => $s->company_id])->values()->all(),
        ];
    }

    /** @return array{project_id?: string|null, company_id?: string|null, starts_at: string, minutes?: int|null, place: string, capacity?: int|null} */
    private function slotData(Request $request, bool $owner = true): array
    {
        /** @var array{project_id?: string|null, company_id?: string|null, starts_at: string, minutes?: int|null, place: string, capacity?: int|null} $data */
        $data = $request->validate([
            ...($owner ? ['project_id' => ['nullable', 'uuid'], 'company_id' => ['nullable', 'uuid']] : []),
            'starts_at' => ['required', 'date'], 'minutes' => ['nullable', 'integer', 'min:10', 'max:240'], 'place' => ['required', 'string', 'max:300'], 'capacity' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        return $data;
    }

    private function access(Request $request, Project $project): CompanyAccess
    {
        return $this->companies->accessFor($this->actor($request), $project);
    }

    private function actor(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
