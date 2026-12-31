<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Workplace;

use App\Http\Controllers\Controller;
use App\Models\Enrolment;
use App\Models\Learner;
use App\Models\LogbookEntry;
use App\Models\User;
use App\Tenancy\TenantContext;
use App\Workplace\Logbook;
use App\Workplace\MentorConfirmations;
use App\Workplace\WorkExperienceStatement;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** The workplace logbook (Sprint 5.3): learners check in daily; staff set the placement and see the logbook. */
final class LogbookController extends Controller
{
    public function __construct(private readonly Logbook $logbook, private readonly MentorConfirmations $mentors) {}

    /** Learner: my workplace, my days and the outcomes I can log against. */
    public function mine(Request $request, Enrolment $enrolment): JsonResponse
    {
        $this->own($request, $enrolment);

        return response()->json(['data' => $this->view($enrolment, false)]);
    }

    public function checkIn(Request $request, Enrolment $enrolment): JsonResponse
    {
        $this->own($request, $enrolment);
        $data = $request->validate([
            'client_id' => ['required', 'uuid'], 'day' => ['required', 'date_format:Y-m-d'], 'hours' => ['required', 'numeric'],
            'outcomes' => ['sometimes', 'array', 'max:20'], 'outcomes.*' => ['string', 'max:20'], 'note' => ['nullable', 'string', 'max:500'],
        ]);
        $entry = $this->logbook->checkIn($enrolment, $data, $this->user($request));

        return response()->json(['data' => Logbook::entryOut($entry)], 201);
    }

    public function photo(Request $request, LogbookEntry $entry): JsonResponse
    {
        $this->own($request, Enrolment::query()->findOrFail($entry->enrolment_id));
        $file = $request->validate(['photo' => ['required', 'file', 'max:150']])['photo'];

        return response()->json(['data' => Logbook::entryOut($this->logbook->photo($entry, $file))]);
    }

    /** Varad, 31 Dec 2026: send again the tasks the mentor did not confirm. */
    public function resend(Request $request, LogbookEntry $entry): JsonResponse
    {
        $this->own($request, Enrolment::query()->findOrFail($entry->enrolment_id));

        return response()->json(['data' => Logbook::entryOut($this->logbook->resendRemoved($entry, $request->user()))]);
    }

    /** Staff: the placement and the logbook of one learner. */
    public function show(Enrolment $enrolment): JsonResponse
    {
        return response()->json(['data' => $this->view($enrolment, true)]);
    }

    public function place(Request $request, Enrolment $enrolment): JsonResponse
    {
        $data = $request->validate([
            'employer' => ['required', 'string', 'max:120'], 'site' => ['nullable', 'string', 'max:160'], 'mentor_name' => ['required', 'string', 'max:80'],
            'mentor_phone' => ['required', 'string', 'max:20'], 'confirm_by' => ['required', Rule::in(['link', 'account'])], 'mentor_user_id' => ['nullable', 'uuid'],
            'starts_on' => ['required', 'date_format:Y-m-d'], 'ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            // MENTOR-1: the link and the code also go by email; required for a link mentor unless the provider ticks "no email".
            'mentor_no_email' => ['sometimes', 'boolean'],
            'mentor_email' => ['nullable', 'email:rfc', 'max:160', Rule::requiredIf(fn () => $request->input('confirm_by') === 'link' && ! $request->boolean('mentor_no_email'))],
        ], ['mentor_email.required' => 'Enter the mentor’s email, or tick “This mentor has no email”.']);
        if (($data['mentor_user_id'] ?? null) !== null && ! (User::query()->find($data['mentor_user_id'])?->hasPermission('attendance.confirm_workplace') ?? false)) {
            throw ValidationException::withMessages(['mentor_user_id' => 'Choose a mentor with an assessor/mentor account at this provider.']);
        }
        $before = Logbook::current($enrolment);
        $w = $this->logbook->place($enrolment, $data, $this->user($request));
        // Srini and Varad, 30 Dec 2026: "Send mentor link" sat below the form and the panel closed on Save, so nobody
        // found it and the mentor got nothing. A new link mentor, or a changed cell number or email, gets the link now.
        $sent = null;
        if ($w->confirm_by === 'link' && ($before === null || $before->confirm_by !== 'link' || $before->mentor_phone !== $w->mentor_phone || $before->mentor_email !== $w->mentor_email)) {
            $tenant = app(TenantContext::class)->tenant();
            if ($tenant !== null) {
                $sent = $this->mentors->sendLink($tenant, $w->load('enrolment.learner'), $this->user($request));
            }
        }

        return response()->json(['data' => Logbook::workplaceOut($w, true) + ['mentor_link_sent' => $sent]]);
    }

    /** Staff (and the learner, for their own day): a logbook photo. */
    public function showPhoto(Request $request, LogbookEntry $entry): StreamedResponse
    {
        $user = $this->user($request);
        $learner = Learner::query()->where('user_id', $user->id)->first();
        $own = $learner !== null && Enrolment::query()->whereKey($entry->enrolment_id)->where('learner_id', $learner->id)->exists();
        if (($own === false && ! $user->hasPermission('learners.view')) || $entry->photo_path === null) {
            throw new NotFoundHttpException;
        }

        return Storage::disk('local')->response($entry->photo_path, null, ['Cache-Control' => 'private, no-store']);
    }

    /** Staff, or the learner for their own: the Statement of Work Experience PDF. */
    public function statement(Request $request, Enrolment $enrolment, WorkExperienceStatement $statement, TenantContext $context): Response
    {
        $user = $this->user($request);
        if (! $user->hasPermission('learners.view')) {
            $this->own($request, $enrolment);
        }
        $pdf = $statement->render($context->tenant() ?? throw new NotFoundHttpException, $enrolment, $user);

        return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="statement-of-work-experience.pdf"', 'Cache-Control' => 'private, no-store']);
    }

    /** @return array<string, mixed> */
    private function view(Enrolment $e, bool $staff): array
    {
        return [
            'workplace' => Logbook::workplaceOut(Logbook::current($e), $staff),
            'outcomes' => Logbook::outcomes($e),
            'summary' => Logbook::summary($e),
            'entries' => LogbookEntry::query()->where('enrolment_id', $e->id)->orderByDesc('day')->limit(120)->get()->map(fn (LogbookEntry $x) => Logbook::entryOut($x))->all(),
            'late_days' => Logbook::LATE_DAYS,
        ] + ($staff ? ['mentors' => User::query()->where('status', User::STATUS_ACTIVE)->orderBy('name')->get()->filter(fn (User $u) => $u->hasPermission('attendance.confirm_workplace'))
            ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name])->values()->all()] : []);
    }

    private function own(Request $request, Enrolment $e): void
    {
        $learner = Learner::query()->where('user_id', $this->user($request)->id)->first();
        if ($learner === null || $e->learner_id !== $learner->id) {
            throw new NotFoundHttpException;
        }
    }

    private function user(Request $request): User
    {
        /** @var User $u */
        $u = $request->user();

        return $u;
    }
}
