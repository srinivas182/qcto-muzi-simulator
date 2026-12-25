<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Assessment;

use App\Attendance\PracticalReview;
use App\Attendance\PracticalSettings;
use App\Http\Controllers\Api\V1\Learn\PracticalLogController;
use App\Http\Controllers\Controller;
use App\Identity\AcademyStaff;
use App\Models\AssessmentDecision;
use App\Models\PracticalPhoto;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** PE-1b: the assessor's class review of practical work from class, and the academy's setting for it. */
final class PracticalReviewController extends Controller
{
    public function __construct(private readonly PracticalReview $review) {}

    public function index(Request $request): JsonResponse
    {
        $this->allowed($request);

        return response()->json(['data' => $this->review->waiting($this->user($request))])->header('Cache-Control', 'no-store');
    }

    public function decide(Request $request): JsonResponse
    {
        $this->allowed($request);
        $data = $request->validate([
            'record_ids' => ['required', 'array', 'min:1', 'max:200'], 'record_ids.*' => ['uuid'], 'result' => ['required', Rule::in(['competent', 'not_yet'])],
            'feedback' => ['required', 'string', 'max:2000'], 'flags_checked' => ['nullable', 'boolean'],
            'declaration' => ['accepted'],
        ], ['declaration.accepted' => 'Tick the declaration to sign off.']);
        $done = $this->review->decide($this->user($request), array_values($data['record_ids']), $data['result'], $data['feedback'], (bool) ($data['flags_checked'] ?? false));

        return response()->json(['data' => $this->review->waiting($this->user($request)), 'decided' => array_map(fn (AssessmentDecision $d) => $d->id, $done)], 201);
    }

    public function photo(Request $request, PracticalPhoto $photo): Response
    {
        $this->allowed($request);

        return PracticalLogController::file($photo->path);
    }

    public function settings(TenantContext $context): JsonResponse
    {
        $tenant = $context->tenant() ?? throw new NotFoundHttpException;

        return response()->json(['data' => $this->settingsOut($tenant)]);
    }

    /** @return array<string, mixed> the setting, with the staff and roles to choose from */
    private function settingsOut(Tenant $tenant): array
    {
        $team = app(AcademyStaff::class)->list();

        return PracticalSettings::of($tenant) + [
            'staff' => array_map(fn (array $p) => ['id' => $p['id'], 'name' => $p['name'], 'roles' => array_column($p['roles'], 'name')], $team['staff']),
            'roles' => $team['roles'],
        ];
    }

    public function updateSettings(Request $request, TenantContext $context, PracticalSettings $settings): JsonResponse
    {
        $tenant = $context->tenant() ?? throw new NotFoundHttpException;
        $data = $request->validate([
            'who' => ['sometimes', Rule::in(PracticalSettings::WHO)], 'role_keys' => ['sometimes', 'array', 'max:20'], 'role_keys.*' => ['string', 'max:40'],
            'user_ids' => ['sometimes', 'array', 'max:100'], 'user_ids.*' => ['uuid'], 'recorder_may_sign' => ['sometimes', 'boolean'],
            'photo_years' => ['sometimes', 'integer', 'min:1', 'max:10'],
        ]);
        $settings->configure($tenant, $data, $this->user($request));

        return response()->json(['data' => $this->settingsOut($tenant->refresh())]);
    }

    private function allowed(Request $request): void
    {
        if (! PracticalSettings::maySignOff($this->user($request))) {
            throw new AccessDeniedHttpException('The academy has not set you to sign off practical work.');
        }
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
