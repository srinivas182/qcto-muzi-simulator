<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Documents;

use App\Documents\AcceptanceLetter;
use App\Documents\Induction;
use App\Documents\SigningEvidence;
use App\Http\Controllers\Controller;
use App\Models\Enrolment;
use App\Models\InductionRecord;
use App\Models\IssuedDocument;
use App\Models\Learner;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** SF-3c: the induction checklist — the learner signs in the app, the academy countersigns and the PDF is issued. */
final class InductionController extends Controller
{
    public function __construct(private readonly TenantContext $context, private readonly Induction $induction) {}

    /** The learner's classes still waiting for their induction signature. */
    public function pending(Request $request): JsonResponse
    {
        $learner = $this->learner($request);
        $rows = $learner === null ? collect() : Enrolment::query()->with(['programme', 'cohort'])->where('learner_id', $learner->id)
            ->whereIn('status', Enrolment::CURRENT)->whereNull('induction_waived_at')->whereNotIn('id', InductionRecord::query()->select('enrolment_id'))->get();

        return response()->json(['data' => $rows->map(fn (Enrolment $e) => ['enrolment_id' => $e->id, 'programme' => $e->programme->title, 'class' => $e->cohort->name])->values()->all()]);
    }

    public function show(Request $request, Enrolment $enrolment): JsonResponse
    {
        $this->own($request, $enrolment);
        $record = InductionRecord::query()->where('enrolment_id', $enrolment->id)->first();
        $enrolment->loadMissing(['learner', 'programme']);

        return response()->json(['data' => [
            'status' => Induction::status($record), 'programme' => $enrolment->programme->title, 'full_name' => $enrolment->learner->fullName(),
            'items' => $record !== null ? array_column($record->items, 'text') : Induction::items($this->tenant()),
            'learner_signed_at' => $record?->learner_signed_at->toIso8601String(), 'staff_signed_at' => $record?->staff_signed_at?->toIso8601String(),
        ]]);
    }

    public function sign(Request $request, Enrolment $enrolment): JsonResponse
    {
        $this->own($request, $enrolment);
        $data = $request->validate(['ticks' => ['required', 'array', 'max:40'], 'ticks.*' => ['boolean'], 'name' => ['required', 'string', 'max:160'], ...SigningEvidence::rules()]);
        /** @var list<bool> $ticks */
        $ticks = array_values(array_map(fn ($v) => (bool) $v, $data['ticks']));
        $this->induction->learnerSign($this->tenant(), $enrolment, $ticks, $data['name'], $request->ip(), $request->userAgent(),
            SigningEvidence::capture($request, $data, 'signed_in', SigningEvidence::who($this->user($request))));

        return $this->show($request, $enrolment);
    }

    /** 5c-3: let the learner start before signing (with a reason). */
    public function waive(Request $request, Enrolment $enrolment): JsonResponse
    {
        $reason = (string) $request->validate(['reason' => ['required', 'string', 'min:5', 'max:300']])['reason'];
        $this->induction->waive($enrolment, $reason, $this->user($request));

        return response()->json(['data' => ['waived' => true]]);
    }

    public function countersign(Request $request, Enrolment $enrolment): JsonResponse
    {
        $geo = $request->validate(SigningEvidence::rules());
        $record = $this->induction->countersign($this->tenant(), $enrolment, $this->user($request), SigningEvidence::capture($request, $geo, 'signed_in', SigningEvidence::who($this->user($request))));

        return response()->json(['data' => ['status' => Induction::status($record)]]);
    }

    /** The signed checklist as issued (staff, or the learner). */
    public function pdf(Request $request, Enrolment $enrolment): Response
    {
        if (! $this->user($request)->hasPermission('learners.view')) {
            $this->own($request, $enrolment);
        }
        $record = InductionRecord::query()->where('enrolment_id', $enrolment->id)->first();
        $doc = $record?->issued_document_id !== null ? IssuedDocument::query()->find($record->issued_document_id) : null;
        $pdf = $doc === null ? null : AcceptanceLetter::file($doc);
        if ($doc === null || $pdf === null) {
            throw new NotFoundHttpException('The induction checklist is not countersigned yet.');
        }

        return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.$doc->number.'-induction.pdf"', 'Cache-Control' => 'private, no-store']);
    }

    private function own(Request $request, Enrolment $e): void
    {
        $learner = $this->learner($request);
        if ($learner === null || $e->learner_id !== $learner->id) {
            throw new NotFoundHttpException;
        }
    }

    private function learner(Request $request): ?Learner
    {
        return Learner::query()->where('user_id', $this->user($request)->id)->first();
    }

    private function tenant(): Tenant
    {
        /** @var Tenant */
        return $this->context->tenant();
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
