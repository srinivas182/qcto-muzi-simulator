<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Sprint V1b: someone was added to the HQ team (for example an expert reviewer); they choose their own password. */
final class HqWelcome extends Notification
{
    use Greets, Queueable;

    public function __construct(private readonly string $role, private readonly string $inviter, public readonly string $url, private readonly int $days) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $app = (string) config('app.name');

        return (new MailMessage)
            ->subject("You're invited to the {$app} HQ team")
            ->greeting($this->greet($notifiable))
            ->line("{$this->inviter} added you to the {$app} HQ team as {$this->role}.")
            ->action('Choose your password', $this->url)
            ->line("The link works for {$this->days} days. If you were not expecting it, you can ignore this email.");
    }
}
