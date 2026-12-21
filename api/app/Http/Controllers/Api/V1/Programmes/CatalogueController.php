<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Programmes;

use App\Http\Controllers\Controller;
use App\Models\LicencePool;
use App\Models\Programme;
use App\Models\Tenant;
use App\Programmes\ProgrammeCatalogue;
use App\Programmes\ProviderProgrammes;
use App\Programmes\Readiness;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;

/** Provider view of the catalogue: published versions only, plus the provider's own checklist and additions. */
final class CatalogueController extends Controller
{
    public function __construct(
        private readonly ProgrammeCatalogue $catalogue,
        private readonly ProviderProgrammes $provider,
        private readonly TenantContext $context,
    ) {}

    public function index(): JsonResponse
    {
        // Srini, 21 Dec 2026: an academy sees the programmes it holds seats for, and the ones ready for learners that it
        // could add, never programmes still being built.
        $held = Programme::query()->whereIn('id', LicencePool::query()->whereIn('status', [LicencePool::ACTIVE, LicencePool::PENDING])->select('programme_id'))->pluck('code')->all();
        $live = app(Readiness::class)->liveCodes();
        $list = array_values(array_filter($this->catalogue->published(), fn (array $p) => in_array($p['code'], $held, true) || in_array($p['code'], $live, true)));

        return response()->json(['data' => array_map(fn (array $p) => $p + ['held' => in_array($p['code'], $held, true)], $list)]);
    }

    public function show(Programme $programme): JsonResponse
    {
        $content = $programme->status === 'active' ? $this->catalogue->publishedVersion($programme) : null;
        abort_if($content === null, 404);
        /** @var Tenant $tenant */
        $tenant = $this->context->tenant();

        return response()->json(['data' => $content, 'provider' => $this->provider->view($programme, $tenant)]);
    }
}
