<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Exit;

use App\Apply\ApplyId;
use App\Audit\AuditLogger;
use App\Exit\ExitFiles;
use App\Exit\SetaQueries;
use App\Http\Controllers\Controller;
use App\Models\Cohort;
use App\Models\Enrolment;
use App\Models\SetaQuery;
use App\Models\User;
use App\Projects\CentreScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/** U7-5b: exit by route ("Ready for exit" per class), exit steps, the exit verification document and SETA queries. */
final class ExitController extends Controller
{
    public function __construct(private readonly ExitFiles $exits, private readonly SetaQueries $queries) {}

    public function cohort(Request $request, Cohort $cohort): JsonResponse
    {
        $this->inScope($request, $cohort);

        return response()->json(['data' => ['class' => $cohort->name] + $this->exits->cohort($cohort)])->header('Cache-Control', 'no-store');
    }

    public function step(Request $request, Enrolment $enrolment, string $key): JsonResponse
    {
        $this->inScope($request, $enrolment->cohort);
        $data = $request->validate(['done_on' => ['required', 'date_format:Y-m-d'], 'reference' => ['nullable', 'string', 'max:120'], 'note' => ['nullable', 'string', 'max:500']]);
        $this->exits->record($enrolment, $key, (string) $data['done_on'], $data['reference'] ?? null, $data['note'] ?? null, $this->actor($request));

        return response()->json(['data' => $this->exits->of($enrolment->refresh())]);
    }

    public function verification(Request $request, Cohort $cohort): JsonResponse
    {
        $this->inScope($request, $cohort);
        $doc = $this->exits->verification($cohort, $this->actor($request));

        return response()->json(['data' => ['id' => $doc->id, 'number' => $doc->number, 'status' => $doc->status, 'missing' => $doc->missing]], 201);
    }

    public function queries(Request $request): JsonResponse
    {
        $f = $request->validate(['cohort_id' => ['nullable', 'uuid'], 'status' => ['nullable', Rule::in(['open', 'closed'])]]);

        return response()->json(['data' => $this->queries->list($f)]);
    }

    public function openQuery(Request $request): JsonResponse
    {
        $data = $request->validate([
            'cohort_id' => ['nullable', 'uuid'], 'enrolment_id' => ['nullable', 'uuid'], 'project_id' => ['nullable', 'uuid'],
            'summary' => ['required', 'string', 'min:5', 'max:1000'], 'owner_id' => ['nullable', 'uuid'],
            'due_on' => ['nullable', 'date_format:Y-m-d'], 'raised_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
        ]);
        /** @var array{cohort_id?: string|null, enrolment_id?: string|null, project_id?: string|null, summary: string, owner_id?: string|null, due_on?: string|null, raised_on?: string|null} $data */
        $q = $this->queries->open($data, $this->actor($request));

        return response()->json(['data' => ['id' => $q->id]], 201);
    }

    public function closeQuery(Request $request, SetaQuery $query): JsonResponse
    {
        $data = $request->validate(['closing_note' => ['required', 'string', 'max:1000'], 'evidence' => ['nullable', 'file', 'max:8192', 'mimes:pdf,jpg,jpeg,png']]);
        $this->queries->close($query, (string) $data['closing_note'], $request->file('evidence'), $this->actor($request));

        return response()->json(['data' => ['id' => $query->id, 'status' => 'closed']]);
    }

    public function evidence(Request $request, SetaQuery $query, AuditLogger $audit): Response
    {
        abort_if($query->evidence_path === null, 404);
        $audit->record('seta_query.evidence_viewed', $query, null, [], $this->actor($request));
        $f = ApplyId::open($query->evidence_path);

        return response($f['data'], 200, ['Content-Type' => $f['mime'], 'Content-Disposition' => 'inline; filename="query-evidence"', 'Cache-Control' => 'private, no-store']);
    }

    /** A centre manager works only with their own centres' classes. */
    private function inScope(Request $request, Cohort $cohort): void
    {
        $scope = CentreScope::ids($this->actor($request));
        abort_if($scope !== null && ! in_array($cohort->centre_id, $scope, true), 403);
    }

    private function actor(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
