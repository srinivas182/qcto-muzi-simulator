<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Jobs\QueueHeartbeat;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Sprint 7.3: the app's side of server monitoring. deploy.sh monitor (run by cron every 5 minutes) adds the
 * server's side (containers, disk, backups) and passes any problems here with --extra, so one email covers all.
 * An alert is sent at most once an hour for the same problems, so a long outage doesn't flood the inbox.
 */
final class OpsMonitor extends Command
{
    protected $signature = 'ops:monitor {--extra=* : Problems found by the server script} {--quiet-ok : Print nothing when all is well}';

    protected $description = 'Check the queue, failed jobs and the database, and email ALERT_EMAIL about problems';

    public function handle(): int
    {
        $problems = array_values(array_filter((array) $this->option('extra')));
        try {
            DB::select('select 1');
        } catch (Throwable $e) {
            $problems[] = 'The database is not answering: '.$e->getMessage();
        }
        $beat = (int) Cache::get(QueueHeartbeat::KEY, 0);
        if ($beat > 0 && now()->timestamp - $beat > 20 * 60) {
            $problems[] = 'The queue worker has not run for '.intdiv(now()->timestamp - $beat, 60).' minutes: AI drafting, messages and PDFs are waiting.';
        }
        try {
            $failed = DB::table('failed_jobs')->where('failed_at', '>=', now()->subHour())->count();
            $failed > 0 && $problems[] = "{$failed} background job(s) failed in the last hour (see: ./deploy.sh artisan queue:failed).";
        } catch (Throwable) {
            // no failed_jobs table yet
        }

        if ($problems === []) {
            $this->option('quiet-ok') || $this->info('All well.');
            Cache::forget('ops:last-alert');

            return self::SUCCESS;
        }
        foreach ($problems as $p) {
            $this->error($p);
        }
        $fingerprint = md5(implode('|', $problems));
        $to = (string) config('app.alert_email');
        if ($to !== '' && Cache::get('ops:last-alert') !== $fingerprint) {
            $host = (string) config('app.url');
            Mail::raw("SimuWork ({$host}) needs attention:\n\n- ".implode("\n- ", $problems)."\n\nOn the server: ./deploy.sh status and ./deploy.sh logs", function ($m) use ($to, $host): void {
                $m->to($to)->subject('SimuWork alert: '.parse_url($host, PHP_URL_HOST));
            });
            Cache::put('ops:last-alert', $fingerprint, now()->addHour());
            $this->line("Alert sent to {$to}.");
        }

        return self::FAILURE;
    }
}
