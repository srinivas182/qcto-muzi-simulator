<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Apply;

use App\Apply\Contracts;
use App\Audit\AuditLogger;
use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Models\Contract;
use App\Models\Enrolment;
use App\Models\Learner;
use App\Models\LearnerBankAccount;
use App\Models\Project;
use App\Models\SignatureRequest;
use App\Models\Tenant;
use App\Models\User;
use App\Sites\Applications;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * U7-3c: the provider's side of contracting: start or restart, follow the signatures, resend a link, sign in person,
 * replace a learner (within the project's replacement window) and, for finance, the stipend bank account.
 */
final class ContractController extends Controller
{
    public function __construct(private readonly Contracts $contracts, private readonly TenantContext $context) {}

    public function start(Request $request, Enrolment $enrolment): JsonResponse
    {
        $c = $this->contracts->start($this->tenant(), $enrolment, $this->actor($request));

        return response()->json(['data' => Contracts::present($c)], 201);
    }

    /** Every learner in the project's classes with their contract. */
    public function project(Project $project): JsonResponse
    {
        $enrolments = Enrolment::query()->with(['learner', 'cohort'])->whereIn('cohort_id', $project->cohorts()->select('id'))->whereIn('status', Enrolment::CURRENT)->get();
        $contracts = Contract::query()->whereIn('enrolment_id', $enrolments->pluck('id'))->where('status', '!=', 'cancelled')->get()->keyBy('enrolment_id');

        return response()->json(['data' => [
            'replacement_until' => $project->cohorts()->min('starts_on') !== null ? Carbon::parse((string) $project->cohorts()->min('starts_on'))->addMonths($project->replacement_months)->toDateString() : null,
            'learners' => $enrolments->map(fn (Enrolment $e) => ['enrolment_id' => $e->id, 'name' => $e->learner->fullName(), 'class' => $e->cohort->name, 'contract_status' => $e->contract_status,
                'contract' => ($c = $contracts->get($e->id)) !== null ? Contracts::present($c) : null])->sortBy('name')->values()->all(),
        ]]);
    }

    public function resend(Request $request, SignatureRequest $signature): JsonResponse
    {
        $this->contracts->resend($this->tenant(), $signature->load('contract'), $this->actor($request));

        return response()->json(['data' => Contracts::present($signature->contract)]);
    }

    public function inPersonCode(SignatureRequest $signature): JsonResponse
    {
        $this->contracts->sendInPersonCode($signature);

        return response()->json(['data' => ['sent' => true]]);
    }

    public function inPerson(Request $request, SignatureRequest $signature): JsonResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:160'], 'code' => ['required', 'string', 'max:10'],
            'latitude' => ['required', 'numeric'], 'longitude' => ['required', 'numeric'], 'accuracy' => ['nullable', 'integer', 'min:0', 'max:100000']]);
        /** @var array{name: string, code: string, latitude: float, longitude: float, accuracy?: int|null} $data */
        $data['latitude'] = (float) $data['latitude'];
        $data['longitude'] = (float) $data['longitude'];
        $r = $this->contracts->signInPerson($this->tenant(), $signature->load('contract.enrolment.cohort.centre'), $data, $this->actor($request), $request->ip());

        return response()->json(['data' => Contracts::present($r->contract)]);
    }

    /** Replace a learner who left, only within the project's replacement window after the class started. */
    public function replace(Request $request, Enrolment $enrolment, Applications $applications, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate(['application_id' => ['required', 'uuid']]);
        $cohort = $enrolment->cohort;
        $project = $cohort->project_id !== null ? Project::query()->find($cohort->project_id) : null;
        $months = $project->replacement_months ?? 3;
        if (today()->gt($cohort->starts_on->copy()->addMonths($months))) {
            throw ValidationException::withMessages(['enrolment' => "Learners can be replaced only in the first {$months} months of the class (until {$cohort->starts_on->copy()->addMonths($months)->toDateString()})."]);
        }
        $application = Application::query()->findOrFail($data['application_id']);
        $enrolment->update(['status' => 'withdrawn', 'ended_at' => now(), 'reason' => 'Replaced']);
        $r = $applications->accept($this->tenant(), $application, $cohort, $this->actor($request));
        $audit->record('enrolment.replaced', $enrolment, null, ['by' => $r['application']->enrolment_id], $this->actor($request));

        return response()->json(['data' => ['enrolment_id' => $r['application']->enrolment_id, 'contract_id' => $r['contract_id'], 'contract_missing' => $r['contract_missing']]]);
    }

    /** Finance only: the learner's stipend bank account (each look is recorded). */
    public function bank(Request $request, Learner $learner, AuditLogger $audit): JsonResponse
    {
        $account = LearnerBankAccount::query()->where('learner_id', $learner->id)->first();
        abort_if($account === null, 404, 'No bank account yet. The learner adds it when signing.');
        $audit->record('learner.bank_viewed', $learner, null, [], $this->actor($request));

        return response()->json(['data' => $account->details_encrypted])->header('Cache-Control', 'no-store');
    }

    private function tenant(): Tenant
    {
        /** @var Tenant $t */
        $t = $this->context->tenant();

        return $t;
    }

    private function actor(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
