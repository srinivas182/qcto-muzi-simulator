<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Email with a link to accept an invitation to a training provider's academy. */
final class InvitationLink extends Notification
{
    use Greets, Queueable;

    public function __construct(
        public readonly string $academy,
        public readonly string $url,
        public readonly ?string $invitationId = null, // 20 Dec 2026: the sent message's id is kept on the invitation
        public readonly ?string $name = null, // OB-5: who is invited, their role, and who invited them
        public readonly ?string $role = null,
        public readonly ?string $inviter = null,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $days = (int) config('identity.invitations.ttl_days');
        $who = $this->inviter !== null ? "{$this->inviter} has invited you" : 'You have been invited';
        $as = $this->role !== null && $this->role !== 'learner' ? " as **{$this->role}**" : '';

        if ($this->role === 'learner') {
            // A learner who was accepted: a welcome, not a staff invitation.
            return (new MailMessage)
                ->subject(($this->name !== null ? "{$this->name}, welcome" : 'Welcome')." to {$this->academy}")
                ->greeting($this->greet($notifiable, $this->name))
                ->line("Congratulations! You have a place at **{$this->academy}**.")
                ->line('Accept the invitation to choose your password. Then you can see your programme, your classes and your practice simulators on any phone or computer.')
                ->action('Start my learning', $this->url)
                ->line("This link is for you only and expires in {$days} days. If you have questions, reply to this email or contact the academy.");
        }

        return (new MailMessage)
            ->subject($this->name !== null ? "{$this->name}, you're invited to {$this->academy}" : "You're invited to {$this->academy}")
            ->greeting($this->greet($notifiable, $this->name))
            ->line("{$who} to join **{$this->academy}**{$as} on ".config('app.name').'.')
            ->line('Accept the invitation to choose your password and sign in. It takes about a minute.')
            ->action('Accept the invitation', $this->url)
            ->line("This invitation is for you only and expires in {$days} days. If you were not expecting it, you can ignore this email.");
    }
}
