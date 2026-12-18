<?php

declare(strict_types=1);

namespace App\Billing;

use App\Models\Tenant;
use App\Models\UsageEvent;
use App\Tenancy\TenantContext;
use Illuminate\Support\Carbon;

/**
 * U7-6: the meter for paid add-ons on the apply-to-exit package.
 *
 * - Codes (signing, interviews, mentor confirmations) are always sent and counted: flows depend on them.
 * - Reminders by SMS or WhatsApp go only while the provider has that add-on switched on and is under its monthly
 *   cap; otherwise the caller falls back to email (or the log).
 * - Providers without the apply-to-exit package are never metered: their LMS package is unchanged.
 */
final class UsageMeter
{
    public const KINDS = ['home_affairs', 'sms', 'whatsapp'];

    public function __construct(private readonly TenantContext $context) {}

    /** The provider on the apply-to-exit package, if the current request or job runs for one. */
    public function tenant(): ?Tenant
    {
        $t = $this->context->tenant();

        return $t !== null && ($t->settings['apply_exit'] ?? false) === true ? $t : null;
    }

    public function record(string $kind, string $purpose): void
    {
        if (! in_array($kind, self::KINDS, true) || $this->tenant() === null) {
            return;
        }
        UsageEvent::query()->create(['kind' => $kind, 'purpose' => $purpose, 'occurred_on' => today()->toDateString()]);
    }

    /** May a reminder go by this paid channel now? Always yes for providers not on the package. */
    public function allowsReminder(string $kind): bool
    {
        $t = $this->tenant();
        if ($t === null) {
            return true;
        }
        if (! ($t->settings['addons'][$kind] ?? true)) {
            return false;
        }
        $cap = $t->settings['caps'][$kind] ?? null;

        return $cap === null || $this->used($kind) < (int) $cap;
    }

    public function used(string $kind, ?string $month = null): int
    {
        $from = $month !== null ? Carbon::parse($month.'-01') : today()->startOfMonth();

        return UsageEvent::query()->where('kind', $kind)->whereBetween('occurred_on', [$from->copy()->startOfMonth()->toDateString(), $from->copy()->endOfMonth()->toDateString()])->count();
    }

    /** @return array<string, array{used: int, cap: int|null, on: bool}> this month, for the provider's page */
    public function summary(Tenant $t): array
    {
        $out = [];
        foreach (self::KINDS as $kind) {
            $out[$kind] = ['used' => $this->used($kind), 'cap' => isset($t->settings['caps'][$kind]) ? (int) $t->settings['caps'][$kind] : null,
                'on' => $kind === 'home_affairs' ? (bool) ($t->settings['home_affairs'] ?? false) : (bool) ($t->settings['addons'][$kind] ?? true)];
        }

        return $out;
    }
}
