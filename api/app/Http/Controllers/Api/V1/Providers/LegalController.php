<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Providers;

use App\Http\Controllers\Controller;
use App\Identity\ConsentService;
use App\Models\Tenant;
use App\Models\User;
use App\Sites\LegalPages;
use App\Tenancy\DomainService;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** OB-5b: the academy's Terms of Use and POPIA notice: see the text in use, replace it with its own, or go back to the default. */
final class LegalController extends Controller
{
    public function __construct(private readonly LegalPages $legal, private readonly TenantContext $context, private readonly ConsentService $consents) {}

    public function show(): JsonResponse
    {
        return response()->json(['data' => $this->present($this->tenant())]);
    }

    public function update(Request $request, string $doc): JsonResponse
    {
        abort_unless(in_array($doc, LegalPages::DOCS, true), 404);
        $data = $request->validate(['body' => ['nullable', 'string', 'max:40000'], 'officer' => ['nullable', 'string', 'max:160'], 'reset' => ['sometimes', 'boolean']]);
        /** @var User $user */
        $user = $request->user();
        $tenant = $this->tenant();
        $this->legal->save($tenant, $doc, ($data['reset'] ?? false) ? null : ($data['body'] ?? null), array_key_exists('officer', $data) ? (string) ($data['officer'] ?? '') : null, $user);
        $this->consents->record($user, LegalPages::PURPOSE[$doc], true, $request); // the person who published it agrees to it; everyone else is asked

        return response()->json(['data' => $this->present($tenant->refresh())]);
    }

    /** @return array<string, mixed> */
    private function present(Tenant $tenant): array
    {
        $host = 'https://'.DomainService::primaryHost($tenant);
        $out = ['officer' => null];
        foreach (LegalPages::DOCS as $doc) {
            $page = $this->legal->get($tenant, $doc);
            $out['officer'] = $page['officer'];
            $out[$doc] = ['body' => $page['body'], 'custom' => $page['custom'], 'version' => $page['version'], 'updated_at' => $page['updated_at'], 'url' => $host.'/'.$doc];
        }

        return $out;
    }

    private function tenant(): Tenant
    {
        $tenant = $this->context->tenant();
        abort_if($tenant === null, 404);

        return $tenant;
    }
}
