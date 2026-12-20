<?php

declare(strict_types=1);

namespace App\Identity;

use App\Models\Invitation;
use App\Models\Role;
use App\Models\User;
use App\Notifications\InvitationLink;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * 20 Dec 2026 (Srini: "Brevo is enabled, and the invite email to staff didn't go"): sends an invitation email and
 * records the outcome on the invitation, so the academy (and HQ) see "Email sent" with the email service's message
 * id, or "Not sent" with the reason, and can resend. A failed email never stops the invitation being made: the link
 * can still be copied and shared.
 */
final class InvitationMail
{
    public static function send(Invitation $invitation, string $academy, string $url): void
    {
        try {
            // OB-5: a personal invitation: the person's name, their role, and who invited them.
            $role = $invitation->role === 'learner' ? 'learner' : Role::query()->where('key', $invitation->role)->value('name'); // a learner gets a welcome
            $inviter = $invitation->invited_by !== null ? User::query()->whereKey($invitation->invited_by)->value('name') : null;
            Notification::route('mail', mb_strtolower(trim((string) $invitation->email)))->notify(new InvitationLink($academy, $url, $invitation->id,
                $invitation->name !== '' ? $invitation->name : null, is_string($role) ? $role : null, is_string($inviter) ? $inviter : null));
            $invitation->forceFill(['email_sent_at' => now(), 'email_failed_at' => null, 'email_error' => null])->save();
        } catch (Throwable $e) {
            report($e);
            $invitation->forceFill(['email_failed_at' => now(), 'email_error' => self::reason($e)])->save();
        }
    }

    /** The service's own words, shortened, with anything that looks like a key taken out. */
    public static function reason(Throwable $e): string
    {
        $text = (string) preg_replace('/(xkeysib-|api[-_ ]?key[=: ]*)[A-Za-z0-9_-]+/i', '$1…', $e->getMessage());

        return mb_substr(trim((string) preg_replace('/\s+/', ' ', $text)) ?: class_basename($e), 0, 300);
    }

    /** @return array{sent_at: string|null, failed_at: string|null, error: string|null, message_id: string|null} */
    public static function status(Invitation $i): array
    {
        return ['sent_at' => $i->email_sent_at?->toIso8601String(), 'failed_at' => $i->email_failed_at?->toIso8601String(), 'error' => $i->email_error, 'message_id' => $i->email_message_id];
    }
}
