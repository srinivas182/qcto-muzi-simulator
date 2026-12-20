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
        public readonly ?string $url = null, // OB-5c: where the learner signs in
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $first = trim((string) (preg_split('/\s+/', trim($this->firstNames))[0] ?? ''));

        // OB-5c (Srini): warm and personal, from the academy's own name (not its registered company name).
        return (new MailMessage)
            ->subject(($first !== '' ? "{$first}, your" : 'Your')." place on {$this->programme} is confirmed")
            ->greeting($first !== '' ? "Hi {$first}," : 'Hello,')
            ->line("Congratulations! **{$this->academy}** has accepted you on **{$this->programme}**.")
            ->line("Your acceptance letter ({$this->number}) is attached. Keep it safe: you may need it for your SETA registration, an employer or a bursary. Anyone can scan the QR code on it to check it is genuine.")
            ->line('**What to do next:** sign in, complete your details, and sign your induction checklist. Then you can start learning.')
            ->action('Open my learning', $this->url ?? (string) config('app.url'))
            ->attachData($this->pdf, "{$this->number}.pdf", ['mime' => 'application/pdf']);
    }
}
