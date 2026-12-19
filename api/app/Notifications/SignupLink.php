<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** CP-3: HQ's link to set up a new academy (choose centres, programmes and seats, then pay). */
final class SignupLink extends Notification
{
    use Queueable;

    public function __construct(public readonly string $url, public readonly int $days) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Set up your academy on Julo Code Simulators')
            ->line('You are invited to set up your training academy: add your centres, choose programmes and seats, and see the full price before you pay.')
            ->action('Set up my academy', $this->url)
            ->line("The link expires in {$this->days} days.")
            ->salutation('Developed and Maintained by Mayura Consultancy Services');
    }
}
