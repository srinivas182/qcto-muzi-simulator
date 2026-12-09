<?php

declare(strict_types=1);

namespace Tests\Unit\Mail;

use Symfony\Component\Mailer\Bridge\Brevo\Transport\BrevoApiTransport;
use Tests\TestCase;

/** Email through Brevo's API (MAIL_MAILER=brevo) for servers that don't use SMTP. */
final class BrevoMailerTest extends TestCase
{
    public function test_the_brevo_mailer_sends_through_brevos_api(): void
    {
        config(['mail.mailers.brevo.key' => 'xkeysib-test']);
        $transport = app('mail.manager')->mailer('brevo')->getSymfonyTransport();
        $this->assertInstanceOf(BrevoApiTransport::class, $transport);
        $this->assertStringStartsWith('brevo+api://', (string) $transport);
    }
}
