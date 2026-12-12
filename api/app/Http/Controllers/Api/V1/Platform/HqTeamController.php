<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Platform;

use App\Http\Controllers\Controller;
use App\Identity\HqTeam;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Sprint V1b: HQ admins see the HQ team and invite people by email. Thin: the rules live in HqTeam. */
final class HqTeamController extends Controller
{
    public function __construct(private readonly HqTeam $team) {}

    public function index(): JsonResponse
    {
        return response()->json(['data' => $this->team->list()]);
    }

    public function invite(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'], 'email' => ['required', 'email:rfc', 'max:190'], 'role' => ['required', 'string', 'max:60'],
        ]);
        $this->team->invite($data['name'], $data['email'], $data['role'], $request->getSchemeAndHttpHost(), $this->actor($request));

        return response()->json(['data' => $this->team->list()], 201);
    }

    public function resend(Request $request, User $user): JsonResponse
    {
        $this->team->resend($user, $request->getSchemeAndHttpHost(), $this->actor($request));

        return response()->json(['message' => 'A new link is on its way.'], 202);
    }

    private function actor(Request $request): User
    {
        /** @var User $u */
        $u = $request->user();

        return $u;
    }
}
