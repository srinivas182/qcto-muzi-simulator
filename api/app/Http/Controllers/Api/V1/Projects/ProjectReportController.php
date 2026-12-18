<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Projects;

use App\Audit\AuditLogger;
use App\Http\Controllers\Controller;
use App\Models\GeneratedDocument;
use App\Models\Project;
use App\Models\ProjectTranche;
use App\Models\User;
use App\Projects\ProjectReports;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** U7-5a: monitoring reports from live data, and tranche claim packs. */
final class ProjectReportController extends Controller
{
    public function __construct(private readonly ProjectReports $reports) {}

    public function index(Project $project): JsonResponse
    {
        return response()->json(['data' => $this->reports->list($project)]);
    }

    public function store(Request $request, Project $project): JsonResponse
    {
        $data = $request->validate(['key' => ['required', 'string', 'regex:/^report_\d{1,2}$/'], 'final' => ['sometimes', 'boolean'], 'typed' => ['sometimes', 'array'], 'typed.*' => ['nullable', 'string', 'max:3000'], 'issues' => ['nullable', 'string', 'max:3000']]);
        $doc = $this->reports->monitoring($project, (string) $data['key'], array_map(fn ($v) => $v === null ? null : (string) $v, (array) ($data['typed'] ?? [])), (bool) ($data['final'] ?? false), $this->actor($request), isset($data['issues']) ? (string) $data['issues'] : null);

        return response()->json(['data' => ['id' => $doc->id, 'number' => $doc->number, 'status' => $doc->status, 'missing' => $doc->missing, 'subject' => $doc->subject]], 201);
    }

    public function file(Request $request, Project $project, GeneratedDocument $document, AuditLogger $audit): StreamedResponse
    {
        abort_if($document->project_id !== $project->id || $document->file_path === null, 404);
        $audit->record('document.downloaded', $document, null, ['number' => $document->number], $this->actor($request));

        return Storage::disk('local')->download($document->file_path, $document->number.'.pdf', ['Cache-Control' => 'private, no-store']);
    }

    public function claimPack(Request $request, Project $project, ProjectTranche $tranche): BinaryFileResponse
    {
        $user = $this->actor($request);
        $pack = $this->reports->claimPack($project, $tranche, $user->hasPermission('stipends.manage'), $user);

        return response()->download($pack['path'], $pack['name'], ['Content-Type' => 'application/zip', 'Cache-Control' => 'private, no-store'])->deleteFileAfterSend();
    }

    private function actor(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
