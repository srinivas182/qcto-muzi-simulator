<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Platform;

use App\Audit\AuditLogger;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Security\SecurityOverview;
use App\Security\Threats;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** SEC-4: HQ → Security. What the attack watch saw, and lifting a block early. */
final class SecurityController extends Controller
{
    public function __construct(private readonly SecurityOverview $overview) {}

    public function show(): JsonResponse
    {
        return response()->json(['data' => $this->overview->data()]);
    }

    public function lift(Request $request, string $ip, Threats $threats, AuditLogger $audit): JsonResponse
    {
        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            throw ValidationException::withMessages(['ip' => 'That is not an IP address.']);
        }
        /** @var User $user */
        $user = $request->user();
        $threats->lift($ip, $user);
        $audit->record('security.block_lifted', null, null, ['ip' => $ip], $user);

        return response()->json(['data' => $this->overview->data()]);
    }
}
