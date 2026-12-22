<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Sites;

use App\Http\Controllers\Controller;
use App\Models\Centre;
use App\Models\Tenant;
use App\Models\User;
use App\Sites\CentrePages;
use App\Sites\ProviderSite;
use App\Tenancy\DomainService;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** WT-4: a centre's page on the academy website, edited by the centre's own staff. */
final class CentrePageController extends Controller
{
    public function __construct(private readonly CentrePages $pages, private readonly ProviderSite $sites, private readonly TenantContext $context) {}

    /** The centres this person may edit, each with its page and public address. */
    public function index(Request $request): JsonResponse
    {
        $actor = $this->actor($request);
        $tenant = $this->context->tenant();
        abort_if($tenant === null, 404);
        $base = 'https://'.DomainService::primaryHost($tenant);
        $centres = Centre::query()->orderBy('name')->get()->filter(function (Centre $c) use ($actor): bool {
            try {
                $this->pages->assertCanEdit($actor, $c);

                return true;
            } catch (\Throwable) {
                return false;
            }
        })->map(fn (Centre $c) => ['id' => $c->id, 'name' => $c->name, 'url' => $base.'/centres/'.CentrePages::slug($c), 'page' => CentrePages::page($c)])->values();

        return response()->json(['data' => $centres]);
    }

    public function update(Request $request, Centre $centre): JsonResponse
    {
        $data = $request->validate(['show' => ['sometimes', 'boolean'], 'about' => ['nullable', 'string', 'max:1200'], 'hours' => ['nullable', 'string', 'max:100'],
            'whatsapp' => ['nullable', 'string', 'max:30'], 'photo' => ['nullable', 'string', 'max:300']]);

        return response()->json(['data' => $this->pages->save($this->actor($request), $centre, $data)]);
    }

    public function photo(Request $request, Centre $centre): JsonResponse
    {
        $this->pages->assertCanEdit($this->actor($request), $centre);
        $request->validate(['file' => ['required', 'file']]);
        $tenant = $this->context->tenant();
        abort_if(! $tenant instanceof Tenant, 404);

        return response()->json(['data' => ['url' => $this->sites->image($tenant, $request->file('file'))]], 201);
    }

    private function actor(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
