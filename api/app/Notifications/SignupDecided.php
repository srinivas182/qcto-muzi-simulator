<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** CP-3: HQ turned down a public sign-up (an approval sends the academy invitation instead). */
final class SignupDecided extends Notification
{
    use Queueable;

    public function __construct(public readonly string $academy, public readonly string $reason) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("Your sign-up for {$this->academy}")
            ->line("We could not approve the sign-up for {$this->academy}.")
            ->line("Reason: {$this->reason}")
            ->line('Reply to this email if you have questions.')
            ->salutation('Developed and Maintained by Mayura Consultancy Services');
    }
}
