<?php

declare(strict_types=1);

use App\Jobs\QueueHeartbeat;
use App\Jobs\ReviveProgrammeBuilds;
use App\Jobs\WarmHeyGenCatalogue;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Billing (Sprint 3.3): expiries, monthly invoices and reminders. Safe to run more than once a day.
Schedule::command('billing:daily')->dailyAt('02:15')->withoutOverlapping();

// Learning (Sprint 4.6b): gentle reminders to quiet learners, in the morning (not on the hour: shared runners are busy then).
Schedule::command('learning:daily')->dailyAt('09:12')->timezone('Africa/Johannesburg')->withoutOverlapping();

// Operations (Sprint 7.3): a heartbeat through the queue, so the monitor can tell the worker is alive.
Schedule::job(new QueueHeartbeat)->everyFiveMinutes();
Schedule::job(new ReviveProgrammeBuilds)->everyMinute(); // U6-0: a deploy never leaves a programme build stuck
Schedule::command('reports:daily')->dailyAt('01:30')->timezone('Africa/Johannesburg')->withoutOverlapping(); // report trends (Sprint 9.1)
Schedule::command('reports:digest')->weeklyOn(1, '07:10')->timezone('Africa/Johannesburg')->withoutOverlapping(); // Monday digest (Sprint 9.4)
Schedule::command('attendance:purge-selfies')->dailyAt('02:40')->withoutOverlapping(); // POPIA retention (Sprint 8.1)
Schedule::command('attendance:auto-close')->everyFiveMinutes()->withoutOverlapping(); // ONE-1: a forgotten register closes 30 minutes after its end
Schedule::command('practical:purge-photos')->dailyAt('02:45')->withoutOverlapping(); // POPIA retention, the academy's setting (PE-1c)
Schedule::command('uploads:rescan')->weeklyOn(0, '03:30')->timezone('Africa/Johannesburg')->withoutOverlapping(); // SEC-5: report only; moving a file needs --quarantine by hand
Schedule::command('applications:purge')->dailyAt('02:50')->withoutOverlapping(); // POPIA retention (Sprint 10)
Schedule::job(new WarmHeyGenCatalogue)->cron('17 */12 * * *')->withoutOverlapping(); // P3: HeyGen's presenter library, ready for the picker
Schedule::command('two-step:remind')->dailyAt('08:05')->timezone('Africa/Johannesburg')->withoutOverlapping(); // SEC-1d: daily reminder during the grace period
Schedule::command('projects:remind')->dailyAt('07:20')->timezone('Africa/Johannesburg')->withoutOverlapping(); // U7-2a: SETA dates 14 and 3 days ahead
Schedule::command('presenters:expire')->dailyAt('02:55')->withoutOverlapping(); // POPIA: consent end dates (Sprint A4)

// Demo server only (Sprint 7.4): a fresh demo provider every night, if DEMO_NIGHTLY_RESET=true. Never in production.
if (config('app.demo_nightly_reset') && ! app()->isProduction()) {
    Schedule::command('demo:reset --force')->dailyAt('03:40')->timezone('Africa/Johannesburg')->withoutOverlapping();
}
