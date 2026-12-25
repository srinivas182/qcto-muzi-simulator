<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Access;

use App\Http\Controllers\Controller;
use App\Identity\TwoStepAdmin;
use App\Identity\TwoStepPolicy;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** SEC-1d: the academy's (or HQ's own) team: who still has to set up two-step sign-in, and the reset for a lost phone. */
final class TwoStepTeamController extends Controller
{
    public function __construct(private readonly TwoStepAdmin $admin, private readonly TwoStepPolicy $policy, private readonly TenantContext $context) {}

    public function index(): JsonResponse
    {
        $hq = $this->context->isPlatform();

        return response()->json(['data' => [
            'required' => $this->policy->isRequired(),
            'grace_ends' => $this->policy->requiredSince()?->copy()->addDays(TwoStepPolicy::GRACE_DAYS)->toIso8601String(),
            'counts' => $this->admin->counts($hq ? true : null),
            'waiting' => $this->admin->waiting($hq),
        ]]);
    }

    public function reset(Request $request, string $user): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        // Row-level security limits this to the current academy; HQ can reset anyone (a TP admin who lost a phone).
        $person = User::query()->findOrFail($user);
        $this->admin->reset($person, $actor);

        return response()->json(['message' => 'Two-step sign-in was reset. They set it up again at their next sign-in.']);
    }
}
