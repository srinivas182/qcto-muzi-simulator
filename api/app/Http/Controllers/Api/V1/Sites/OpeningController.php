<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Sites;

use App\Http\Controllers\Controller;
use App\Models\Centre;
use App\Models\Company;
use App\Models\Opening;
use App\Models\Programme;
use App\Models\Project;
use App\Models\User;
use App\Sites\Openings;
use App\Sites\ProviderSite;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** OB-7: the academy's learnership openings (each with its own page and apply link on the website). */
final class OpeningController extends Controller
{
    public function __construct(private readonly Openings $openings) {}

    public function index(ProviderSite $site): JsonResponse
    {
        $projects = Project::query()->where('status', 'active')->with('companies:id,name')->orderBy('name')->get();

        return response()->json([
            'data' => Opening::query()->with(['programme', 'project', 'company', 'centre'])->latest()->get()->map(fn (Opening $o) => Openings::present($o))->values()->all(),
            // What an opening can be linked to: active projects with their programmes and host companies.
            'projects' => $projects->map(fn (Project $p) => ['id' => $p->id, 'name' => $p->name, 'seta' => $p->funding_seta, 'type' => $p->type, 'programme_ids' => $p->programme_ids,
                'allowance_cents' => $p->allowance_cents, 'companies' => $p->companies->map(fn (Company $c) => ['id' => $c->id, 'name' => $c->name])->values()->all()])->values()->all(),
            // The programmes the academy offers (an opening's apply form only takes these).
            'programmes' => Programme::query()->whereIn('code', $site->offered())->orderBy('position')->get(['id', 'code', 'title'])->map(fn (Programme $p) => ['id' => $p->id, 'code' => $p->code, 'title' => $p->title])->values()->all(),
            'centres' => Centre::query()->orderBy('name')->get(['id', 'name'])->map(fn (Centre $c) => ['id' => $c->id, 'name' => $c->name])->values()->all(),
        ])->header('Cache-Control', 'no-store');
    }

    public function store(Request $request): JsonResponse
    {
        return response()->json(['data' => Openings::present($this->openings->save(null, $this->data($request), $this->actor($request))->load(['programme', 'project', 'company', 'centre']))], 201);
    }

    public function update(Request $request, Opening $opening): JsonResponse
    {
        return response()->json(['data' => Openings::present($this->openings->save($opening, $this->data($request), $this->actor($request))->load(['programme', 'project', 'company', 'centre']))]);
    }

    /** @return array{title: string, programme: string, project_id?: string|null, centre_id?: string|null, company_id?: string|null, summary?: string|null, requirements?: string|null, seats?: int|null, closes_on?: string|null, status?: string} */
    private function data(Request $request): array
    {
        /** @var array{title: string, programme: string, project_id?: string|null, centre_id?: string|null, company_id?: string|null, summary?: string|null, requirements?: string|null, seats?: int|null, closes_on?: string|null, status?: string} $data */
        $data = $request->validate([
            'title' => ['required', 'string', 'min:5', 'max:160'], 'programme' => ['required', 'string', 'max:20'],
            'project_id' => ['nullable', 'uuid'], 'centre_id' => ['nullable', 'uuid', Rule::exists('centres', 'id')], 'company_id' => ['nullable', 'uuid'],
            'summary' => ['nullable', 'string', 'max:1500'], 'requirements' => ['nullable', 'string', 'max:1500'], 'seats' => ['nullable', 'integer', 'min:1', 'max:5000'],
            'closes_on' => ['nullable', 'date'], 'status' => ['sometimes', Rule::in(['draft', 'open', 'closed'])],
        ]);

        return $data;
    }

    private function actor(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
