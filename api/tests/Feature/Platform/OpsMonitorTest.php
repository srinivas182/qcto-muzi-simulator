<?php

declare(strict_types=1);

namespace Tests\Feature\Platform;

use App\Jobs\QueueHeartbeat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Sprint 7.3: server monitoring emails ALERT_EMAIL once about problems, and stays quiet when all is well. */
final class OpsMonitorTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_stalled_worker_or_a_server_problem_sends_one_alert_an_hour(): void
    {
        Mail::fake();
        config(['app.alert_email' => 'ops@example.co.za']);
        (new QueueHeartbeat)->handle();
        $this->artisan('ops:monitor')->expectsOutput('All well.')->assertSuccessful();

        Cache::forever(QueueHeartbeat::KEY, now()->subMinutes(45)->timestamp); // the worker stopped 45 minutes ago
        $this->artisan('ops:monitor', ['--extra' => ['Disk is 92% full.']])
            ->expectsOutputToContain('queue worker has not run for 45 minutes')->expectsOutput('Disk is 92% full.')
            ->expectsOutput('Alert sent to ops@example.co.za.')->assertFailed();
        $this->artisan('ops:monitor', ['--extra' => ['Disk is 92% full.']])->doesntExpectOutput('Alert sent to ops@example.co.za.')->assertFailed(); // no flood

        (new QueueHeartbeat)->handle(); // fixed
        $this->artisan('ops:monitor', ['--quiet-ok' => true])->doesntExpectOutput('All well.')->assertSuccessful();
    }
}
