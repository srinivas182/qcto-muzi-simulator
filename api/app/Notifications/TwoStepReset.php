<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** SEC-1d: "Your two-step sign-in was reset", so a reset someone did not ask for is noticed. */
final class TwoStepReset extends Notification
{
    use Greets, Queueable;

    public function __construct(public readonly string $by) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Your two-step sign-in was reset')
            ->greeting($this->greet($notifiable))
            ->line($this->by.' reset your two-step sign-in, so your passkeys and authenticator app no longer work and every device was signed out.')
            ->line('Sign in again and set up a passkey or an authenticator app on My account.')
            ->line('If you did not ask for this, tell your training provider (or HQ) straight away.');
    }
}
