<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Security\Threats;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * SEC-4: the edge server sends requests for well-known attack paths here (/.env, /.git/, /wp-login.php, /phpmyadmin …).
 * Nobody using the platform asks for them, so the address is blocked for a day and gets a plain 404.
 */
final class TrapController extends Controller
{
    public function __invoke(Request $request, Threats $threats): Response
    {
        $threats->record('trap', $request->ip(), null, ['path' => mb_substr((string) $request->header('X-Original-Path', $request->path()), 0, 200)], Threats::country($request));

        return response('Not found', 404);
    }
}
