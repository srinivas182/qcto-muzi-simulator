<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Sprint 10: "we have your application", in the language the applicant used on the site. */
final class ApplicationReceived extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $academy, public readonly string $firstName, public readonly string $programme, public readonly string $lang) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $t = fn (string $k): string => (string) __("site.{$k}", ['academy' => $this->academy, 'name' => $this->firstName, 'programme' => $this->programme], $this->lang);

        return (new MailMessage)->subject($t('mail_subject'))->greeting($t('mail_hello'))->line($t('mail_body'))->line($t('mail_next'))
            ->salutation('Developed and Maintained by Mayura Consultancy Services');
    }
}
