<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Reports;

use App\Audit\AuditLogger;
use App\Http\Controllers\Controller;
use App\Models\Cohort;
use App\Models\Enrolment;
use App\Models\Learner;
use App\Models\Tenant;
use App\Models\User;
use App\Reports\PerformanceReports;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Consolidated performance reports (Sprint 9.1): one learner, one class. */
final class PerformanceController extends Controller
{
    public function __construct(private readonly PerformanceReports $reports, private readonly AuditLogger $audit) {}

    /** Staff, moderators and QCTO verifiers: one learner's consolidated report. */
    public function learner(Enrolment $enrolment): JsonResponse
    {
        return response()->json(['data' => $this->reports->learner($enrolment) + ['other_programmes' => $this->reports->otherProgrammes($enrolment)]])->header('Cache-Control', 'private, no-store');
    }

    /** The learner's own report ("My report"). */
    public function mine(Request $request, Enrolment $enrolment): JsonResponse
    {
        $this->own($request, $enrolment);

        return $this->learner($enrolment);
    }

    /** The report as a PDF, for the staff member or the learner themself (audited). */
    public function pdf(Request $request, Enrolment $enrolment): Response
    {
        $user = $this->actor($request);
        $own = Learner::query()->whereKey($enrolment->learner_id)->where('user_id', $user->id)->exists();
        if (! $own && ! $user->hasPermission('reports.view') && ! $user->hasPermission('review_pack.view')) {
            throw new NotFoundHttpException;
        }
        $report = $this->reports->learner($enrolment);
        $html = view('reports.learner', ['r' => $report, 'tenant' => Tenant::query()->findOrFail($enrolment->tenant_id)])->render();
        $options = new Options;
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');
        $pdf = new Dompdf($options);
        $pdf->loadHtml($html);
        $pdf->setPaper('A4');
        $pdf->render();
        $this->audit->record('reports.learner_downloaded', $enrolment, null, ['own' => $own], $user);
        $name = 'report-'.Str::slug($report['learner']['name']).'.pdf';

        return response((string) $pdf->output(), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.$name.'"', 'Cache-Control' => 'private, no-store']);
    }

    public function cohort(Cohort $cohort): JsonResponse
    {
        return response()->json(['data' => $this->reports->cohort($cohort)])->header('Cache-Control', 'private, no-store');
    }

    private function own(Request $request, Enrolment $enrolment): void
    {
        if (! Learner::query()->whereKey($enrolment->learner_id)->where('user_id', $this->actor($request)->id)->exists()) {
            throw new NotFoundHttpException;
        }
    }

    private function actor(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
