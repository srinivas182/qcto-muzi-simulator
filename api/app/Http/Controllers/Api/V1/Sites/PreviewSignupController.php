<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Sites;

use App\Http\Controllers\Controller;
use App\Learning\LearnContent;
use App\Models\PreviewSignup;
use App\Models\Programme;
use App\Sites\PreviewSignups;
use App\Sites\ProviderSite;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Sprint C6b: free sign-up on an academy's Try page (public), the visitor's saved results, and the academy's list of
 * sign-ups (its leads). Thin: the rules live in PreviewSignups.
 */
final class PreviewSignupController extends Controller
{
    public function __construct(private readonly TenantContext $context, private readonly ProviderSite $sites, private readonly PreviewSignups $signups) {}

    public function store(Request $request): JsonResponse
    {
        $tenant = $this->context->tenant();
        abort_if($tenant === null, 404);
        $data = $request->validate([
            'programme' => ['required', 'string', 'max:120'], 'name' => ['required', 'string', 'min:2', 'max:80'],
            'email' => ['required', 'string', 'email:rfc', 'max:190'], 'consent' => ['accepted'], 'locale' => ['sometimes', 'string', 'max:5'],
        ], ['consent.accepted' => 'Tick the box to agree that the academy may keep your details and contact you.']);
        $programme = Programme::query()->whereIn('code', $this->sites->offered())->get()->first(fn (Programme $p) => Str::slug($p->title) === $data['programme']);
        abort_if($programme === null || $this->sites->taster($tenant, $programme->code) === null, 404);
        $r = $this->signups->signUp($tenant, $programme, $data['name'], $data['email'], LearnContent::locale($data['locale'] ?? 'en'));

        return $r['key'] === null
            ? response()->json(['data' => ['emailed' => true]], 202)
            : response()->json(['data' => ['key' => $r['key'], 'me' => $this->signups->me($r['signup'])]], 201);
    }

    /** The visitor finished a job: keep the best result. A preview, not a QCTO result. */
    public function run(Request $request): JsonResponse
    {
        $signup = $this->signup($request);
        $data = $request->validate(['sim' => ['required', 'string', 'max:40'], 'score' => ['required', 'integer', 'min:0', 'max:100'], 'stars' => ['required', 'integer', 'min:0', 'max:3']]);
        $programme = Programme::query()->findOrFail($signup->programme_id);
        abort_if($this->signups->playable($signup, $programme, $data['sim']) === null, 404);
        $this->signups->record($signup, $data['sim'], (int) $data['score'], (int) $data['stars']);

        return response()->json(['data' => $this->signups->me($signup)]);
    }

    /** The visitor opened the emailed link. */
    public function confirm(Request $request): JsonResponse
    {
        $signup = $this->signup($request);
        $this->signups->confirm($signup);

        return response()->json(['data' => $this->signups->me($signup)]);
    }

    /** The academy's free sign-ups (staff who manage learners). */
    public function index(): JsonResponse
    {
        return response()->json(['data' => $this->signups->list()]);
    }

    private function signup(Request $request): PreviewSignup
    {
        abort_if($this->context->tenant() === null, 404);
        $signup = $this->signups->byKey($request->header('X-Preview-Key'));
        abort_if($signup === null, 401, 'This sign-up was not found. Sign up again, or open the link in your email.');

        return $signup;
    }
}
