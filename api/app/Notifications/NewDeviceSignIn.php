<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** SEC-1a: "Your account was used to sign in on a new device", with the "This wasn't me" link. */
final class NewDeviceSignIn extends Notification
{
    use Greets, Queueable;

    public function __construct(
        public readonly string $device,
        public readonly string $when,
        public readonly ?string $ip,
        public readonly string $secureUrl,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('New sign-in to your account')
            ->greeting($this->greet($notifiable))
            ->line('Your account was just used to sign in on a device we have not seen before.')
            ->line('Device: '.$this->device)
            ->line('When: '.$this->when.($this->ip !== null ? ' · IP address '.$this->ip : ''))
            ->line('If this was you, you do not need to do anything.')
            ->action('This wasn\'t me, secure my account', $this->secureUrl)
            ->line('Securing your account signs it out everywhere and asks for a new password. The link works once, for 24 hours.');
    }
}
