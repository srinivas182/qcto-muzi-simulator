<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Reports;

use App\Http\Controllers\Controller;
use App\Models\Cohort;
use App\Models\Tenant;
use App\Models\User;
use App\Reports\EnrolmentReport;
use App\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/** SF-4c: a class's SETA enrolment report, as a PDF or an Excel sheet. */
final class EnrolmentReportController extends Controller
{
    public function __invoke(Request $request, Cohort $cohort, EnrolmentReport $report, TenantContext $context): Response
    {
        $format = $request->query('format') === 'xlsx' ? 'xlsx' : 'pdf';
        /** @var Tenant $tenant */
        $tenant = $context->tenant();
        /** @var User $actor */
        $actor = $request->user();
        $name = 'enrolment-report-'.Str::slug($cohort->name);
        $bytes = $format === 'xlsx' ? $report->xlsx($tenant, $cohort, $actor) : $report->pdf($tenant, $cohort, $actor);

        return response($bytes, 200, [
            'Content-Type' => $format === 'xlsx' ? 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' : 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$name.'.'.$format.'"', 'Cache-Control' => 'private, no-store',
        ]);
    }
}
