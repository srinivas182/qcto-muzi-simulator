<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** U7-2a: a SETA date on a project is 14 or 3 days away (or a tranche's evidence is not complete). */
final class ProjectDeadlineReminder extends Notification
{
    use Queueable;

    public function __construct(public readonly string $subject, public readonly string $body, public readonly string $url) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject($this->subject)->line($this->body)->action('Open the project', $this->url)
            ->salutation('Developed and Maintained by Mayura Consultancy Services');
    }
}
