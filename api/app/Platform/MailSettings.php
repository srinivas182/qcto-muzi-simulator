<?php

declare(strict_types=1);

namespace App\Platform;

use App\Models\User;
use Illuminate\Support\Facades\Artisan;

/**
 * W11: HQ → Settings → Email. HQ chooses how the platform sends email (Brevo's API, SMTP, or "log only" for testing)
 * without editing .env on the server. Saved values are encrypted in platform_settings and win over .env; anything
 * not saved falls back to .env. Passwords and API keys are write-only: only their last four characters come back.
 */
final class MailSettings
{
    public const MAILERS = ['brevo', 'smtp', 'log'];

    /** Every setting this card stores. Secrets are never returned. */
    public const KEYS = ['mailer', 'host', 'port', 'username', 'password', 'encryption', 'brevo_key', 'from_address', 'from_name'];

    public const SECRETS = ['password', 'brevo_key'];

    private const PATHS = ['mail.default', 'mail.mailers.smtp.host', 'mail.mailers.smtp.port', 'mail.mailers.smtp.username', 'mail.mailers.smtp.password',
        'mail.mailers.smtp.scheme', 'mail.mailers.brevo.key', 'mail.from.address', 'mail.from.name'];

    public function __construct(private readonly PlatformSettings $settings) {}

    public function saved(string $field): ?string
    {
        return $this->settings->get('mail.'.$field);
    }

    /** Lay the saved values over the .env mail config. Called whenever the mail manager is built. */
    public function apply(): void
    {
        // Start from the .env values each time, so a setting HQ removes falls back to .env straight away.
        // The snapshot lives in this app's config (not a static), so each app instance and test keeps its own.
        $env = config('mail.env_snapshot');
        if (! is_array($env)) {
            $env = array_map(fn (string $p) => config($p), array_combine(self::PATHS, self::PATHS));
            config(['mail.env_snapshot' => $env]);
        }
        config($env);
        $mailer = $this->saved('mailer');
        if ($mailer !== null && in_array($mailer, self::MAILERS, true)) {
            config(['mail.default' => $mailer]);
        }
        $map = [
            'host' => 'mail.mailers.smtp.host', 'port' => 'mail.mailers.smtp.port', 'username' => 'mail.mailers.smtp.username',
            'password' => 'mail.mailers.smtp.password', 'brevo_key' => 'mail.mailers.brevo.key',
            'from_address' => 'mail.from.address', 'from_name' => 'mail.from.name',
        ];
        foreach ($map as $field => $path) {
            $v = $this->saved($field);
            if ($v !== null) {
                config([$path => $field === 'port' ? (int) $v : $v]);
            }
        }
        $enc = $this->saved('encryption');
        if ($enc !== null) {
            // Symfony picks TLS from the scheme: "smtps" for implicit TLS (port 465); "smtp" upgrades with STARTTLS.
            config(['mail.mailers.smtp.scheme' => $enc === 'ssl' ? 'smtps' : 'smtp']);
        }
    }

    /** @param array<string, ?string> $input */
    public function save(array $input, User $actor): void
    {
        foreach (self::KEYS as $field) {
            if (array_key_exists($field, $input)) {
                $v = $input[$field];
                $this->settings->put('mail.'.$field, $v === null ? null : trim($v), $actor);
            }
        }
        // This request and any running queue workers must pick up the new settings.
        $this->refresh();
        rescue(fn () => Artisan::call('queue:restart'), report: false);
    }

    public function refresh(): void
    {
        $this->settings->forget();
        $this->apply();
        if (app()->resolved('mail.manager')) {
            app('mail.manager')->forgetMailers();
        }
    }

    /** @return array<string, mixed> */
    public function present(): array
    {
        $mailer = (string) config('mail.default');
        $secret = fn (string $field, string $path): ?string => ($v = (string) config($path)) !== '' ? substr($v, -4) : null;
        $ready = match ($mailer) {
            'brevo' => (string) config('mail.mailers.brevo.key') !== '',
            'smtp' => (string) config('mail.mailers.smtp.host') !== '' && ! in_array((string) config('mail.mailers.smtp.host'), ['127.0.0.1', 'localhost', 'mailpit'], true),
            default => false,
        } && filter_var((string) config('mail.from.address'), FILTER_VALIDATE_EMAIL) !== false;

        return [
            'mailer' => $mailer, 'source' => $this->saved('mailer') !== null ? 'settings' : 'env', 'ready' => $ready,
            'host' => (string) config('mail.mailers.smtp.host'), 'port' => (int) config('mail.mailers.smtp.port'),
            'username' => (string) config('mail.mailers.smtp.username'), 'encryption' => $this->saved('encryption') ?? 'tls',
            'password_last4' => $secret('password', 'mail.mailers.smtp.password'), 'brevo_last4' => $secret('brevo_key', 'mail.mailers.brevo.key'),
            'from_address' => (string) config('mail.from.address'), 'from_name' => (string) config('mail.from.name'),
            'saved' => $this->settings->meta('mail.mailer') ?? $this->settings->meta('mail.from_address'),
        ];
    }
}
