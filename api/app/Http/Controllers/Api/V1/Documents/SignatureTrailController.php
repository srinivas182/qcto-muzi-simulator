<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Documents;

use App\Documents\SignatureTrail;
use App\Http\Controllers\Controller;
use App\Models\Cohort;
use App\Models\Enrolment;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** SF-4e-1: a class's signature trail, reminding whoever still owes a signature, and the printed trail. */
final class SignatureTrailController extends Controller
{
    public function __construct(private readonly SignatureTrail $trail, private readonly TenantContext $context) {}

    public function show(Cohort $cohort): JsonResponse
    {
        return response()->json(['data' => $this->trail->for($cohort)]);
    }

    public function remind(Request $request, Cohort $cohort): JsonResponse
    {
        $data = $request->validate(['enrolment_id' => ['required', 'uuid'], 'item' => ['required', Rule::in(SignatureTrail::ITEMS)]]);
        $e = Enrolment::query()->where('cohort_id', $cohort->id)->findOrFail($data['enrolment_id']);
        $channel = $this->trail->remind($this->tenant(), $e, (string) $data['item'], $this->actor($request));

        return response()->json(['data' => [...$this->trail->for($cohort), 'channel' => $channel]]);
    }

    public function pdf(Request $request, Cohort $cohort): Response
    {
        return response($this->trail->pdf($cohort, $this->tenant(), $this->actor($request)), 200, ['Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="signature-trail-'.Str::slug($cohort->name).'.pdf"', 'Cache-Control' => 'private, no-store']);
    }

    private function tenant(): Tenant
    {
        /** @var Tenant */
        return $this->context->tenant();
    }

    private function actor(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
