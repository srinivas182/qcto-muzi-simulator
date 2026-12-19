<?php

declare(strict_types=1);

namespace App\Billing;

use App\Audit\AuditLogger;
use App\Models\Centre;
use App\Models\Invoice;
use App\Models\LicencePool;
use App\Models\PlanOrder;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * CP-3: one checkout for anything an academy buys from the price list.
 *
 * A cart (new centres, seats per centre, bundles) is priced by PlanPricing and becomes one plan order and one
 * invoice. Paying the invoice in full (Paystack, EFT recorded by HQ) opens everything at once: the new centres, a
 * seat pool per centre and programme running to the academy's renewal date, and the bundles. "On account"
 * academies get it all at once. Opening is safe to run twice.
 */
final class PlanCheckout
{
    public function __construct(
        private readonly PlanPricing $pricing,
        private readonly Invoicer $invoicer,
        private readonly AuditLogger $audit,
        private readonly TenantContext $context,
    ) {}

    /**
     * @param  list<array<string, mixed>>  $cart
     * @return array{order: PlanOrder, invoice: Invoice}
     */
    public function order(Tenant $tenant, array $cart, ?User $actor): array
    {
        if (LicenceOrders::isBlocked($tenant)) {
            throw new HttpException(423, 'An invoice is more than 30 days overdue. Pay it to buy more.');
        }

        return $this->context->runAs($tenant, fn (): array => DB::transaction(function () use ($tenant, $cart, $actor): array {
            $quote = $this->pricing->quote($tenant, $cart);
            $order = PlanOrder::query()->create(['cart' => $cart, 'lines' => $quote['lines'], 'renews_on' => $quote['renews_on'], 'ordered_by' => $actor?->id]);
            $lines = array_map(fn (array $l) => ['description' => $l['description'], 'quantity' => $l['quantity'], 'unit_cents' => $l['unit_cents'], 'amount_cents' => $l['amount_cents']], $quote['lines']);
            $invoice = $this->invoicer->issue($tenant, 'order', $lines, null, null, null, planOrder: $order);
            $this->audit->record('billing.plan_ordered', $order, null, ['invoice' => $invoice->number, 'lines' => count($lines), 'renews_on' => $quote['renews_on']], $actor);

            if (($tenant->payment_terms['mode'] ?? 'pay_first') === 'on_account') {
                $this->open($order);
            }

            return ['order' => $order->refresh(), 'invoice' => $invoice];
        }));
    }

    /** Open what a paid (or on-account) plan order bought. Runs in the academy's context. Safe to call twice. */
    public function open(PlanOrder $order): void
    {
        /** @var PlanOrder $order */
        $order = PlanOrder::query()->lockForUpdate()->findOrFail($order->id);
        if ($order->opened !== null || $order->status === PlanOrder::CANCELLED) {
            return;
        }
        /** @var Tenant $tenant */
        $tenant = Tenant::query()->findOrFail($order->tenant_id);
        $renews = $order->renews_on->copy();
        $centres = [];
        foreach ($order->cart as $item) {
            if (($item['type'] ?? null) === 'centre') {
                $centres[(string) $item['ref']] = Centre::query()->create(['name' => trim((string) $item['name']), 'address' => isset($item['town']) && $item['town'] !== '' ? (string) $item['town'] : null, 'plan_until' => $renews])->id;
            }
        }
        $pools = [];
        $credits = $tenant->bundle_credits;
        foreach ($order->lines as $line) {
            if ($line['type'] === 'seats') {
                $centreId = $centres[(string) $line['centre']] ?? (string) $line['centre'];
                $pools[] = LicencePool::query()->create([
                    'package_id' => $line['package'], 'programme_id' => DB::table('packages')->where('id', $line['package'])->value('programme_id'),
                    'centre_id' => $centreId, 'billing' => 'term', 'term_months' => (int) $line['months'], 'unit_price_cents' => (int) $line['year_cents'],
                    'seats' => (int) $line['quantity'], 'status' => LicencePool::ACTIVE, 'starts_on' => today(), 'ends_on' => $renews->copy()->subDay(),
                ])->id;
            } elseif ($line['type'] === 'bundle') {
                $kind = (string) $line['kind'];
                $credits[$kind] = (int) ($credits[$kind] ?? 0) + (int) $line['size'];
            }
        }
        $tenant->forceFill([
            'bundle_credits' => $credits,
            'renews_on' => $tenant->renews_on !== null && $tenant->renews_on->gt(today()) ? $tenant->renews_on : $renews,
            'status' => $tenant->status === Tenant::STATUS_TRIAL ? Tenant::STATUS_ACTIVE : $tenant->status,
            'status_changed_at' => $tenant->status === Tenant::STATUS_TRIAL ? now() : $tenant->status_changed_at,
        ])->save();
        $order->update(['status' => PlanOrder::PAID, 'opened' => ['centres' => $centres, 'pools' => $pools]]);
        $this->audit->record('billing.plan_opened', $order, null, ['centres' => count($centres), 'pools' => count($pools), 'renews_on' => $renews->toDateString()]);
    }

    /** A credited plan invoice: nothing opens, or what opened on account is closed again (seats in use stay counted). */
    public function cancel(PlanOrder $order): void
    {
        $order = PlanOrder::query()->lockForUpdate()->findOrFail($order->id);
        foreach ($order->opened['pools'] ?? [] as $poolId) {
            LicencePool::query()->whereKey($poolId)->update(['status' => LicencePool::CANCELLED]);
        }
        $order->update(['status' => PlanOrder::CANCELLED]);
    }

    /** The renewal date for a brand-new academy's first purchase. */
    public static function firstRenewal(?Carbon $today = null): Carbon
    {
        return PlanPricing::renewsOn(null, $today);
    }
}
