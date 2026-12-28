<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Attendance\StillHereNotices;
use App\Models\AttendanceSession;
use App\Models\Tenant;
use App\Tenancy\TenantContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** PUSH-1: send the "Are you still here?" notifications (step 1), or the WhatsApp/SMS fallback a minute later (step 2). */
final class StillHereNotify implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public function __construct(public readonly string $tenantId, public readonly string $sessionId, public readonly string $pingId, public readonly bool $fallback = false) {}

    public function handle(TenantContext $context, StillHereNotices $notices): void
    {
        $tenant = Tenant::query()->find($this->tenantId);
        if ($tenant === null) {
            return;
        }
        $context->runAs($tenant, function () use ($notices): void {
            $session = AttendanceSession::query()->find($this->sessionId);
            if ($session !== null) {
                $this->fallback ? $notices->fallback($session, $this->pingId) : $notices->notify($session, $this->pingId);
            }
        });
    }
}
