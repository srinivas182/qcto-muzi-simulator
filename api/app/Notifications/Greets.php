<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Mail\MailBrand;
use App\Models\User;

/**
 * OB-5 (20 Dec 2026): emails greet the person by name ("Hi Lilli,"). A message to an academy's billing or admin
 * address greets the team ("Hello Mayura Academy team,"); when nothing is known, "Hello,".
 */
trait Greets
{
    protected function greet(object $notifiable, ?string $name = null): string
    {
        $name ??= $notifiable instanceof User ? (string) $notifiable->name : null;
        $first = $name !== null ? trim((string) (preg_split('/\s+/', trim($name))[0] ?? '')) : '';

        return $first !== '' ? "Hi {$first}," : 'Hello,';
    }

    protected function greetTeam(): string
    {
        return 'Hello '.MailBrand::current()['name'].' team,';
    }
}
