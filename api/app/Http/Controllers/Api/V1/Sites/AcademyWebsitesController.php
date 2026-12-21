<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Sites;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Tenancy\DomainService;
use Illuminate\Http\JsonResponse;

/** WT-4: HQ's view of every academy's website: its address, design, and whether it is live or has unpublished changes. */
final class AcademyWebsitesController extends Controller
{
    public function index(): JsonResponse
    {
        $rows = Tenant::query()->orderBy('name')->get()->map(function (Tenant $t): array {
            $site = is_array($t->site) ? $t->site : null;

            return [
                'id' => $t->id, 'name' => $t->name, 'url' => 'https://'.DomainService::primaryHost($t),
                'layout' => $site['layout'] ?? null,
                'live' => $site !== null && (bool) ($site['enabled'] ?? true),
                'published_at' => $t->site_published_at?->toIso8601String(),
                'changes_waiting' => $t->site_draft !== null && $t->site_draft !== $t->site,
            ];
        })->values();

        return response()->json(['data' => $rows]);
    }
}
