<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Sprint C6b: the link that opens a free sign-up's progress on any device (and confirms the email address), in the
 * language the visitor used on the site.
 */
final class PreviewLink extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $academy, public readonly string $name, public readonly string $programme, public readonly string $url, public readonly string $lang) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $t = fn (string $k): string => (string) __("site.{$k}", ['academy' => $this->academy, 'name' => $this->name, 'programme' => $this->programme], $this->lang);

        return (new MailMessage)->subject($t('preview_subject'))->greeting($t('mail_hello'))->line($t('preview_body'))
            ->action($t('preview_action'), $this->url)->line($t('preview_note'))
            ->salutation('Developed and Maintained by Mayura Consultancy Services');
    }
}
