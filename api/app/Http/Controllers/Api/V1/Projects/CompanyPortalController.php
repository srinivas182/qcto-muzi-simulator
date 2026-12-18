<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Projects;

use App\Http\Controllers\Controller;
use App\Models\CompanyAccess;
use App\Models\Enrolment;
use App\Models\Project;
use App\Models\User;
use App\Projects\Companies;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * U7-2b: a contracting company's back office: the projects it can see (until each end date), its learners there,
 * and placing each one with a site and mentor.
 */
final class CompanyPortalController extends Controller
{
    public function __construct(private readonly Companies $companies) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->companies->openFor($this->actor($request))->map(fn (CompanyAccess $a) => [
            'project_id' => $a->project_id, 'project' => $a->project->name, 'company' => $a->company->name, 'ends_on' => $a->ends_on->toDateString(),
            'learners' => Enrolment::query()->where('company_id', $a->company_id)->whereIn('cohort_id', $a->project->cohorts()->select('id'))->whereIn('status', Enrolment::CURRENT)->count(),
        ])->values()->all()]);
    }

    public function show(Request $request, Project $project): JsonResponse
    {
        $user = $this->actor($request);

        return response()->json(['data' => $this->companies->portal($this->companies->accessFor($user, $project), $user)]);
    }

    public function place(Request $request, Project $project, Enrolment $enrolment): JsonResponse
    {
        $data = $request->validate(['site' => ['nullable', 'string', 'max:160'], 'mentor_name' => ['required', 'string', 'max:120'],
            'mentor_phone' => ['required', 'string', 'max:30'], 'starts_on' => ['required', 'date_format:Y-m-d']]);
        $user = $this->actor($request);
        /** @var array{site?: string|null, mentor_name: string, mentor_phone: string, starts_on: string} $data */
        $r = $this->companies->place($this->companies->accessFor($user, $project), $enrolment->load('cohort'), $data, $user);

        return response()->json(['data' => $r]);
    }

    private function actor(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
