<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** SF-3b: the learner's letter of registration and acceptance, attached. */
final class AcceptanceLetterIssued extends Notification
{
    use Queueable;

    public function __construct(
        public readonly string $academy,
        public readonly string $firstNames,
        public readonly string $programme,
        public readonly string $number,
        public readonly string $pdf,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("Your place on {$this->programme} is confirmed")
            ->greeting("Dear {$this->firstNames}")
            ->line("{$this->academy} is pleased to confirm your registration and acceptance on {$this->programme}.")
            ->line("Your letter ({$this->number}) is attached. Keep it safe: you may need it for your SETA registration, your employer or a bursary.")
            ->line('Scan the QR code on the letter to check it is genuine.')
            ->attachData($this->pdf, "{$this->number}.pdf", ['mime' => 'application/pdf'])
            ->salutation('Developed and Maintained by Mayura Consultancy Services');
    }
}
