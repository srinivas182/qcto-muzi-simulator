<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\DemoRequest;
use App\Notifications\DemoRequested;
use App\Sites\PlatformLanding;
use App\Tenancy\TenantContext;
use App\Tenancy\TenantResolver;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Notification;

/**
 * OB-1 (Srini's test, 20 Dec 2026): "Book a demo" on the platform's landing page. The email link was rewritten by
 * Cloudflare's email protection and failed; the request is now a form, kept for HQ and emailed to the platform contact.
 */
final class DemoController extends Controller
{
    public function __construct(private readonly TenantContext $context, private readonly PlatformLanding $landing) {}

    public function store(Request $request): Response
    {
        $host = TenantResolver::normaliseHost($request->getHost());
        $platform = TenantResolver::platformDomain();
        abort_unless($this->context->tenant() === null && ($host === $platform || $host === 'www.'.$platform), 404);
        $data = $this->landing->data();
        if ($this->looksLikeABot($request)) {
            return $this->thanks($data); // say thanks, keep nothing
        }
        $in = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'], 'academy' => ['required', 'string', 'min:2', 'max:160'],
            'email' => ['required', 'email:rfc,strict', 'max:190'], 'phone' => ['nullable', 'string', 'max:30'],
            'learners' => ['nullable', 'integer', 'min:1', 'max:100000'], 'message' => ['nullable', 'string', 'max:1000'], 'consent' => ['accepted'],
        ]);
        unset($in['consent']);
        $demo = DemoRequest::query()->create($in);
        $to = config('tenancy.contact_email');
        if (is_string($to) && $to !== '') {
            Notification::route('mail', $to)->notify(new DemoRequested($demo, 'https://admin.'.config('tenancy.platform_domain').'/hq/signups'));
        }

        return $this->thanks($data);
    }

    /** @param array<string, mixed> $data */
    private function thanks(array $data): Response
    {
        return response(view('platform.demo-thanks', $data)->render(), 200, ['Content-Type' => 'text/html; charset=utf-8', 'Cache-Control' => 'no-store']);
    }

    private function looksLikeABot(Request $request): bool
    {
        if (trim((string) $request->input('website', '')) !== '') {
            return true;
        }
        try {
            $age = time() - (int) Crypt::decryptString((string) $request->input('t', ''));
        } catch (DecryptException) {
            return true;
        }

        return $age < 3 || $age > 86400;
    }
}
