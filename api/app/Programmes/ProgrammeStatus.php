<?php

declare(strict_types=1);

namespace App\Programmes;

use App\Audit\AuditLogger;
use App\Models\Programme;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Validation\ValidationException;

/**
 * Pause or resume a programme (Srini, 14 Dec 2026: "pause the other programmes so we only work on the ones Muzi sent").
 *
 * Paused: hidden from academies' catalogue, packages on sale, websites, Try pages, the simulator gallery, Launch and the
 * deploy-time content load. Nothing is deleted, HQ still sees and edits it, and classes already running keep working.
 */
final class ProgrammeStatus
{
    public const ACTIVE = 'active';

    public const PAUSED = 'paused';

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly TenantContext $context,
        private readonly ProgrammeCatalogue $catalogue,
    ) {}

    public function set(Programme $programme, string $status, ?string $reason, User $actor): Programme
    {
        if (! in_array($status, [self::ACTIVE, self::PAUSED], true)) {
            throw ValidationException::withMessages(['status' => 'A programme is either active or paused.']);
        }
        $before = $programme->status;
        if ($before !== $status) {
            $programme->forceFill(['status' => $status])->save();
            $this->catalogue->forgetList();
            $this->context->runAs(null, fn () => $this->audit->record('programmes.'.($status === self::PAUSED ? 'paused' : 'resumed'), $programme,
                ['status' => [$before, $status]], ['programme' => $programme->code, 'reason' => $reason], $actor), platform: true);
        }

        return $programme;
    }

    public static function paused(Programme $programme): bool
    {
        return $programme->status === self::PAUSED;
    }
}
