<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Documents;

use App\Documents\AcceptanceLetter;
use App\Http\Controllers\Controller;
use App\Models\Enrolment;
use App\Models\Learner;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** SF-3b: download a learner's letter of registration and acceptance (staff or the learner), or reissue it (staff). */
final class AcceptanceLetterController extends Controller
{
    public function __construct(private readonly TenantContext $context, private readonly AcceptanceLetter $letters) {}

    /** The letter as issued. Staff get one made if none was issued yet (for example, placed before SF-3b). */
    public function show(Request $request, Enrolment $enrolment): Response
    {
        $user = $this->user($request);
        $staff = $user->hasPermission('learners.view');
        if (! $staff) {
            $learner = Learner::query()->where('user_id', $user->id)->first();
            if ($learner === null || $enrolment->learner_id !== $learner->id) {
                throw new NotFoundHttpException;
            }
        }
        $doc = AcceptanceLetter::current($enrolment);
        if ($doc === null && $staff && $user->hasPermission('learners.manage')) {
            $doc = $this->letters->issue($this->tenant(), $enrolment, $user, send: false);
        }
        $pdf = $doc === null ? null : AcceptanceLetter::file($doc);
        if ($doc === null || $pdf === null) {
            throw new NotFoundHttpException('Your letter has not been issued yet. Ask your centre.');
        }

        return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.$doc->number.'-acceptance-letter.pdf"', 'Cache-Control' => 'private, no-store']);
    }

    /** Issue a fresh letter (the earlier one is withdrawn) and e-mail it to the learner. */
    public function reissue(Request $request, Enrolment $enrolment): JsonResponse
    {
        $doc = $this->letters->issue($this->tenant(), $enrolment, $this->user($request));
        $enrolment->loadMissing('learner');

        return response()->json(['data' => ['number' => $doc->number, 'emailed' => $enrolment->learner->email !== null]]);
    }

    private function tenant(): Tenant
    {
        /** @var Tenant */
        return $this->context->tenant();
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
