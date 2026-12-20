<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Apply;

use App\Apply\Interviews;
use App\Http\Controllers\Controller;
use App\Mail\MailBrand;
use App\Models\Interview;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * U7-3b: the applicant's interview link (no account). It shows only the provider and the last digits of the phone
 * until the one-time code sent to that phone is entered.
 */
final class InterviewLinkController extends Controller
{
    public function __construct(private readonly Interviews $interviews, private readonly TenantContext $context) {}

    public function open(string $token): JsonResponse
    {
        $i = $this->link($token);

        $tenant = $this->context->tenant();
        $brand = $tenant !== null ? MailBrand::forTenant($tenant) : MailBrand::platform();
        $first = trim((string) (preg_split('/\s+/', trim($i->application->first_names))[0] ?? ''));

        // OB-5: the page carries the academy's own logo and colour, and greets the applicant by first name.
        return $this->noStore(['provider' => $tenant?->name, 'programme' => $i->application->programme->title, 'first_name' => $first,
            'phone_hint' => '••• '.substr($i->application->phone, -3),
            'brand' => ['logo' => $brand['logo'], 'colour' => $brand['colour'], 'initials' => $brand['initials'], 'phone' => $brand['phone'], 'email' => $brand['email']],
            'with' => $i->company?->name]);
    }

    public function code(string $token): JsonResponse
    {
        $this->interviews->sendCode($this->link($token));

        return $this->noStore(['sent' => true]);
    }

    public function verify(Request $request, string $token): JsonResponse
    {
        $code = (string) $request->validate(['code' => ['required', 'string', 'max:10']])['code'];

        return $this->noStore(['session' => $this->interviews->verify($this->link($token), $code)]);
    }

    public function view(Request $request, string $token): JsonResponse
    {
        return $this->noStore($this->interviews->view($this->session($request, $token)));
    }

    public function book(Request $request, string $token): JsonResponse
    {
        $data = $request->validate(['slot_id' => ['required', 'uuid'], 'answers' => ['array', 'max:10'], 'answers.*' => ['integer', 'min:0', 'max:9']]);
        $i = $this->session($request, $token);
        /** @var list<int> $answers */
        $answers = array_values($data['answers'] ?? []);
        $this->interviews->book($i, (string) $data['slot_id'], $answers);

        return $this->noStore($this->interviews->view($i->refresh()->load(['slot', 'project', 'company'])));
    }

    private function link(string $token): Interview
    {
        return $this->interviews->link($token) ?? throw new NotFoundHttpException('This interview link has expired or was replaced. Ask the training provider for a new one.');
    }

    private function session(Request $request, string $token): Interview
    {
        $i = $this->link($token);
        if (! $this->interviews->sessionValid($i, $request->header('X-Interview-Session'))) {
            abort(401, 'Enter the code sent to your phone first.');
        }

        return $i;
    }

    /** @param array<string, mixed> $data */
    private function noStore(array $data): JsonResponse
    {
        return response()->json(['data' => $data])->header('Cache-Control', 'no-store')->header('X-Robots-Tag', 'noindex');
    }
}
