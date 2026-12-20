<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** OB-1: a one-time code that proves an email address belongs to the person signing up. */
final class EmailCode extends Notification
{
    use Queueable;

    public function __construct(public readonly string $code, public readonly int $minutes) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("Your Julo Code Simulators code: {$this->code}")
            ->line("Your code to confirm this email address is **{$this->code}**.")
            ->line("It expires in {$this->minutes} minutes. If you did not ask for it, you can ignore this email.")
            ->salutation('Developed and Maintained by Mayura Consultancy Services');
    }
}
