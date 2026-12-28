<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Attendance\Attendance;
use App\Models\AttendanceSession;
use App\Models\Tenant;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

/**
 * ONE-1 (Srini, 28 Dec 2026): a register the facilitator forgot to close is closed 30 minutes after its end time,
 * exactly as if they had tapped Close (everyone not marked is absent), and shows "Closed automatically". Every 5 minutes.
 */
final class AttendanceAutoClose extends Command
{
    protected $signature = 'attendance:auto-close';

    protected $description = 'Close registers still open 30 minutes after their end time';

    public function handle(Attendance $attendance, TenantContext $context): int
    {
        $cutoff = CarbonImmutable::now()->subMinutes(Attendance::AUTO_CLOSE_AFTER_MINUTES);
        /** @var Collection<int, AttendanceSession> $due */
        $due = $context->runAs(null, fn () => AttendanceSession::query()->whereNull('closed_at')->where('ends_at', '<', $cutoff)->get(['id', 'tenant_id']), platform: true);
        $closed = 0;
        foreach ($due->groupBy('tenant_id') as $tenantId => $sessions) {
            $tenant = $context->runAs(null, fn () => Tenant::query()->find($tenantId), platform: true);
            if (! $tenant instanceof Tenant) {
                continue;
            }
            $closed += (int) $context->runAs($tenant, function () use ($sessions, $attendance): int {
                $n = 0;
                foreach ($sessions as $s) {
                    $session = AttendanceSession::query()->with('cohort')->whereKey($s->id)->whereNull('closed_at')->first();
                    if ($session instanceof AttendanceSession) {
                        $attendance->close($session, null);
                        $n++;
                    }
                }

                return $n;
            });
        }
        $this->info("{$closed} registers closed automatically.");

        return self::SUCCESS;
    }
}
