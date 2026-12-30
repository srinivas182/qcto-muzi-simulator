<?php

declare(strict_types=1);

namespace App\Providers;

use App\Authorization\PermissionRegistry;
use App\Identity\IdleSessions;
use App\Identity\Messaging\CodeDelivery;
use App\Identity\Messaging\CodeSender;
use App\Mail\MailBrand;
use App\Models\Invitation;
use App\Models\User;
use App\Notifications\InvitationLink;
use App\Notify\PushSender;
use App\Notify\WebPushSender;
use App\Platform\MailSettings;
use App\Platform\PlatformSettings;
use App\Tenancy\Dns\DnsResolver;
use App\Tenancy\Dns\SystemDnsResolver;
use App\Tenancy\TenantContext;
use App\Testing\TestOutbox;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Mail\SentMessage;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;
use Symfony\Component\Mailer\Bridge\Brevo\Transport\BrevoTransportFactory;
use Symfony\Component\Mailer\Transport\Dsn;
use Symfony\Component\Mime\Address;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // HQ settings are read once per request (Sprint 6.5a).
        $this->app->scoped(PlatformSettings::class);
        // Scoped: a fresh context per request / job, including on long-lived Octane workers.
        $this->app->scoped(TenantContext::class);
        $this->app->bind(DnsResolver::class, SystemDnsResolver::class);
        $this->app->bind(CodeDelivery::class, CodeSender::class);
        $this->app->singleton(PushSender::class, WebPushSender::class); // PUSH-1
    }

    public function boot(): void
    {
        // SEC-3: sign-ins left unused end by themselves (see IdleSessions).
        Sanctum::authenticateAccessTokensUsing(fn (PersonalAccessToken $token, bool $valid): bool => IdleSessions::check($token, $valid));

        // LP-1a: the website forms have their own counters (unnamed limits share one count per visitor with the pages
        // they browsed). Defined here, not in routes/site.php: cached routes never run that file.
        RateLimiter::for('site-apply', fn (Request $request) => Limit::perMinute(20)->by('site-apply|'.$request->ip()));
        RateLimiter::for('site-demo', fn (Request $request) => Limit::perMinute(10)->by('site-demo|'.$request->ip()));
        // Brevo's email API (MAIL_MAILER=brevo, BREVO_API_KEY): for servers that send through Brevo without SMTP.
        Mail::extend('brevo', fn (array $config) => (new BrevoTransportFactory)->create(new Dsn('brevo+api', 'default', (string) ($config['key'] ?? ''))));
        // 20 Dec 2026: the email service's message id goes on the invitation, to find the email in Brevo's logs.
        Event::listen(NotificationSent::class, function (NotificationSent $e): void {
            if ($e->notification instanceof InvitationLink && $e->notification->invitationId !== null && $e->response instanceof SentMessage) {
                Invitation::query()->whereKey($e->notification->invitationId)->update(['email_message_id' => mb_substr($e->response->getMessageId(), 0, 200)]);
            }
        });

        // W11: HQ → Settings → Email wins over .env, so HQ can switch provider without touching the server.
        $this->app->afterResolving('mail.manager', fn () => $this->app->make(MailSettings::class)->apply());
        // Test outbox: on a test server, an email written to the log is also kept for testers to open.
        Event::listen(MessageSent::class, function (MessageSent $event): void {
            // On a test server keep a copy of every email: not really sent (log), a test run (array), or really sent
            // (Brevo, SMTP: Varad, 30 Dec 2026, so the tester always has the mentor's link and code, and we can see
            // whether an email left the platform at all).
            if (! TestOutbox::enabled()) {
                return;
            }
            $mailer = (string) config('mail.default');
            $sentBy = in_array($mailer, ['log', 'array'], true) ? '' : ' · sent by '.ucfirst($mailer);
            $m = $event->message;
            $html = (string) $m->getHtmlBody();
            $text = (string) ($m->getTextBody() ?? '');
            if ($text === '' && $html !== '') {
                $text = (string) preg_replace('#<a [^>]*href="([^"]+)"[^>]*>(.*?)</a>#is', '$2 ($1)', $html);
                $text = trim((string) preg_replace("/\n{3,}/", "\n\n", html_entity_decode(strip_tags((string) preg_replace('#<(br|/p|/tr|/h\d)[^>]*>#i', "\n", $text)))));
            }
            $to = implode(', ', array_map(fn ($a) => $a->getAddress(), $m->getTo()));
            TestOutbox::record('email', $to, $m->getSubject().$sentBy, TestOutbox::readable($text));
        });
        // 20 Dec 2026 (Srini: invitations showed "sent" but never reached Brevo, while HQ's test email did): when the
        // mail manager was built before this hook (something early in the request needed it), HQ's saved email
        // settings were never laid over .env. Apply them again just before every notification is sent.
        Event::listen(NotificationSending::class, function (NotificationSending $e): void {
            if ($e->channel === 'mail') {
                $this->app->make(MailSettings::class)->refresh();
            }
        });
        // OB-5: an academy's email shows the academy as the sender's name ("Mayura Academy via Julo Code Simulators");
        // the address stays the platform's authenticated one, so it is delivered.
        Event::listen(MessageSending::class, function (MessageSending $e): void {
            $brand = MailBrand::current();
            $from = $e->message->getFrom()[0] ?? null;
            if ($brand['academy'] && $from !== null) {
                $e->message->from(new Address($from->getAddress(), $brand['name'].' via '.config('app.name')));
                if ($brand['email'] !== null && $e->message->getReplyTo() === []) {
                    $e->message->replyTo(new Address($brand['email'], $brand['name'])); // replies reach the academy, not no-reply
                }
            }
        });
        $this->app->booted(function (): void {
            if ($this->app->resolved('mail.manager')) {
                $this->app->make(MailSettings::class)->refresh();
            }
        });

        // Sign-in endpoints: generous for real people, hostile to scripted guessing.
        RateLimiter::for('auth', fn (Request $request) => Limit::perMinute(30)->by((string) $request->ip()));
        // LP-2: "Ask Julo" on the platform website: a few questions a minute per visitor (its own counter).
        RateLimiter::for('ask', fn (Request $request) => Limit::perMinute(6)->by('ask|'.$request->ip()));

        // Catalogue permissions work with Gate/@can/$user->can() everywhere: can('learners.view').
        Gate::before(fn (User $user, string $ability) => PermissionRegistry::exists($ability) ? $user->hasPermission($ability) : null);
    }
}
