<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Identity\KnownDevices;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * SEC-1a: the "This wasn't me, secure my account" link in a new-device alert. A POST from the page the link opens
 * (never a GET, so mail scanners that open links cannot trigger it).
 */
final class SecureAccountController extends Controller
{
    public function __construct(private readonly KnownDevices $devices) {}

    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate(['token' => ['required', 'string', 'max:100']]);
        $user = $this->devices->secure($data['token']);

        return response()->json(['data' => ['secured' => true, 'has_password' => $user->password !== null]]);
    }
}
