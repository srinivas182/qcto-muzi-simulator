<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** SEC-4: an email to the security address when the attack watch blocks an address or sees something odd. */
final class SecurityAlert extends Notification
{
    use Queueable;

    private const WHAT = [
        'blocked' => 'An address was blocked for a while',
        'account_locked' => 'An account was locked after many wrong passwords',
        'impossible_travel' => 'One account signed in from two countries within two hours',
        'virus' => 'An upload with a virus was refused',
        'scanner_down' => 'The virus scanner is not answering, so uploads are being refused',
    ];

    /** @param array<string, mixed> $detail */
    public function __construct(public readonly string $kind, public readonly ?string $ip, public readonly array $detail) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->subject('Security alert: '.(self::WHAT[$this->kind] ?? $this->kind))
            ->line(self::WHAT[$this->kind] ?? $this->kind)
            ->line('IP address: '.($this->ip ?? 'unknown').' · '.now()->toDayDateTimeString().' (server time)');
        foreach ($this->detail as $k => $v) {
            if ($v !== null && $v !== '') {
                $mail->line(str_replace('_', ' ', ucfirst((string) $k)).': '.(is_scalar($v) ? (string) $v : json_encode($v)));
            }
        }

        return $mail->line('Open HQ → Security to see recent events and lift a block early. Blocks end by themselves.');
    }
}
