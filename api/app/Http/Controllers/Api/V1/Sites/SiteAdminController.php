<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Sites;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Models\User;
use App\Sites\ProviderSite;
use App\Sites\SitePages;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/** Sprint 10.2: the website builder. Edit a draft, preview it, publish it. */
final class SiteAdminController extends Controller
{
    public function __construct(private readonly TenantContext $context, private readonly ProviderSite $sites, private readonly SitePages $pages) {}

    public function show(): JsonResponse
    {
        return response()->json(['data' => $this->sites->editor($this->tenant())]);
    }

    public function update(Request $request): JsonResponse
    {
        $request->validate(['draft' => ['required', 'array']]);

        return response()->json(['data' => $this->sites->saveDraft($this->tenant(), (array) $request->input('draft'), $this->actor($request))]);
    }

    public function publish(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->sites->publish($this->tenant(), $this->actor($request))]);
    }

    public function image(Request $request): JsonResponse
    {
        $request->validate(['file' => ['required', 'file']]);

        return response()->json(['data' => ['url' => $this->sites->image($this->tenant(), $request->file('file'))]], 201);
    }

    /** The draft as visitors would see it, for the builder's preview frame. */
    public function preview(Request $request): Response
    {
        $data = $request->validate(['page' => ['sometimes', Rule::in(['home', 'programme', 'apply', 'employers', 'about'])], 'lang' => ['sometimes', Rule::in(SitePages::LOCALES)]]);
        $tenant = $this->tenant();
        $site = $this->sites->live($tenant, true);
        abort_if($site === null, 404);
        $page = $data['page'] ?? 'home';
        $extra = match ($page) {
            'programme' => ['p' => $site['list'][0] ?? abort(404)],
            'apply' => ['old' => [], 'errors' => []],
            default => [],
        };

        return response($this->pages->render($tenant, $site, $page, $data['lang'] ?? 'en', $extra, true), 200, ['Content-Type' => 'text/html; charset=UTF-8', 'Cache-Control' => 'no-store']);
    }

    private function tenant(): Tenant
    {
        $tenant = $this->context->tenant();
        abort_if($tenant === null, 404);

        return $tenant;
    }

    private function actor(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
