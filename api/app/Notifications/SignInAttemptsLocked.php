<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Identity\AccountLock;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** SEC-2: many wrong passwords on this account; password sign-in waits a while. */
final class SignInAttemptsLocked extends Notification
{
    use Greets, Queueable;

    public function __construct(public readonly int $minutes, public readonly ?string $ip) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Many wrong passwords on your account')
            ->greeting($this->greet($notifiable))
            ->line('Someone typed a wrong password for your account '.AccountLock::MAX.' times in a few minutes'.($this->ip !== null ? ', last from IP address '.$this->ip : '').'.')
            ->line("For your safety, signing in with a password is paused for {$this->minutes} minutes. You can still sign in with a code to your phone or a passkey.")
            ->line('If this was you, wait and try again. If it was not you, choose a new password with "Forgot password" and turn on two-step sign-in.');
    }
}
