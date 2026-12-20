<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Reports;

use App\Http\Controllers\Controller;
use App\Models\Cohort;
use App\Models\Tenant;
use App\Models\User;
use App\Reports\Seta\ExitReports;
use App\Reports\Seta\MictNlrd;
use App\Reports\Seta\MictSheets;
use App\Reports\Seta\MictVerificationReport;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/** SF-4a-2/3/4: MICT SETA's SoR, transcript and NLRD sheets and the verification report for a class (exit verification). */
final class MictSheetController extends Controller
{
    private const XLSX = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    private const DOCX = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';

    public function __construct(private readonly MictSheets $sheets, private readonly MictNlrd $nlrd, private readonly MictVerificationReport $report, private readonly ExitReports $exitReports, private readonly TenantContext $context) {}

    public function summary(Cohort $cohort): JsonResponse
    {
        $tenant = $this->tenant();

        return response()->json(['data' => [...$this->sheets->summary($tenant, $cohort), 'nlrd' => $this->nlrd->summary($tenant, $cohort), 'report' => $this->report->summary($cohort), 'exit_reports' => $this->exitReports->summary($cohort)]]);
    }

    public function sor(Request $request, Cohort $cohort): Response
    {
        return $this->file($this->sheets->sor($this->tenant(), $cohort, $this->actor($request)), 'mict-sor-'.Str::slug($cohort->name).'.xlsx');
    }

    public function transcript(Request $request, Cohort $cohort): Response
    {
        return $this->file($this->sheets->transcript($this->tenant(), $cohort, $this->actor($request)), 'mict-transcript-'.Str::slug($cohort->name).'.xlsx');
    }

    public function nlrd(Request $request, Cohort $cohort): Response
    {
        return $this->file($this->nlrd->sheet($this->tenant(), $cohort, $this->actor($request)), 'mict-nlrd-'.Str::slug($cohort->name).'.xlsx');
    }

    public function report(Request $request, Cohort $cohort): Response
    {
        return $this->file($this->report->docx($this->tenant(), $cohort, $this->actor($request)), 'mict-verification-report-'.Str::slug($cohort->name).'.docx', self::DOCX);
    }

    public function assessmentReport(Request $request, Cohort $cohort): Response
    {
        return $this->file($this->exitReports->assessmentPdf($this->tenant(), $cohort, $this->actor($request)), 'assessment-report-'.Str::slug($cohort->name).'.pdf', 'application/pdf');
    }

    public function moderationReport(Request $request, Cohort $cohort): Response
    {
        return $this->file($this->exitReports->moderationPdf($this->tenant(), $cohort, $this->actor($request)), 'moderation-report-'.Str::slug($cohort->name).'.pdf', 'application/pdf');
    }

    private function file(string $bytes, string $name, string $type = self::XLSX): Response
    {
        return response($bytes, 200, ['Content-Type' => $type, 'Content-Disposition' => 'attachment; filename="'.$name.'"', 'Cache-Control' => 'private, no-store']);
    }

    private function tenant(): Tenant
    {
        /** @var Tenant */
        return $this->context->tenant();
    }

    private function actor(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
