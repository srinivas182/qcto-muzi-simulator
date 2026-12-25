<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Learners;

use App\Audit\AuditLogger;
use App\Http\Controllers\Controller;
use App\Identity\LearnerDeviceCheck;
use App\Identity\PasswordResetService;
use App\Learners\LearnerDirectory;
use App\Learners\NameRequests;
use App\Models\Enrolment;
use App\Models\Learner;
use App\Models\NameRequest;
use App\Models\Tenant;
use App\Models\User;
use App\Staff\AttendanceRisk;
use App\Tenancy\DomainService;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Provider: learners (list, add, import, change, invite, deactivate, reveal ID). */
final class LearnerController extends Controller
{
    public function __construct(
        private readonly LearnerDirectory $directory,
        private readonly TenantContext $context,
        private readonly AuditLogger $audit,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate(['q' => ['nullable', 'string', 'max:80'], 'status' => ['nullable', Rule::in([Learner::INVITED, Learner::ACTIVE, Learner::INACTIVE])]]);
        $q = trim((string) ($filters['q'] ?? ''));
        $learners = Learner::query()
            ->when($filters['status'] ?? null, fn ($query, $s) => $query->where('status', $s))
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w
                ->where('first_names', 'ilike', "%{$q}%")->orWhere('surname', 'ilike', "%{$q}%")
                ->orWhere('phone', 'like', '%'.preg_replace('/\D/', '', $q).'%')->orWhere('email', 'ilike', "%{$q}%")
                ->orWhere('id_last4', $q)))
            ->orderBy('surname')->orderBy('first_names')->limit(500)->get();
        $counts = Learner::query()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        return response()->json(['data' => $learners->map(fn (Learner $l) => LearnerDirectory::present($l))->all(), 'counts' => $counts]);
    }

    public function show(Learner $learner): JsonResponse
    {
        // Attendance per current class (Sprint 8.5): below 80% is flagged on the profile.
        $current = Enrolment::query()->with('cohort:id,name')->where('learner_id', $learner->id)->whereIn('status', Enrolment::CURRENT)->get();
        $rates = AttendanceRisk::rates($current->pluck('id')->all());

        return response()->json(['data' => LearnerDirectory::present($learner) + ['attendance' => $current->map(fn (Enrolment $e) => [
            'enrolment_id' => $e->id, 'cohort' => $e->cohort->name, 'rate' => $rates[$e->id] ?? null, 'at_risk' => ($rates[$e->id] ?? 100) < AttendanceRisk::THRESHOLD,
        ])->values()->all()]]);
    }

    public function store(Request $request): JsonResponse
    {
        $input = $request->validate($this->rules() + ['invite' => ['sometimes', 'boolean']]);
        $learner = $this->directory->create($this->tenant(), $input, $this->actor($request), (bool) ($input['invite'] ?? false));

        return response()->json(['data' => LearnerDirectory::present($learner)], 201);
    }

    public function update(Request $request, Learner $learner): JsonResponse
    {
        $input = $request->validate($this->rules(true) + ['qcto_learner_number' => ['sometimes', 'nullable', 'string', 'max:40']]);

        return response()->json(['data' => LearnerDirectory::present($this->directory->update($learner, $input, $this->actor($request)))]);
    }

    public function import(Request $request): JsonResponse
    {
        $data = $request->validate([
            'rows' => ['required', 'array', 'min:1', 'max:'.LearnerDirectory::MAX_IMPORT_ROWS],
            'rows.*' => ['array'],
            'dry_run' => ['required', 'boolean'],
            'invite' => ['sometimes', 'boolean'],
        ]);
        /** @var list<array<string, mixed>> $rows */
        $rows = array_values(array_map(fn ($r) => array_map(fn ($v) => is_scalar($v) ? (string) $v : '', (array) $r), (array) $data['rows']));

        return response()->json(['data' => $this->directory->import($this->tenant(), $rows, (bool) $data['dry_run'], (bool) ($data['invite'] ?? false), $this->actor($request))]);
    }

    public function invite(Request $request, Learner $learner): JsonResponse
    {
        return response()->json(['data' => $this->directory->invite($this->tenant(), $learner, $this->actor($request))]);
    }

    /** 5c-3: approve (the learner's name changes everywhere) or decline a name correction. */
    public function decideName(Request $request, NameRequest $nameRequest, NameRequests $names): JsonResponse
    {
        $data = $request->validate(['approve' => ['required', 'boolean'], 'note' => ['nullable', 'string', 'max:300']]);
        $names->decide($nameRequest, (bool) $data['approve'], $data['note'] ?? null, $this->actor($request));

        return response()->json(['data' => LearnerDirectory::present($nameRequest->learner->refresh())]);
    }

    /** OB-5c: email the learner a link to choose a password (they keep signing in with a phone code too). */
    public function passwordLink(Request $request, Learner $learner, PasswordResetService $resets): JsonResponse
    {
        $user = $learner->user_id !== null ? User::query()->find($learner->user_id) : null;
        if ($user === null) {
            throw ValidationException::withMessages(['learner' => 'This learner has not joined yet. Send the invitation first.']);
        }
        $email = $user->email ?? $learner->email;
        if ($email === null || $email === '') {
            throw ValidationException::withMessages(['email' => 'Add the learner\'s email first, then send the link.']);
        }
        $tenant = $this->tenant();
        $resets->setupLink($user, $email, 'https://'.DomainService::primaryHost($tenant), $tenant->name);
        $this->audit->record('learners.password_link', $learner, null, [], $this->actor($request));

        return response()->json(['data' => ['sent_to' => $email]]);
    }

    /** SEC-1d option A: a one-time code for a learner signing in on a new phone, shown to the facilitator in class. */
    public function newPhoneCode(Request $request, Learner $learner, LearnerDeviceCheck $check): JsonResponse
    {
        $user = $learner->user_id !== null ? User::query()->find($learner->user_id) : null;
        if ($user === null) {
            throw ValidationException::withMessages(['learner' => 'This learner has not joined yet. Send the invitation first.']);
        }

        return response()->json(['data' => ['code' => $check->issueClassCode($user, $this->actor($request)), 'minutes' => LearnerDeviceCheck::CODE_MINUTES]]);
    }

    public function status(Request $request, Learner $learner): JsonResponse
    {
        $data = $request->validate(['active' => ['required', 'boolean']]);

        return response()->json(['data' => LearnerDirectory::present($this->directory->setActive($learner, (bool) $data['active'], $this->actor($request)))]);
    }

    public function revealId(Request $request, Learner $learner): JsonResponse
    {
        return response()->json(['data' => ['id_number' => $this->directory->reveal($learner, $this->actor($request))]])->header('Cache-Control', 'no-store');
    }

    /** @return array<string, list<mixed>> */
    private function rules(bool $updating = false): array
    {
        $req = $updating ? 'sometimes' : 'required';

        return [
            'first_names' => [$req, 'string', 'max:120'],
            'surname' => [$req, 'string', 'max:120'],
            'id_type' => [$updating ? 'sometimes' : 'nullable', Rule::in(['sa_id', 'passport'])],
            'id_number' => [$updating ? 'sometimes' : 'required', 'nullable', 'string', 'max:30'],
            'date_of_birth' => ['sometimes', 'nullable', 'date', 'before:today'],
            'gender' => ['sometimes', 'nullable', Rule::in(['female', 'male'])],
            'phone' => ['sometimes', 'nullable', 'string', 'max:20'],
            'email' => ['sometimes', 'nullable', 'string', 'max:190'],
            'home_language' => ['sometimes', 'nullable', Rule::in(Learner::LANGUAGES)],
        ];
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
