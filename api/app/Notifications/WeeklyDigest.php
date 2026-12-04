<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The Monday digest (Sprint 9.4): last week's three numbers and the three learners who most need someone, so a
 * provider admin knows without logging in. Admins switch it off in Academy settings.
 */
final class WeeklyDigest extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  array{active: int, runs: int, attendance: int|null, competent: int}  $week
     * @param  list<array{name: string, cohort: string, why: string}>  $people
     */
    public function __construct(public readonly string $academy, public readonly array $week, public readonly array $people, public readonly string $url) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $m = (new MailMessage)->subject("{$this->academy}: your week in numbers")
            ->line("Learners active: {$this->week['active']} · Simulator runs: {$this->week['runs']} · Attendance: ".($this->week['attendance'] === null ? '–' : $this->week['attendance'].'%')." · Competent decisions: {$this->week['competent']}.");
        if ($this->people === []) {
            $m->line('Nobody needs extra help this week. Well done.');
        } else {
            $m->line('Learners who need someone this week:');
            foreach ($this->people as $p) {
                $m->line("• {$p['name']} ({$p['cohort']}): {$p['why']}");
            }
        }

        return $m->action('Open the reports', $this->url)->line('You can switch this email off in Academy settings.')->salutation('Developed and Maintained by Mayura Consultancy Services');
    }
}
