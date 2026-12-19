<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Learn;

use App\Audit\AuditLogger;
use App\Documents\LearnerWallet;
use App\Http\Controllers\Api\V1\Assessment\ResultsController;
use App\Http\Controllers\Api\V1\Documents\AcceptanceLetterController;
use App\Http\Controllers\Api\V1\Documents\InductionController;
use App\Http\Controllers\Api\V1\Workplace\LogbookController;
use App\Http\Controllers\Controller;
use App\Models\Enrolment;
use App\Models\Learner;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\DomainService;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * SF-4e-2: the learner's document wallet (web and app). The app opens a document through a one-time link that lasts
 * five minutes, so the phone's own PDF viewer can show it without the learner's sign-in token.
 */
final class WalletController extends Controller
{
    public const LINK_MINUTES = 5;

    /** Which existing download serves each document (each one only serves the learner their own). */
    private const SERVES = ['letter' => [AcceptanceLetterController::class, 'show'], 'induction' => [InductionController::class, 'pdf'],
        'work_experience' => [LogbookController::class, 'statement'], 'sor' => [ResultsController::class, 'pdf']];

    public function __construct(private readonly LearnerWallet $wallet, private readonly TenantContext $context, private readonly AuditLogger $audit) {}

    public function index(Request $request): JsonResponse
    {
        $learner = $this->learner($request);

        return response()->json(['data' => $learner === null ? [] : $this->wallet->for($learner)]);
    }

    public function link(Request $request): JsonResponse
    {
        $data = $request->validate(['enrolment_id' => ['required', 'uuid'], 'key' => ['required', Rule::in(array_keys(self::SERVES))]]);
        $learner = $this->learner($request) ?? throw new NotFoundHttpException;
        $row = collect($this->wallet->for($learner))->firstWhere('enrolment_id', $data['enrolment_id']);
        /** @var list<array<string, mixed>> $docs */
        $docs = $row['documents'] ?? [];
        $doc = collect($docs)->firstWhere('key', $data['key']);
        if ($doc === null || $doc['url'] === null) {
            throw new NotFoundHttpException('This document is not ready yet.');
        }
        /** @var User $user */
        $user = $request->user();
        /** @var Tenant $tenant */
        $tenant = $this->context->tenant();
        $token = Str::random(48);
        Cache::put('wallet-link:'.hash('sha256', $token), ['tenant' => $tenant->id, 'user' => $user->id, 'enrolment' => $data['enrolment_id'], 'key' => $data['key']], now()->addMinutes(self::LINK_MINUTES));

        return response()->json(['data' => ['url' => 'https://'.DomainService::primaryHost($tenant).'/api/v1/learn/documents/file/'.$token, 'expires_in' => self::LINK_MINUTES * 60]]);
    }

    /** The one-time link: serves the document as the learner who asked for it, then the link stops working. */
    public function file(Request $request, string $token): Response
    {
        $link = preg_match('/^[A-Za-z0-9]{48}$/', $token) === 1 ? Cache::pull('wallet-link:'.hash('sha256', $token)) : null;
        $tenant = $this->context->tenant();
        if (! is_array($link) || $tenant === null || $link['tenant'] !== $tenant->id) {
            throw new NotFoundHttpException('This link has expired. Open the document again from the app.');
        }
        $user = User::query()->findOrFail($link['user']);
        $enrolment = Enrolment::query()->findOrFail($link['enrolment']);
        $request->setUserResolver(fn () => $user);
        $this->audit->record('wallet.document_opened', $enrolment, null, ['key' => $link['key'], 'via' => 'app_link'], $user);

        [$class, $method] = self::SERVES[$link['key']];

        return app()->call([app($class), $method], ['request' => $request, 'enrolment' => $enrolment]);
    }

    private function learner(Request $request): ?Learner
    {
        /** @var User $user */
        $user = $request->user();

        return Learner::query()->where('user_id', $user->id)->first();
    }
}
