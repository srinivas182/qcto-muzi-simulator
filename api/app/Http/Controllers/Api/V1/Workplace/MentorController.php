<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Workplace;

use App\Documents\SigningEvidence;
use App\Http\Controllers\Controller;
use App\Identity\PhoneNumber;
use App\Models\Enrolment;
use App\Models\MentorLink;
use App\Models\User;
use App\Models\Workplace;
use App\Tenancy\TenantContext;
use App\Workplace\Logbook;
use App\Workplace\MentorConfirmations;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Workplace mentors confirm days (Sprint 5.3b): by link + one-time code, or with a mentor account. */
final class MentorController extends Controller
{
    public function __construct(private readonly MentorConfirmations $mentors) {}

    /** Staff: send (or re-send) the mentor's link. */
    public function sendLink(Request $request, Enrolment $enrolment, TenantContext $context): JsonResponse
    {
        $w = Logbook::current($enrolment) ?? throw ValidationException::withMessages(['workplace' => 'Add the workplace first.']);
        if ($w->confirm_by !== 'link') {
            throw ValidationException::withMessages(['workplace' => 'This mentor confirms with an account, not a link.']);
        }
        /** @var User $actor */
        $actor = $request->user();
        $channel = $this->mentors->sendLink($context->tenant() ?? throw new NotFoundHttpException, $w->load('enrolment.learner'), $actor);

        return response()->json(['data' => ['channel' => $channel]]);
    }

    // ---- Public: the mentor's link (tenant host, throttled) ----

    public function open(string $token): JsonResponse
    {
        $link = $this->link($token);
        $w = $link->workplace;

        return $this->noStore(['learner' => $w->enrolment->learner->fullName(), 'employer' => $w->employer, 'mentor_name' => $w->mentor_name,
            // MENTOR-1: the code also goes to the mentor's email, shown masked.
            'phone_hint' => '••• '.substr($w->mentor_phone, -3).(filled($w->mentor_email) ? ' and '.mb_substr((string) $w->mentor_email, 0, 1).'•••'.mb_strstr((string) $w->mentor_email, '@') : '')]);
    }

    public function code(string $token): JsonResponse
    {
        $this->mentors->sendCode($this->link($token));

        return $this->noStore(['sent' => true]);
    }

    public function verify(Request $request, string $token): JsonResponse
    {
        $code = (string) $request->validate(['code' => ['required', 'string', 'max:10']])['code'];

        return $this->noStore(['session' => $this->mentors->verify($this->link($token), $code)]);
    }

    public function linkDays(Request $request, string $token): JsonResponse
    {
        $link = $this->session($request, $token);

        return $this->noStore(['mentor_name' => $link->workplace->mentor_name, 'days' => MentorConfirmations::days([$link->workplace_id]),
            'statements' => MentorConfirmations::statements([$link->workplace_id])]); // SF-4b
    }

    /** SF-4b: the mentor signs the Statement of Work Experience through their link. */
    public function linkSign(Request $request, string $token): JsonResponse
    {
        $link = $this->session($request, $token);
        $data = $request->validate(['name' => ['required', 'string', 'max:160'], ...SigningEvidence::rules()]);
        $this->mentors->signStatement($link->workplace, (string) $data['name'], 'link', null,
            SigningEvidence::capture($request, $data, 'link_code', PhoneNumber::mask($link->workplace->mentor_phone)));

        return $this->noStore(['statements' => MentorConfirmations::statements([$link->workplace_id])]);
    }

    /** SF-4b: a mentor with an account signs a learner's statement. */
    public function accountSign(Request $request): JsonResponse
    {
        $data = $request->validate(['workplace_id' => ['required', 'uuid'], 'name' => ['required', 'string', 'max:160'], ...SigningEvidence::rules()]);
        $mine = $this->mine($request);
        abort_unless(in_array($data['workplace_id'], $mine, true), 404);
        /** @var User $user */
        $user = $request->user();
        $this->mentors->signStatement(Workplace::query()->findOrFail($data['workplace_id']), (string) $data['name'], 'account', $user,
            SigningEvidence::capture($request, $data, 'signed_in', SigningEvidence::who($user)));

        return response()->json(['data' => ['statements' => MentorConfirmations::statements($mine)]]);
    }

    public function linkDecide(Request $request, string $token): JsonResponse
    {
        $link = $this->session($request, $token);

        return $this->noStore($this->mentors->decide([$link->workplace_id], $this->decisions($request), 'link', $link->workplace->mentor_name, null));
    }

    // ---- Mentor accounts ----

    public function accountDays(Request $request): JsonResponse
    {
        $mine = $this->mine($request);

        return response()->json(['data' => ['days' => MentorConfirmations::days($mine), 'statements' => MentorConfirmations::statements($mine)]]);
    }

    public function accountDecide(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json(['data' => $this->mentors->decide($this->mine($request), $this->decisions($request), 'account', $user->name, $user)]);
    }

    /** @return list<string> */
    private function mine(Request $request): array
    {
        return Workplace::query()->where('mentor_user_id', $request->user()?->getKey())->where('confirm_by', 'account')->pluck('id')->all();
    }

    /** @return list<array{id: string, action: string, note?: string|null}> */
    private function decisions(Request $request): array
    {
        /** @var list<array{id: string, action: string, note?: string|null, outcomes?: list<string>|null}> */
        return $request->validate([
            'decisions' => ['required', 'array', 'min:1', 'max:100'], 'decisions.*.id' => ['required', 'uuid'],
            'decisions.*.action' => ['required', Rule::in(['confirm', 'query'])], 'decisions.*.note' => ['nullable', 'string', 'max:300'],
            'decisions.*.outcomes' => ['nullable', 'array', 'max:60'], 'decisions.*.outcomes.*' => ['string', 'max:40'],
        ])['decisions'];
    }

    private function link(string $token): MentorLink
    {
        return $this->mentors->link($token) ?? throw new NotFoundHttpException('This link has expired or was replaced. Ask the training provider for a new one.');
    }

    private function session(Request $request, string $token): MentorLink
    {
        $link = $this->link($token);
        if (! $this->mentors->sessionValid($link, $request->header('X-Mentor-Session'))) {
            abort(401, 'Enter the code sent to your phone first.');
        }

        return $link;
    }

    /** @param array<string, mixed> $data */
    private function noStore(array $data): JsonResponse
    {
        return response()->json(['data' => $data])->header('Cache-Control', 'no-store')->header('X-Robots-Tag', 'noindex');
    }
}
