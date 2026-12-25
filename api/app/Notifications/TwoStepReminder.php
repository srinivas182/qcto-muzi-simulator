<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** SEC-1d: the daily reminder during the grace period. */
final class TwoStepReminder extends Notification
{
    use Greets, Queueable;

    public function __construct(public readonly string $deadline, public readonly string $url) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Set up two-step sign-in by '.$this->deadline)
            ->greeting($this->greet($notifiable))
            ->line('To keep learner records safe, two-step sign-in is now required. Please set it up by '.$this->deadline.'.')
            ->line('The easiest is a passkey: your face, fingerprint or phone screen lock. It takes about a minute.')
            ->action('Set it up on My account', $this->url)
            ->line('After '.$this->deadline.' you will only be able to open My account until it is set up.');
    }
}
