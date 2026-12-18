<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Apply;

use App\Apply\Contracts;
use App\Http\Controllers\Controller;
use App\Models\GeneratedDocument;
use App\Models\Project;
use App\Models\SignatureRequest;
use App\Models\Tenant;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * U7-3c: a signer's link (no account): a code to their own phone opens it; they read the documents, type their
 * name and share their location to sign.
 */
final class SignLinkController extends Controller
{
    public function __construct(private readonly Contracts $contracts, private readonly TenantContext $context) {}

    public function open(string $token): JsonResponse
    {
        $r = $this->link($token);

        return $this->noStore(['provider' => $this->context->tenant()?->name, 'name' => $r->name, 'role' => $r->role, 'status' => $r->status,
            'phone_hint' => '••• '.substr($r->phone, -3), 'learner' => $r->contract->enrolment->learner->fullName()]);
    }

    public function code(string $token): JsonResponse
    {
        $this->contracts->sendCode($this->link($token));

        return $this->noStore(['sent' => true]);
    }

    public function verify(Request $request, string $token): JsonResponse
    {
        $code = (string) $request->validate(['code' => ['required', 'string', 'max:10']])['code'];

        return $this->noStore(['session' => $this->contracts->verify($this->link($token), $code)]);
    }

    public function view(Request $request, string $token): JsonResponse
    {
        $r = $this->session($request, $token);
        $project = $r->contract->enrolment->cohort->project_id !== null ? Project::query()->find($r->contract->enrolment->cohort->project_id) : null;

        return $this->noStore(['status' => $r->status, 'documents' => $r->status === 'pending' ? $this->contracts->drafts($r) : [],
            'bank_needed' => $r->role === 'learner' && $project?->allowance_cents !== null]);
    }

    public function document(Request $request, string $token, GeneratedDocument $document): StreamedResponse
    {
        $r = $this->session($request, $token);
        abort_unless($this->contracts->mayRead($r, $document) && $document->file_path !== null, 404);

        return Storage::disk('local')->download($document->file_path, $document->number.'.pdf', ['Cache-Control' => 'private, no-store']);
    }

    public function sign(Request $request, string $token): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'], 'latitude' => ['required', 'numeric'], 'longitude' => ['required', 'numeric'], 'accuracy' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'consent' => ['accepted'],
            'bank' => ['nullable', 'array'], 'bank.holder' => ['required_with:bank', 'string', 'max:120'], 'bank.bank' => ['required_with:bank', 'string', 'max:60'],
            'bank.account' => ['required_with:bank', 'string', 'max:20'], 'bank.branch' => ['required_with:bank', 'string', 'max:10'], 'bank.type' => ['required_with:bank', 'string', 'max:20'],
        ], ['latitude.required' => 'Share your location to sign.', 'longitude.required' => 'Share your location to sign.', 'consent.accepted' => 'Agree to sharing your location to sign.']);
        $r = $this->session($request, $token);
        /** @var Tenant $tenant */
        $tenant = $this->context->tenant();
        /** @var array{name: string, latitude: float, longitude: float, accuracy?: int|null, bank?: array{holder: string, bank: string, account: string, branch: string, type: string}|null} $in */
        $in = ['name' => (string) $data['name'], 'latitude' => (float) $data['latitude'], 'longitude' => (float) $data['longitude'], 'accuracy' => isset($data['accuracy']) ? (int) $data['accuracy'] : null, 'bank' => $data['bank'] ?? null];
        $done = $this->contracts->sign($tenant, $r->load('contract.enrolment.cohort.centre'), $in, $request->ip());

        return $this->noStore(['status' => $done->status, 'flag' => $done->location_flag]);
    }

    private function link(string $token): SignatureRequest
    {
        return $this->contracts->link($token) ?? throw new NotFoundHttpException('This signing link has expired or was replaced. Ask the training provider for a new one.');
    }

    private function session(Request $request, string $token): SignatureRequest
    {
        $r = $this->link($token);
        if (! $this->contracts->sessionValid($r, $request->header('X-Sign-Session'))) {
            abort(401, 'Enter the code sent to your phone first.');
        }

        return $r;
    }

    /** @param array<string, mixed> $data */
    private function noStore(array $data): JsonResponse
    {
        return response()->json(['data' => $data])->header('Cache-Control', 'no-store')->header('X-Robots-Tag', 'noindex');
    }
}
