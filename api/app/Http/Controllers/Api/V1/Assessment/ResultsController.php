<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Assessment;

use App\Assessment\PortfolioExport;
use App\Assessment\Readiness;
use App\Assessment\StatementOfResults;
use App\Http\Controllers\Controller;
use App\Jobs\BuildCohortPortfolio;
use App\Models\Cohort;
use App\Models\Enrolment;
use App\Models\Learner;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Statements of Results and EISA readiness (Sprint 5.5). */
final class ResultsController extends Controller
{
    public function __construct(private readonly StatementOfResults $sor, private readonly TenantContext $context) {}

    /** A cohort at a glance: each learner's three components, blockers and Statement of Results. */
    public function cohort(Cohort $cohort): JsonResponse
    {
        $enrolments = Enrolment::query()->with('learner')->where('cohort_id', $cohort->id)->whereIn('status', ['enrolled', 'active', 'completed'])->get();
        $rows = collect(Readiness::many($enrolments))->sortBy('learner')->values();

        return response()->json(['data' => [
            'cohort' => ['id' => $cohort->id, 'name' => $cohort->name, 'qualification_id' => $cohort->qcto_qualification_id],
            'learners' => $rows->all(),
            'summary' => ['total' => $rows->count(), 'sor_ready' => $rows->where('sor_ready', true)->whereNull('sor')->count(), 'sor_issued' => $rows->whereNotNull('sor')->count(), 'eisa_ready' => $rows->where('eisa_ready', true)->count()],
        ]]);
    }

    public function show(Enrolment $enrolment): JsonResponse
    {
        return response()->json(['data' => Readiness::of($enrolment->load('learner'))]);
    }

    /** Learner: my way to the Statement of Results. */
    public function mine(Request $request, Enrolment $enrolment): JsonResponse
    {
        if (! Learner::query()->where('user_id', $this->user($request)->id)->whereKey($enrolment->learner_id)->exists()) {
            throw new NotFoundHttpException;
        }

        return response()->json(['data' => Readiness::of($enrolment->load('learner'))]);
    }

    public function issue(Request $request, Enrolment $enrolment): JsonResponse
    {
        $this->sor->issue($this->tenant(), $enrolment, $this->user($request));

        return response()->json(['data' => Readiness::of($enrolment->refresh()->load('learner'))], 201);
    }

    /** Portfolio of Evidence (ZIP) for one learner. */
    public function portfolio(Request $request, Enrolment $enrolment, PortfolioExport $export): BinaryFileResponse
    {
        $path = $export->learner($this->tenant(), $enrolment->load('learner'), $this->user($request));
        $name = 'poe-'.Str::slug($enrolment->learner->surname.' '.$enrolment->learner->first_names).'.zip';

        return response()->download($path, $name, ['Content-Type' => 'application/zip', 'Cache-Control' => 'private, no-store'])->deleteFileAfterSend();
    }

    /** Portfolio of Evidence (ZIP) for a whole cohort, a folder per learner. */
    public function cohortPortfolio(Request $request, Cohort $cohort, PortfolioExport $export): BinaryFileResponse|JsonResponse
    {
        if (Enrolment::query()->where('cohort_id', $cohort->id)->whereIn('status', ['enrolled', 'active', 'completed'])->count() > PortfolioExport::BACKGROUND_FROM) {
            // Big cohorts: build in the background; the page polls the export and downloads it when ready.
            $id = (string) Str::uuid();
            Cache::put(BuildCohortPortfolio::key($id), ['status' => 'building', 'user' => $this->user($request)->id, 'tenant' => $this->tenant()->id, 'name' => 'poe-'.Str::slug($cohort->name).'.zip'], now()->addHours(PortfolioExport::EXPORTS_HOURS));
            BuildCohortPortfolio::dispatch($id, $this->tenant()->id, $cohort->id, $this->user($request)->id);

            return response()->json(['data' => ['export_id' => $id, 'status' => (string) (Cache::get(BuildCohortPortfolio::key($id))['status'] ?? 'building')]], 202);
        }
        $path = $export->cohort($this->tenant(), $cohort, $this->user($request));

        return response()->download($path, 'poe-'.Str::slug($cohort->name).'.zip', ['Content-Type' => 'application/zip', 'Cache-Control' => 'private, no-store'])->deleteFileAfterSend();
    }

    /** A background export: its status, or the ZIP once ready (only for the person who asked). */
    public function export(Request $request, string $id): JsonResponse|StreamedResponse
    {
        $state = preg_match('/^[0-9a-f-]{36}$/', $id) === 1 ? Cache::get(BuildCohortPortfolio::key($id)) : null;
        if (! is_array($state) || ($state['user'] ?? null) !== $this->user($request)->id || ($state['tenant'] ?? null) !== $this->tenant()->id) {
            throw new NotFoundHttpException;
        }
        if (($state['status'] ?? '') !== 'ready') {
            return response()->json(['data' => ['export_id' => $id, 'status' => $state['status'] ?? 'building']], 202);
        }

        return Storage::disk('local')->download((string) $state['path'], (string) ($state['name'] ?? 'poe.zip'), ['Content-Type' => 'application/zip', 'Cache-Control' => 'private, no-store']);
    }

    /** Staff with eisa.manage, or the learner for their own statement. */
    public function pdf(Request $request, Enrolment $enrolment): Response
    {
        $user = $this->user($request);
        $own = Learner::query()->where('user_id', $user->id)->whereKey($enrolment->learner_id)->exists();
        if (! $own && ! $user->hasPermission('eisa.manage')) {
            throw new NotFoundHttpException;
        }
        $pdf = $this->sor->pdf($this->tenant(), $enrolment, $user, $own || $user->hasPermission('learners.reveal_id'));

        return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="statement-of-results-'.$enrolment->sor_number.'.pdf"', 'Cache-Control' => 'private, no-store']);
    }

    private function tenant(): Tenant
    {
        return $this->context->tenant() ?? throw new NotFoundHttpException;
    }

    private function user(Request $request): User
    {
        /** @var User $u */
        $u = $request->user();

        return $u;
    }
}
