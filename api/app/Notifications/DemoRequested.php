<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\DemoRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** OB-1: tells HQ about a demo request from the landing page. */
final class DemoRequested extends Notification
{
    use Queueable;

    public function __construct(public readonly DemoRequest $demo, public readonly string $hqUrl) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $d = $this->demo;

        return (new MailMessage)
            ->subject("Demo request: {$d->academy}")
            ->replyTo($d->email, $d->name)
            ->line("{$d->name} from {$d->academy} would like a demo.")
            ->line("Email: {$d->email}".($d->phone ? " · Phone: {$d->phone}" : '').($d->learners ? " · About {$d->learners} learners" : ''))
            ->line($d->message ?: 'No message.')
            ->action('See demo requests in HQ', $this->hqUrl)
            ->salutation('Developed and Maintained by Mayura Consultancy Services');
    }
}
