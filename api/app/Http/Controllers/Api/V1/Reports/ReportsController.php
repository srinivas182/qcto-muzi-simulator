<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Reports;

use App\Audit\AuditLogger;
use App\Http\Controllers\Controller;
use App\Models\Programme;
use App\Models\User;
use App\Reports\HqReports;
use App\Reports\ProviderReports;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/** The provider's reports page and HQ's reports (Sprint 9.3), with CSV exports (audited). */
final class ReportsController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function provider(ProviderReports $reports): JsonResponse
    {
        return response()->json(['data' => $reports->build()])->header('Cache-Control', 'private, no-store');
    }

    public function providerCsv(Request $request, ProviderReports $reports): Response
    {
        $table = $request->validate(['table' => ['required', Rule::in(['trends', 'classes', 'seats', 'programmes'])]])['table'];
        $now = CarbonImmutable::now('Africa/Johannesburg');
        $rows = match ($table) {
            'trends' => $reports->trends($now), 'classes' => $reports->classes($now), 'seats' => $reports->seats(), default => $reports->programmes($now),
        };
        $this->audit->record('reports.exported', null, null, ['table' => $table], $this->actor($request));

        return $this->csv(ProviderReports::csv($rows), "report-{$table}-{$now->toDateString()}.csv");
    }

    public function hq(HqReports $reports): JsonResponse
    {
        return response()->json(['data' => ['providers' => $reports->providers(), 'programmes' => $reports->programmes()]])->header('Cache-Control', 'private, no-store');
    }

    public function hqSimulators(Programme $programme, HqReports $reports): JsonResponse
    {
        return response()->json(['data' => ['programme' => ['code' => $programme->code, 'title' => $programme->title], 'simulators' => $reports->simulators($programme)]])->header('Cache-Control', 'private, no-store');
    }

    public function hqCsv(Request $request, HqReports $reports): Response
    {
        $table = $request->validate(['table' => ['required', Rule::in(['providers', 'programmes'])]])['table'];
        $rows = $table === 'providers' ? $reports->providers() : $reports->programmes();
        $this->audit->record('reports.exported', null, null, ['table' => "hq.{$table}"], $this->actor($request));

        return $this->csv(ProviderReports::csv($rows), "hq-{$table}-".now()->toDateString().'.csv');
    }

    private function csv(string $body, string $name): Response
    {
        return response($body, 200, ['Content-Type' => 'text/csv; charset=utf-8', 'Content-Disposition' => 'attachment; filename="'.$name.'"', 'Cache-Control' => 'private, no-store']);
    }

    private function actor(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
