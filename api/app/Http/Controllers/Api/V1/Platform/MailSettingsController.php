<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Platform;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Platform\MailSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * W11: HQ → Settings → Email. Pick Brevo (API), SMTP or "log only", and the sender, without editing .env.
 * Passwords and API keys are write-only (encrypted; only the last four characters come back).
 */
final class MailSettingsController extends Controller
{
    public function __construct(private readonly MailSettings $mail) {}

    public function show(): JsonResponse
    {
        $this->mail->apply();

        return response()->json(['data' => $this->mail->present()]);
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'mailer' => ['sometimes', 'nullable', Rule::in(MailSettings::MAILERS)],
            'host' => ['sometimes', 'nullable', 'string', 'max:190', 'regex:/^[A-Za-z0-9.\-]+$/'],
            'port' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:65535'],
            'username' => ['sometimes', 'nullable', 'string', 'max:190'],
            'password' => ['sometimes', 'nullable', 'string', 'max:300'],
            'encryption' => ['sometimes', 'nullable', Rule::in(['tls', 'ssl'])],
            'brevo_key' => ['sometimes', 'nullable', 'string', 'min:20', 'max:300', 'regex:/^[A-Za-z0-9_\-]+$/'],
            'from_address' => ['sometimes', 'nullable', 'email:rfc', 'max:190'],
            'from_name' => ['sometimes', 'nullable', 'string', 'max:120'],
        ]);
        /** @var User $actor */
        $actor = $request->user();
        $this->mail->save(array_map(fn ($v) => $v === null ? null : (string) $v, $data), $actor);

        return response()->json(['data' => $this->mail->present()]);
    }

    /**
     * Sends one short email through the chosen provider: to the address typed (20 Dec 2026: HQ's own sign-in may be a
     * demo address that has no inbox), else to the HQ user who asked. Returns the provider's message id, to look the
     * email up in the provider's logs (Brevo: Transactional, Logs).
     */
    public function test(Request $request): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $to = (string) ($request->validate(['to' => ['nullable', 'email:rfc', 'max:190']])['to'] ?? $actor->email);
        $this->mail->refresh();
        try {
            $sent = Mail::raw('This is a test email from '.config('app.name').". If you can read it, email is set up correctly.\n\nDeveloped and Maintained by Mayura Consultancy Services — https://www.mayuraconsultancy.com", function ($m) use ($to): void {
                $m->to($to)->subject('Test email from '.config('app.name'));
            });
        } catch (Throwable $e) {
            return response()->json(['data' => ['ok' => false, 'message' => mb_substr($e->getMessage(), 0, 300), 'to' => $to]]);
        }

        return response()->json(['data' => ['ok' => true, 'message' => config('mail.default') === 'log' ? 'Logged only (no email leaves the server in "log" mode).' : null, 'to' => $to, 'message_id' => $sent?->getMessageId()]]);
    }
}
