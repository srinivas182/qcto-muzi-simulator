<?php

declare(strict_types=1);

namespace App\Jobs;

use App\CodeRun\CodeRunner;
use App\Learning\Progress;
use App\Models\Activity;
use App\Models\Attempt;
use App\Models\Enrolment;
use App\Models\Tenant;
use App\Tenancy\TenantContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use RuntimeException;

/**
 * P2c-2: a coding attempt that counts (real-job mode) is re-checked on the server before it counts. The learner's
 * final code runs against every check of the job, hidden ones included, on the runner; the attempt passes only if
 * the server agrees. While the runner is busy the attempt stays "pending" and the job tries again.
 */
final class RecheckCodeAttempt implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 8;

    public int $timeout = 120;

    public function __construct(public readonly string $tenantId, public readonly string $attemptId) {}

    /** @return list<int> */
    public function backoff(): array
    {
        return [30, 60, 120, 300, 600, 1200, 3600];
    }

    public function handle(CodeRunner $runner, TenantContext $context): void
    {
        $tenant = Tenant::query()->find($this->tenantId);
        if ($tenant === null) {
            return;
        }
        $context->runAs($tenant, function () use ($runner): void {
            $attempt = Attempt::query()->find($this->attemptId);
            if ($attempt === null || ($attempt->result['server_check'] ?? null) !== 'pending') {
                return;
            }
            /** @var Activity|null $activity */
            $activity = Activity::query()->find($attempt->activity_id);
            $wb = (array) ($activity?->content['workbench'] ?? []);
            $code = (string) ($attempt->result['code'] ?? '');
            try {
                $run = $runner->run((string) ($wb['language'] ?? 'javascript'), $code, [...(array) ($wb['tests'] ?? []), ...(array) ($wb['hidden'] ?? [])]);
            } catch (RuntimeException $e) {
                $this->release($this->backoff()[min($this->attempts() - 1, 6)]);

                return;
            }
            $ok = $run['error'] === null && $run['results'] !== [] && collect($run['results'])->every(fn (array $r) => $r['ok']);
            $result = $attempt->result;
            $result['server_check'] = $ok ? 'passed' : 'failed';
            $result['passed'] = $ok && ($result['device_passed'] ?? false);
            $result['server_results'] = ['ok' => collect($run['results'])->where('ok', true)->count(), 'n' => count($run['results']), 'error' => $run['error'] !== null];
            $attempt->update(['result' => $result]);
            $enrolment = Enrolment::query()->find($attempt->enrolment_id);
            $enrolment !== null && Progress::refresh($enrolment);
        });
    }
}
