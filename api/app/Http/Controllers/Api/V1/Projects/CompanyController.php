<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Projects;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\CompanyAccess;
use App\Models\Enrolment;
use App\Models\Project;
use App\Models\Tenant;
use App\Models\User;
use App\Projects\Companies;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * U7-2b: the provider's side of contracting companies: records, adding them to projects, putting learners with
 * them, and the company contacts' time-limited access.
 */
final class CompanyController extends Controller
{
    public function __construct(private readonly Companies $companies) {}

    public function index(): JsonResponse
    {
        return response()->json(['data' => Company::query()->orderBy('name')->get()->map(fn (Company $c) => $this->present($c))->values()->all()]);
    }

    public function store(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->present($this->companies->save(null, $this->validated($request, true), $this->actor($request)))], 201);
    }

    public function update(Request $request, Company $company): JsonResponse
    {
        return response()->json(['data' => $this->present($this->companies->save($company, $this->validated($request, false), $this->actor($request)))]);
    }

    /** The project's companies, their contacts' access, and its learners with the company each is with. */
    public function project(Project $project): JsonResponse
    {
        $accesses = CompanyAccess::query()->where('project_id', $project->id)->orderBy('name')->get();
        $learners = Enrolment::query()->with(['learner', 'cohort.centre'])->whereIn('cohort_id', $project->cohorts()->select('id'))->whereIn('status', Enrolment::CURRENT)->get();

        return response()->json(['data' => [
            'companies' => $project->companies()->orderBy('name')->get()->map(fn (Company $c) => $this->present($c) + [
                'access' => $accesses->where('company_id', $c->id)->map(fn (CompanyAccess $a) => ['id' => $a->id, 'name' => $a->name, 'ends_on' => $a->ends_on->toDateString(),
                    'open' => $a->isOpen(), 'joined' => $a->user_id !== null, 'ended' => $a->revoked_at !== null])->values()->all(),
            ])->values()->all(),
            'learners' => $learners->map(fn (Enrolment $e) => ['enrolment_id' => $e->id, 'name' => $e->learner->fullName(), 'class' => $e->cohort->name, 'centre' => $e->cohort->centre->name, 'company_id' => $e->company_id])
                ->sortBy('name')->values()->all(),
        ]]);
    }

    public function attach(Request $request, Project $project): JsonResponse
    {
        $data = $request->validate(['company_id' => ['required', 'uuid']]);
        $this->companies->attach($project, Company::query()->findOrFail($data['company_id']), $this->actor($request));

        return $this->project($project);
    }

    public function assign(Request $request, Enrolment $enrolment): JsonResponse
    {
        $data = $request->validate(['company_id' => ['nullable', 'uuid']]);
        $company = isset($data['company_id']) ? Company::query()->findOrFail($data['company_id']) : null;
        $this->companies->assignLearner($enrolment->load('cohort'), $company, $this->actor($request));

        return response()->json(['data' => ['enrolment_id' => $enrolment->id, 'company_id' => $enrolment->company_id]]);
    }

    public function invite(Request $request, Project $project, Company $company, TenantContext $context): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'], 'phone' => ['nullable', 'string', 'max:30', 'required_without:email'],
            'email' => ['nullable', 'email', 'max:160', 'required_without:phone'], 'ends_on' => ['nullable', 'date_format:Y-m-d'],
        ]);
        /** @var Tenant $tenant */
        $tenant = $context->tenant();
        $r = $this->companies->invite($tenant, $project, $company, $data['name'], $data['phone'] ?? null, $data['email'] ?? null, $data['ends_on'] ?? null, $this->actor($request));

        return response()->json(['data' => ['id' => $r['access']->id, 'url' => $r['url'], 'channel' => $r['channel'], 'ends_on' => $r['access']->ends_on->toDateString()]], 201);
    }

    public function extend(Request $request, CompanyAccess $access): JsonResponse
    {
        $data = $request->validate(['ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:today']]);
        $a = $this->companies->extend($access, $data['ends_on'], $this->actor($request));

        return response()->json(['data' => ['id' => $a->id, 'ends_on' => $a->ends_on->toDateString(), 'open' => $a->isOpen()]]);
    }

    public function end(Request $request, CompanyAccess $access): JsonResponse
    {
        $a = $this->companies->end($access, $this->actor($request));

        return response()->json(['data' => ['id' => $a->id, 'open' => $a->isOpen()]]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, bool $creating): array
    {
        return $request->validate([
            'name' => [$creating ? 'required' : 'sometimes', 'string', 'max:160'], 'registration_number' => ['nullable', 'string', 'max:40'],
            'sdl_number' => ['nullable', 'string', 'max:20'], 'address' => ['nullable', 'string', 'max:300'], 'contact_name' => ['nullable', 'string', 'max:120'],
            'contact_phone' => ['nullable', 'string', 'max:30'], 'contact_email' => ['nullable', 'email', 'max:160'],
        ]);
    }

    /** @return array<string, mixed> */
    private function present(Company $c): array
    {
        return $c->only(['id', 'name', 'registration_number', 'sdl_number', 'address', 'contact_name', 'contact_phone', 'contact_email']);
    }

    private function actor(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
