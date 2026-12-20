<?php

declare(strict_types=1);

namespace Tests\Feature\Platform;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Access\AccessTestCase;

/** W11: HQ chooses the email provider in Settings instead of .env: encrypted, write-only, and used straight away. */
final class MailSettingsTest extends AccessTestCase
{
    public function test_hq_sets_brevo_in_settings_and_it_wins_over_env(): void
    {
        config(['mail.default' => 'log', 'mail.mailers.brevo.key' => null, 'mail.from.address' => 'hello@example.com', 'mail.from.name' => 'Env Name', 'mail.env_snapshot' => null]);
        [, $admin] = $this->person(null, 'super_admin');
        [, $designer] = $this->person(null, 'scenario_designer');
        $url = $this->url('/platform/settings/email', self::HQ);
        $key = 'xkeysib-'.str_repeat('a1B2', 12).'Wq7Z';

        $this->fresh()->getJson($url, $this->bearer($admin))->assertOk()->assertJson(['data' => ['mailer' => 'log', 'source' => 'env', 'ready' => false]]);
        $this->fresh()->putJson($url, ['mailer' => 'brevo', 'brevo_key' => $key], $this->bearer($designer))->assertForbidden();
        $this->fresh()->putJson($url, ['mailer' => 'pigeon'], $this->bearer($admin))->assertUnprocessable();
        $this->fresh()->putJson($url, ['from_address' => 'not-an-email'], $this->bearer($admin))->assertUnprocessable();

        $saved = $this->fresh()->putJson($url, ['mailer' => 'brevo', 'brevo_key' => $key, 'from_address' => 'learn@julocodesimulators.com', 'from_name' => 'Julo Code Simulators'], $this->bearer($admin))
            ->assertOk()->json('data');
        $this->assertSame(['brevo', 'settings', true, 'Wq7Z', 'learn@julocodesimulators.com', 'Julo Code Simulators'],
            [$saved['mailer'], $saved['source'], $saved['ready'], $saved['brevo_last4'], $saved['from_address'], $saved['from_name']]);
        $this->assertStringNotContainsString($key, (string) json_encode($saved)); // never comes back
        $this->assertStringNotContainsString('a1B2', (string) DB::table('platform_settings')->where('key', 'mail.brevo_key')->value('value')); // encrypted

        // The mail system uses it: a fresh mail manager picks the saved provider, key and sender.
        app()->forgetInstance('mail.manager');
        app()->forgetInstance('mailer');
        Mail::clearResolvedInstances();
        app('mail.manager');
        $this->assertSame(['brevo', $key, 'learn@julocodesimulators.com'], [config('mail.default'), config('mail.mailers.brevo.key'), config('mail.from.address')]);

        // Switching to SMTP keeps the password write-only; clearing the provider falls back to .env.
        $smtp = $this->fresh()->putJson($url, ['mailer' => 'smtp', 'host' => 'smtp-relay.brevo.com', 'port' => 587, 'username' => 'me@x.co', 'password' => 'p@ss-word-9876', 'encryption' => 'tls'], $this->bearer($admin))
            ->assertOk()->json('data');
        $this->assertSame(['smtp', 'smtp-relay.brevo.com', 587, '9876', true], [$smtp['mailer'], $smtp['host'], $smtp['port'], $smtp['password_last4'], $smtp['ready']]);
        $this->assertStringNotContainsString('p@ss-word', (string) json_encode($smtp));
        $this->fresh()->putJson($url, ['mailer' => null], $this->bearer($admin))->assertOk()->assertJson(['data' => ['mailer' => 'log', 'source' => 'env']]);
    }

    public function test_send_test_email_goes_to_the_hq_user(): void
    {
        config(['mail.default' => 'array', 'mail.from.address' => 'hello@example.com']);
        [$user, $admin] = $this->person(null, 'super_admin');
        $res = $this->fresh()->postJson($this->url('/platform/settings/email/test', self::HQ), [], $this->bearer($admin))->assertOk()->json('data');
        $this->assertTrue($res['ok']);
        $this->assertSame($user->email, $res['to']);
        $sent = app('mail.manager')->mailer('array')->getSymfonyTransport()->messages();
        $this->assertCount(1, $sent);
        $this->assertStringContainsString('Mayura Consultancy Services', quoted_printable_decode($sent[0]->toString()));
        $this->assertNotEmpty($res['message_id']); // to find it in the provider's logs
        // 20 Dec 2026: to a real inbox typed on the page (HQ's sign-in may be a demo address).
        $this->fresh()->postJson($this->url('/platform/settings/email/test', self::HQ), ['to' => 'srini@example.org'], $this->bearer($admin))->assertOk()->assertJsonPath('data.to', 'srini@example.org');
    }

    public function test_the_setup_checklist_lists_each_step_with_where_to_do_it(): void
    {
        config(['mail.default' => 'log', 'services.anthropic.key' => '']);
        [, $admin] = $this->person(null, 'super_admin');
        $data = $this->fresh()->getJson($this->url('/platform/setup', self::HQ), $this->bearer($admin))->assertOk()->json('data');
        $steps = collect($data['steps'])->keyBy('id');
        $this->assertSame(['email', 'ai', 'academy', 'website', 'simulators', 'review', 'voices', 'avatar'], $steps->keys()->all());
        $this->assertFalse($steps['email']['done']);
        $this->assertFalse($steps['ai']['done']);
        $this->assertSame('/hq/settings#email', $steps['email']['to']);
        $this->assertSame(8, $data['total']);
    }

    /** Srini, 20 Dec 2026: invitations said "sent" but never reached Brevo; HQ's saved settings must reach every email. */
    public function test_hqs_saved_email_settings_reach_emails_sent_from_an_academy(): void
    {
        config(['mail.default' => 'array', 'mail.env_snapshot' => null]);
        app('mail.manager'); // built before HQ's settings were read
        DB::table('platform_settings')->insert(['key' => 'mail.mailer', 'value' => Crypt::encryptString('log'), 'created_at' => now(), 'updated_at' => now()]);
        [, $admin] = $this->person($this->ubuntu, 'tp_admin');
        $this->fresh()->postJson($this->url('/team'), ['name' => 'Lilli', 'email' => 'lilli@example.org', 'role' => 'centre_manager'], $this->bearer($admin))->assertCreated();
        $this->assertSame('log', config('mail.default'));
        $this->assertCount(0, app('mail.manager')->mailer('array')->getSymfonyTransport()->messages()); // not the .env mailer
    }
}
