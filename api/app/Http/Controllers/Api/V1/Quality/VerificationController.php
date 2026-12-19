<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Quality;

use App\Http\Controllers\Controller;
use App\Models\Cohort;
use App\Models\Tenant;
use App\Models\User;
use App\Quality\VerificationReadiness;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/** SF-4d: a class's moderation and verification readiness: the checklist, ticking a check, and the printed copy. */
final class VerificationController extends Controller
{
    public function __construct(private readonly VerificationReadiness $readiness, private readonly TenantContext $context) {}

    public function show(Cohort $cohort): JsonResponse
    {
        return response()->json(['data' => $this->readiness->for($cohort, $this->tenant())]);
    }

    public function tick(Request $request, Cohort $cohort, string $key): JsonResponse
    {
        $data = $request->validate(['done' => ['required', 'boolean'], 'note' => ['nullable', 'string', 'max:500']]);
        $this->readiness->tick($cohort, $key, (bool) $data['done'], isset($data['note']) ? (string) $data['note'] : null, $this->actor($request));

        return $this->show($cohort);
    }

    public function pdf(Request $request, Cohort $cohort): Response
    {
        return response($this->readiness->pdf($cohort, $this->tenant(), $this->actor($request)), 200, ['Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="verification-readiness-'.Str::slug($cohort->name).'.pdf"', 'Cache-Control' => 'private, no-store']);
    }

    private function tenant(): Tenant
    {
        /** @var Tenant */
        return $this->context->tenant();
    }

    private function actor(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
