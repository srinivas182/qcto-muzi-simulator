<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Sprint 10: tells the provider's admins about a new application from the website (no ID number in the email). */
final class NewApplication extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $academy, public readonly string $applicant, public readonly string $programme, public readonly string $url) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject("{$this->academy}: new application for {$this->programme}")
            ->line("{$this->applicant} applied on your website for {$this->programme}. A quick call within a day doubles the chance they enrol.")
            ->action('Open applications', $this->url)->salutation('Developed and Maintained by Mayura Consultancy Services');
    }
}
