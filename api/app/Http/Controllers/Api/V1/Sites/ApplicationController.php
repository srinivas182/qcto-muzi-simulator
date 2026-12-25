<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Sites;

use App\Apply\ApplyId;
use App\Audit\AuditLogger;
use App\Documents\SpreadsheetPdf;
use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Models\Cohort;
use App\Models\Opening;
use App\Models\Tenant;
use App\Models\User;
use App\Sites\Applications;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Sprint 10.3: the provider's applications inbox. */
final class ApplicationController extends Controller
{
    public function __construct(private readonly TenantContext $context, private readonly Applications $applications, private readonly AuditLogger $audit) {}

    public function index(Request $request): JsonResponse
    {
        $f = $request->validate(['status' => ['sometimes', 'nullable', Rule::in(Application::STATUSES)], 'q' => ['sometimes', 'nullable', 'string', 'max:80'], 'programme' => ['sometimes', 'nullable', 'string', 'max:20'],
            'opening' => ['sometimes', 'nullable', 'uuid'], 'project' => ['sometimes', 'nullable', 'uuid']]); // OB-7
        $list = $this->applications->list($f);
        $classes = Cohort::query()->whereNull('archived_at')->with('programme:id,code')->orderByDesc('starts_on')->get(['id', 'name', 'programme_id', 'starts_on'])
            ->map(fn (Cohort $c) => ['id' => $c->id, 'name' => $c->name, 'programme' => $c->programme->code, 'starts_on' => $c->starts_on->toDateString()])->values();

        $openings = Opening::query()->latest()->get(['id', 'title', 'status'])->map(fn (Opening $o) => ['id' => $o->id, 'title' => $o->title, 'status' => $o->status])->values();

        return response()->json($list + ['classes' => $classes, 'openings' => $openings]);
    }

    public function update(Request $request, Application $application): JsonResponse
    {
        $data = $request->validate(['status' => ['required', 'string'], 'note' => ['sometimes', 'nullable', 'string', 'max:1000']]);
        $app = $this->applications->move($application, $data['status'], $data['note'] ?? null, $this->actor($request));

        return response()->json(['data' => Applications::present($app->load('programme', 'centre'))]);
    }

    public function accept(Request $request, Application $application): JsonResponse
    {
        $data = $request->validate(['cohort_id' => ['required', 'uuid']]);
        $cohort = Cohort::query()->findOrFail($data['cohort_id']);
        $r = $this->applications->accept($this->tenant(), $application, $cohort, $this->actor($request));

        return response()->json(['data' => Applications::present($r['application']->load('programme', 'centre')), 'learner_id' => $r['learner_id'], 'invite_url' => $r['invite_url'],
            'contract_id' => $r['contract_id'], 'contract_missing' => $r['contract_missing']]);
    }

    /** U7-3a: the applicant's ID photo or certified copy (decrypted for this view only; every look is recorded). */
    public function document(Request $request, Application $application, string $which): Response
    {
        $path = match ($which) {
            'id' => $application->id_document_path, 'certified' => $application->certified_copy_path, 'cv' => $application->cv_path, default => null
        };
        abort_if($path === null, 404);
        /** @var User $actor */
        $actor = $request->user();
        $this->audit->record('applications.document_viewed', $application, null, ['which' => $which], $actor);
        $file = ApplyId::open($path);
        // OB-11 (Varad: "Admin not able to view learner CV"): a Word CV is shown as a PDF on the page when asked
        // (?as=pdf), so the academy reads it without downloading; the original stays as it was uploaded.
        $word = ['application/msword' => 'doc', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx'];
        if ($request->query('as') === 'pdf' && isset($word[$file['mime']])) {
            $file = ['data' => SpreadsheetPdf::convert($file['data'], $word[$file['mime']], 'This Word file could not be shown. Download it to open it.'), 'mime' => 'application/pdf'];
        }

        return response($file['data'], 200, ['Content-Type' => $file['mime'], 'Content-Disposition' => 'inline; filename="'.$which.'-'.$application->id_last4.'"', 'Cache-Control' => 'private, no-store']);
    }

    public function csv(Request $request): StreamedResponse
    {
        $rows = $this->applications->list(['status' => $request->query('status') ?: null])['data'];
        $this->audit->record('applications.exported', null, null, ['count' => count($rows)], $this->actor($request));

        // OB-13 (Varad #17): answers in words, clear headings, and phone numbers Excel keeps as typed.
        /** @var array<string, string> $grades */
        $grades = trans('site.grades', [], 'en');
        /** @var array<string, string> $heard */
        $heard = trans('site.heard', [], 'en');
        $status = ['new' => 'New', 'contacted' => 'Contacted', 'accepted' => 'Accepted', 'waitlist' => 'Waiting list', 'declined' => 'Declined'];
        $phone = fn (?string $p) => $p === null ? null : (preg_match('/^\+27(\d{2})(\d{3})(\d{4})$/', $p, $m) === 1 ? "0{$m[1]} {$m[2]} {$m[3]}" : (preg_match('/^(\+\d{1,3})(\d+)$/', $p, $m) === 1 ? "{$m[1]} {$m[2]}" : $p));
        // A cell that would start a formula gets a leading quote; a phone number in this form is safe as it is.
        $safe = fn ($v) => is_string($v) && preg_match('/^[=+\-@]/', $v) === 1 && preg_match('/^\+\d{1,3} \d+$/', $v) !== 1 ? "'".$v : $v;

        return response()->streamDownload(function () use ($rows, $grades, $heard, $status, $phone, $safe): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Applied on', 'Status', 'First names', 'Surname', 'ID (last 4)', 'Mobile', 'Email', 'Programme', 'Centre', 'Would like to start', 'Highest school or study level', 'How they heard about us', 'Note']);
            foreach ($rows as $r) {
                fputcsv($out, array_map($safe, [
                    substr($r['created_at'], 0, 10), $status[$r['status']] ?? $r['status'], $r['first_names'], $r['surname'], $r['id_last4'], $phone($r['phone']), $r['email'], $r['programme']['title'],
                    $r['centre'], $r['start'], $r['highest_grade'] === null ? null : ($grades[$r['highest_grade']] ?? $r['highest_grade']), $r['heard_from'] === null ? null : ($heard[$r['heard_from']] ?? $r['heard_from']), $r['note'],
                ]));
            }
            fclose($out);
        }, 'applications.csv', ['Content-Type' => 'text/csv']);
    }

    private function tenant(): Tenant
    {
        $tenant = $this->context->tenant();
        abort_if($tenant === null, 404);

        return $tenant;
    }

    private function actor(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
