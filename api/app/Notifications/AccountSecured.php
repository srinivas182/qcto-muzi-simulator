<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** SEC-1a: tells HQ security that someone used "This wasn't me". Names the account, never the password or device id. */
final class AccountSecured extends Notification
{
    use Queueable;

    public function __construct(
        public readonly string $person,
        public readonly string $academy,
        public readonly string $device,
        public readonly ?string $ip,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Security: an account was secured after an unknown sign-in')
            ->greeting('Hello HQ security,')
            ->line($this->person.' ('.$this->academy.') said a new sign-in was not them and secured the account.')
            ->line('The device that signed in: '.$this->device.($this->ip !== null ? ' · IP address '.$this->ip : ''))
            ->line('Every device was signed out and password sign-in is blocked until they choose a new password. See the audit log for details.');
    }
}
