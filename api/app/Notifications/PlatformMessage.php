<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * OB-5: a short personal email in the shared branded layout (instead of plain text): a greeting, a few lines, one
 * button, and a closing line. Used for interview invitations and reminders and documents to sign.
 */
final class PlatformMessage extends Notification
{
    use Queueable;

    /**
     * @param  list<string>  $lines
     * @param  list<string>  $after
     */
    public function __construct(
        public readonly string $subject,
        public readonly string $greeting,
        public readonly array $lines,
        public readonly ?string $actionText = null,
        public readonly ?string $actionUrl = null,
        public readonly array $after = [],
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $m = (new MailMessage)->subject($this->subject)->greeting($this->greeting);
        foreach ($this->lines as $line) {
            $m->line($line);
        }
        if ($this->actionText !== null && $this->actionUrl !== null) {
            $m->action($this->actionText, $this->actionUrl);
        }
        foreach ($this->after as $line) {
            $m->line($line);
        }

        return $m;
    }
}
