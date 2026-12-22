<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Identity\OtpService;
use Database\Seeders\DemoSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Throwable;

/**
 * Sprint 7.1: refuse to run production with unsafe settings. deploy.sh runs this before switching traffic.
 *
 * The most important check is the database role: row-level security keeps providers apart, and a superuser or
 * a role with BYPASSRLS would ignore it.
 */
final class OpsCheck extends Command
{
    protected $signature = 'ops:check';

    protected $description = 'Check production safety: database role, app key, debug off, queue, cache, HTTPS';

    public function handle(): int
    {
        $failed = false;
        $check = function (string $what, bool $ok, string $fix = '') use (&$failed): void {
            $this->line(($ok ? '  <info>ok</info>   ' : '  <error>FAIL</error> ').$what.($ok || $fix === '' ? '' : " — {$fix}"));
            $failed = $failed || ! $ok;
        };

        try {
            $role = DB::selectOne('select rolsuper, rolbypassrls from pg_roles where rolname = current_user');
            $check('Database reachable', true);
            $check('App database role is not a superuser', ! $role->rolsuper, 'connect as the simuwork role, never postgres');
            $check('App database role cannot bypass row-level security', ! $role->rolbypassrls, 'ALTER ROLE ... NOBYPASSRLS');
            $forced = (int) DB::selectOne("select count(*) as n from pg_class c join pg_namespace n on n.oid = c.relnamespace where n.nspname = 'public' and c.relrowsecurity and not c.relforcerowsecurity")->n;
            $check('Row-level security is forced on every protected table', $forced === 0, "{$forced} table(s) not forced");
        } catch (Throwable $e) {
            $check('Database reachable', false, $e->getMessage());
        }
        $check('APP_KEY is set', (string) config('app.key') !== '', 'php artisan key:generate (once, and keep it safe)');
        if (! app()->environment('local', 'testing')) { // production and staging (the demo server) alike
            $check('Debug is off', ! config('app.debug'), 'APP_DEBUG=false');
            $check('APP_URL uses https', str_starts_with((string) config('app.url'), 'https://'));
            $check('Demo accounts use a private password', config('app.demo_password') !== DemoSeeder::PUBLIC_PASSWORD, 'set DEMO_PASSWORD (deploy.sh install --demo does this)');
            if (config('mail.default') === 'log') {
                $this->line('  <comment>note</comment> Emails, including monitoring alerts, go to the server log until SMTP is set (MAIL_MAILER=smtp).');
            }
        }
        $check('Queue uses Redis', config('queue.default') === 'redis', 'QUEUE_CONNECTION=redis');
        try {
            Redis::connection()->ping();
            $check('Redis reachable', true);
        } catch (Throwable $e) {
            $check('Redis reachable', false, $e->getMessage());
        }
        $check('PLATFORM_DOMAIN is set', (string) config('tenancy.platform_domain') !== 'simuwork.test' || app()->environment('local', 'testing', 'staging'), 'PLATFORM_DOMAIN=your domain');

        if (OtpService::testCode() !== null) {
            $this->line('  <comment>note</comment> One-time codes are in TEST MODE (OTP_TEST_CODE): every code is the same and none is sent. Remove it, or turn test codes off in HQ → Settings → Sign-in codes, before real learners use this server.');
        }
        $this->line($failed ? '<error>Not safe to run in production.</error>' : '<info>All checks passed.</info>');

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
