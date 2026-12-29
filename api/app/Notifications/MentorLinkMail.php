<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Mail\MailBrand;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** MENTOR-1: the mentor's link by email, the same link as the WhatsApp/SMS one. No learner data beyond a first name. */
final class MentorLinkMail extends Notification
{
    use Queueable;

    public function __construct(
        public readonly string $academy,
        public readonly string $ask,
        public readonly string $firstName,
        public readonly string $employer,
        public readonly string $url,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("{$this->academy}: {$this->firstName}'s workplace days")
            ->greeting('Hello')
            ->line("{$this->academy} asks: {$this->ask} {$this->firstName} at {$this->employer}.")
            ->action('Open', $this->url)
            ->line('When you open it, we send a one-time code to your phone and this email. No account or password is needed.')
            ->salutation('Thank you, '.MailBrand::current()['name']);
    }
}
