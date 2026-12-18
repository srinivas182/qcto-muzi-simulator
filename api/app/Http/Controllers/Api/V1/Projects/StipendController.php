<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Projects;

use App\Apply\ApplyId;
use App\Audit\AuditLogger;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Project;
use App\Models\StipendProof;
use App\Models\User;
use App\Projects\Companies;
use App\Projects\Stipends;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * U7-4b: monthly stipend proof. Finance (stipends.manage) sees every payer and opens the files; a company contact
 * uploads and sees only its own months.
 */
final class StipendController extends Controller
{
    public function __construct(private readonly Stipends $stipends) {}

    public function index(Project $project): JsonResponse
    {
        return response()->json(['data' => $this->stipends->months($project)]);
    }

    public function store(Request $request, Project $project): JsonResponse
    {
        $data = $this->validated($request) + $request->validate(['company_id' => ['nullable', 'uuid']]);
        $company = isset($data['company_id']) ? Company::query()->findOrFail($data['company_id']) : null;
        $proof = $this->stipends->upload($project, $company, (string) $data['month'], $request->file('register'), $request->file('statement'),
            isset($data['learners_paid']) ? (int) $data['learners_paid'] : null, isset($data['amount']) ? (float) $data['amount'] : null, $this->actor($request));

        return response()->json(['data' => ['id' => $proof->id]], 201);
    }

    public function file(Request $request, StipendProof $proof, string $which, AuditLogger $audit): Response
    {
        $path = $which === 'register' ? $proof->register_path : $proof->statement_path;
        abort_if($path === null, 404);
        $audit->record('stipends.viewed', $proof, null, ['which' => $which], $this->actor($request));
        $f = ApplyId::open($path);

        return response($f['data'], 200, ['Content-Type' => $f['mime'], 'Content-Disposition' => 'inline; filename="'.$which.'-'.$proof->month->format('Y-m').'"', 'Cache-Control' => 'private, no-store']);
    }

    public function companyIndex(Request $request, Project $project, Companies $companies): JsonResponse
    {
        $access = $companies->accessFor($this->actor($request), $project);

        return response()->json(['data' => $this->stipends->months($project, $access->company_id)]);
    }

    public function companyStore(Request $request, Project $project, Companies $companies): JsonResponse
    {
        $access = $companies->accessFor($this->actor($request), $project);
        $data = $this->validated($request);
        $proof = $this->stipends->upload($project, $access->company, (string) $data['month'], $request->file('register'), $request->file('statement'),
            isset($data['learners_paid']) ? (int) $data['learners_paid'] : null, isset($data['amount']) ? (float) $data['amount'] : null, $this->actor($request));

        return response()->json(['data' => ['id' => $proof->id]], 201);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate([
            'month' => ['required', 'date_format:Y-m'], 'register' => ['nullable', 'file', 'max:8192'], 'statement' => ['nullable', 'file', 'max:8192'],
            'learners_paid' => ['nullable', 'integer', 'min:0', 'max:10000'], 'amount' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
        ]);
    }

    private function actor(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
