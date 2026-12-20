<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Access;

use App\Http\Controllers\Controller;
use App\Identity\AcademyStaff;
use App\Models\Invitation;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** CS-1: the academy's staff page: who works here, invite someone, change a role or centres. */
final class AcademyStaffController extends Controller
{
    public function __construct(private readonly AcademyStaff $staff, private readonly TenantContext $context) {}

    public function index(): JsonResponse
    {
        return response()->json(['data' => $this->staff->list()]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'], 'email' => ['required', 'email:rfc', 'max:190'], 'role' => ['required', 'string', 'max:40'],
            'centres' => ['nullable', 'array', 'max:50'], 'centres.*' => ['uuid'],
        ]);
        /** @var Tenant $tenant */
        $tenant = $this->context->tenant();
        /** @var list<string>|null $centres */
        $centres = $data['centres'] ?? null;
        $invitation = $this->staff->invite($tenant, $data['name'], $data['email'], $data['role'], $centres, $this->actor($request));

        return response()->json(['data' => $this->staff->list(), 'invite' => ['id' => $invitation->id, 'url' => $this->staff->lastUrl]], 201);
    }

    /** 20 Dec 2026: send an invitation again, for example when the first email did not arrive. */
    public function resend(Request $request, string $invitation): JsonResponse
    {
        /** @var Tenant $tenant */
        $tenant = $this->context->tenant();
        $new = $this->staff->resend($tenant, Invitation::query()->findOrFail($invitation), $this->actor($request));

        return response()->json(['data' => $this->staff->list(), 'invite' => ['id' => $new->id, 'url' => $this->staff->lastUrl]]);
    }

    public function update(Request $request, string $user): JsonResponse
    {
        $data = $request->validate(['role' => ['required', 'string', 'max:40'], 'centres' => ['nullable', 'array', 'max:50'], 'centres.*' => ['uuid']]);
        /** @var list<string>|null $centres */
        $centres = $data['centres'] ?? null;
        $this->staff->change(User::query()->findOrFail($user), $data['role'], $centres, $this->actor($request));

        return response()->json(['data' => $this->staff->list()]);
    }

    private function actor(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
