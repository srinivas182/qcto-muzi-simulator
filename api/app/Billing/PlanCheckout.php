<?php

declare(strict_types=1);

namespace App\Billing;

use App\Audit\AuditLogger;
use App\Models\BillingSetting;
use App\Models\Centre;
use App\Models\Invoice;
use App\Models\LicencePool;
use App\Models\PlanOrder;
use App\Models\Programme;
use App\Models\Tenant;
use App\Models\User;
use App\Programmes\Readiness;
use App\Tenancy\TenantContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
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
            throw new HttpException(423, 'An invoice is more than 30 days overdue, or its proof of payment was not accepted. Settle it to buy more.');
        }
        if (self::onTrial($tenant)) {
            throw ValidationException::withMessages(['cart' => 'During the free trial, start your paid plan first (Plan & seats → Start my paid plan). Then you can add more.']);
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
        if ($order->kind === PlanOrder::RENEWAL) {
            $this->openRenewal($order, $tenant);

            return;
        }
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
        $activate = $tenant->status === Tenant::STATUS_TRIAL && $order->kind !== PlanOrder::TRIAL; // a free trial stays a trial
        $tenant->forceFill([
            'bundle_credits' => $credits,
            'renews_on' => $tenant->renews_on !== null && $tenant->renews_on->gt(today()) ? $tenant->renews_on : $renews,
            'status' => $activate ? Tenant::STATUS_ACTIVE : $tenant->status,
            'status_changed_at' => $activate ? now() : $tenant->status_changed_at,
        ])->save();
        $order->update(['status' => PlanOrder::PAID, 'opened' => ['centres' => $centres, 'pools' => $pools]]);
        $this->audit->record('billing.plan_opened', $order, null, ['centres' => count($centres), 'pools' => count($pools), 'renews_on' => $renews->toDateString()]);
    }

    /**
     * CP-5: the free trial is on, and the cart has no more programmes than it includes.
     *
     * @param  list<array<string, mixed>>  $cart
     */
    public static function assertTrial(array $cart): void
    {
        $settings = BillingSetting::current();
        if ($settings->trial_days < 1) {
            throw ValidationException::withMessages(['payment' => 'There is no free trial at the moment. Choose Pay now.']);
        }
        $codes = array_unique(array_map(fn ($i) => (string) $i['programme'], array_filter($cart, fn ($i) => ($i['type'] ?? null) === 'seats' && (int) ($i['seats'] ?? 0) > 0)));
        if (count($codes) > $settings->trial_programmes) {
            throw ValidationException::withMessages(['cart' => "The free trial includes up to {$settings->trial_programmes} programmes. Remove one, or choose Pay now."]);
        }
    }

    /** CP-5: is this academy in a free trial that has not been converted to a paid plan? */
    public static function onTrial(Tenant $tenant): bool
    {
        return $tenant->status === Tenant::STATUS_TRIAL && $tenant->renews_on !== null;
    }

    /**
     * CP-5: a free trial for a new academy: its centres and up to N programmes open at once for HQ's trial days,
     * with nothing to pay. Seats end with the trial; the academy then starts its paid plan from Plan & seats.
     *
     * @param  list<array<string, mixed>>  $cart
     */
    public function trial(Tenant $tenant, array $cart, ?User $actor): PlanOrder
    {
        $settings = BillingSetting::current();
        self::assertTrial($cart);
        $seats = array_values(array_filter($cart, fn ($i) => ($i['type'] ?? null) === 'seats' && (int) ($i['seats'] ?? 0) > 0));
        $ends = today()->addDays($settings->trial_days);
        $names = [];
        $lines = [];
        foreach ($cart as $item) {
            if (($item['type'] ?? null) === 'centre') {
                $names[(string) $item['ref']] = (string) $item['name'];
                $lines[] = ['type' => 'centre', 'description' => "Free trial: centre plan for {$item['name']} to ".$ends->format('j M Y'), 'centre' => (string) $item['ref'], 'programme' => null,
                    'quantity' => 1, 'unit_cents' => 0, 'months' => 1, 'amount_cents' => 0];
            }
        }
        foreach ($seats as $item) {
            $programme = Programme::query()->where('code', $item['programme'])->where('status', 'active')->first()
                ?? throw ValidationException::withMessages(['cart' => "The programme {$item['programme']} is not on sale."]);
            $package = PlanPricing::seatPackage($programme) ?? throw ValidationException::withMessages(['cart' => "{$programme->title} has no seat price yet."]);
            $centre = $names[(string) $item['centre']] ?? throw ValidationException::withMessages(['cart' => 'Each programme must be for one of your training centres.']);
            $band = $package->prices->sortBy('from_seats')->first();
            $lines[] = ['type' => 'seats', 'description' => "Free trial: {$programme->title}, {$item['seats']} seats at {$centre}", 'centre' => (string) $item['centre'], 'programme' => $programme->code,
                'quantity' => (int) $item['seats'], 'unit_cents' => 0, 'months' => 1, 'amount_cents' => 0, 'year_cents' => (int) ($band->unit_price_cents ?? 0), 'package' => $package->id];
        }

        return $this->context->runAs($tenant, function () use ($cart, $lines, $ends, $actor): PlanOrder {
            $order = PlanOrder::query()->create(['kind' => PlanOrder::TRIAL, 'cart' => array_values(array_filter($cart, fn ($i) => ($i['type'] ?? null) !== 'bundle')), 'lines' => $lines, 'renews_on' => $ends, 'ordered_by' => $actor?->id]);
            $this->audit->record('billing.trial_started', $order, null, ['ends_on' => $ends->toDateString()], $actor);
            $this->open($order);

            return $order->refresh();
        });
    }

    /**
     * Srini, 21 Dec 2026: HQ starts the free trial for an academy that has no seats (for example one HQ added by
     * hand, which starts with no programmes). Same rules as the public trial: up to the trial's number of programmes,
     * only programmes ready for learners, nothing to pay; the seats go to the academy's first centre (one is made if
     * it has none).
     *
     * @param  list<string>  $codes
     */
    public function grantTrial(Tenant $tenant, array $codes, int $seats, User $actor): PlanOrder
    {
        $settings = BillingSetting::current();
        $codes = array_values(array_unique($codes));
        if ($settings->trial_days < 1) {
            throw ValidationException::withMessages(['programmes' => 'Free trials are switched off in the price list (trial days is 0).']);
        }
        if ($codes === [] || count($codes) > $settings->trial_programmes) {
            throw ValidationException::withMessages(['programmes' => "Choose 1 to {$settings->trial_programmes} programmes for the free trial."]);
        }
        if (! in_array($tenant->status, [Tenant::STATUS_TRIAL, Tenant::STATUS_ACTIVE], true)) {
            throw ValidationException::withMessages(['programmes' => 'This academy is not active.']);
        }
        $live = app(Readiness::class)->liveCodes();
        $ends = today()->addDays($settings->trial_days);

        return $this->context->runAs($tenant, function () use ($codes, $seats, $live, $ends, $actor): PlanOrder {
            if (LicencePool::query()->whereIn('status', [LicencePool::ACTIVE, LicencePool::PENDING])->exists()) {
                throw ValidationException::withMessages(['programmes' => 'This academy already has seats. Add programmes from its Plan & seats instead.']);
            }
            $centre = Centre::query()->orderBy('created_at')->first();
            $ref = $centre->id ?? 'c1';
            $cart = $centre === null ? [['type' => 'centre', 'ref' => 'c1', 'name' => 'Main centre', 'town' => null]] : [];
            $lines = $centre === null ? [['type' => 'centre', 'description' => 'Free trial: centre plan for Main centre to '.$ends->format('j M Y'), 'centre' => 'c1', 'programme' => null,
                'quantity' => 1, 'unit_cents' => 0, 'months' => 1, 'amount_cents' => 0]] : [];
            foreach ($codes as $code) {
                $programme = Programme::query()->where('code', $code)->where('status', 'active')->first();
                if ($programme === null || ! in_array($code, $live, true)) {
                    throw ValidationException::withMessages(['programmes' => "{$code} is not ready for learners yet."]);
                }
                $package = PlanPricing::seatPackage($programme) ?? throw ValidationException::withMessages(['programmes' => "{$programme->title} has no seat price yet (HQ → Price list)."]);
                $band = $package->prices->sortBy('from_seats')->first();
                $cart[] = ['type' => 'seats', 'centre' => $ref, 'programme' => $code, 'seats' => $seats];
                $lines[] = ['type' => 'seats', 'description' => "Free trial: {$programme->title}, {$seats} seats", 'centre' => $ref, 'programme' => $code,
                    'quantity' => $seats, 'unit_cents' => 0, 'months' => 1, 'amount_cents' => 0, 'year_cents' => (int) ($band->unit_price_cents ?? 0), 'package' => $package->id];
            }
            $order = PlanOrder::query()->create(['kind' => PlanOrder::TRIAL, 'cart' => $cart, 'lines' => $lines, 'renews_on' => $ends, 'ordered_by' => $actor->id]);
            $this->audit->record('billing.trial_started', $order, null, ['ends_on' => $ends->toDateString(), 'by_hq' => true, 'programmes' => $codes], $actor);
            $this->open($order);

            return $order->refresh();
        });
    }

    /**
     * CP-5: everything the academy has (every centre and its seats per programme), renewed for 12 months from the
     * renewal date (or from today when the date has passed or the academy is on a free trial).
     *
     * @return array{start: Carbon, cart: list<array<string, mixed>>}
     */
    public static function renewalCart(Tenant $tenant): array
    {
        $start = ! self::onTrial($tenant) && $tenant->renews_on !== null && $tenant->renews_on->gt(today()) ? $tenant->renews_on->copy() : today();
        $cart = [];
        $centres = Centre::query()->orderBy('created_at')->get();
        $first = $centres->first()?->id;
        foreach ($centres as $c) {
            $cart[] = ['type' => 'centre', 'ref' => $c->id, 'name' => $c->name];
        }
        $pools = LicencePool::query()->with('programme:id,code')->where('billing', 'term')
            ->where(fn ($q) => $q->where('status', LicencePool::ACTIVE)->orWhere(fn ($q) => $q->where('status', LicencePool::EXPIRED)->where('ends_on', '>=', today()->subDays(90))))->get();
        foreach ($pools->groupBy(fn (LicencePool $p) => ($p->centre_id ?? $first).'|'.$p->programme->code) as $key => $group) {
            [$centre, $code] = explode('|', (string) $key, 2);
            $cart[] = ['type' => 'seats', 'centre' => $centre, 'programme' => $code, 'seats' => (int) $group->sum('seats')];
        }

        return ['start' => $start, 'cart' => $cart];
    }

    /**
     * CP-5: renew (or turn a free trial into a paid plan): one invoice for 12 months. Seats per centre and programme
     * may be changed, but never below the seats in use.
     *
     * @param  array<string, int>  $seats  "<centre id>|<programme code>" => seats
     * @return array{order: PlanOrder, invoice: Invoice}
     */
    public function renew(Tenant $tenant, array $seats, ?User $actor): array
    {
        if (LicenceOrders::isBlocked($tenant)) {
            throw new HttpException(423, 'An invoice is more than 30 days overdue, or its proof of payment was not accepted. Settle it first.');
        }

        return $this->context->runAs($tenant, fn (): array => DB::transaction(function () use ($tenant, $seats, $actor): array {
            if (PlanOrder::query()->where('kind', PlanOrder::RENEWAL)->where('status', PlanOrder::PENDING)->exists()) {
                throw ValidationException::withMessages(['renewal' => 'A renewal invoice is already waiting. Pay it, or ask HQ to cancel it.']);
            }
            ['start' => $start, 'cart' => $cart] = self::renewalCart($tenant);
            $cart = $this->renewalSeats($cart, $seats);
            $quote = $this->pricing->quote($tenant, $cart, $start);
            $order = PlanOrder::query()->create(['kind' => PlanOrder::RENEWAL, 'starts_on' => $start, 'cart' => $cart, 'lines' => $quote['lines'], 'renews_on' => $quote['renews_on'], 'ordered_by' => $actor?->id]);
            $lines = array_map(fn (array $l) => ['description' => 'Renewal: '.$l['description'], 'quantity' => $l['quantity'], 'unit_cents' => $l['unit_cents'], 'amount_cents' => $l['amount_cents']], $quote['lines']);
            $invoice = $this->invoicer->issue($tenant, 'order', $lines, null, null, null, planOrder: $order);
            $this->audit->record('billing.renewal_ordered', $order, null, ['invoice' => $invoice->number, 'from' => $start->toDateString(), 'to' => $quote['renews_on']], $actor);
            if (($tenant->payment_terms['mode'] ?? 'pay_first') === 'on_account') {
                $this->open($order);
            }

            return ['order' => $order->refresh(), 'invoice' => $invoice];
        }));
    }

    /**
     * The renewal's price, without ordering it.
     *
     * @param  array<string, int>  $seats
     * @return array<string, mixed>
     */
    public function renewalQuote(Tenant $tenant, array $seats): array
    {
        return $this->context->runAs($tenant, function () use ($tenant, $seats): array {
            ['start' => $start, 'cart' => $cart] = self::renewalCart($tenant);

            return $this->pricing->quote($tenant, $this->renewalSeats($cart, $seats), $start) + ['starts_on' => $start->toDateString()];
        });
    }

    /**
     * @param  list<array<string, mixed>>  $cart
     * @param  array<string, int>  $seats
     * @return list<array<string, mixed>>
     */
    private function renewalSeats(array $cart, array $seats): array
    {
        foreach ($cart as $i => $item) {
            if ($item['type'] !== 'seats') {
                continue;
            }
            $key = $item['centre'].'|'.$item['programme'];
            if (! array_key_exists($key, $seats)) {
                continue;
            }
            $used = (int) DB::table('enrolments')->join('licence_pools', 'licence_pools.id', '=', 'enrolments.licence_pool_id')
                ->where('licence_pools.centre_id', $item['centre'])->where('licence_pools.programme_id', Programme::query()->where('code', $item['programme'])->value('id'))
                ->where('licence_pools.status', LicencePool::ACTIVE)->where('enrolments.holds_seat', true)->count();
            if ((int) $seats[$key] < $used) {
                throw ValidationException::withMessages(['seats' => "Keep at least {$used} seats: learners are using them."]);
            }
            $cart[$i]['seats'] = (int) $seats[$key];
        }

        return array_values(array_filter($cart, fn ($i) => $i['type'] !== 'seats' || $i['seats'] > 0));
    }

    /** A paid renewal: centre plans and the same seat pools run on to the new renewal date (learners keep their seats). */
    private function openRenewal(PlanOrder $order, Tenant $tenant): void
    {
        $renews = $order->renews_on->copy();
        $first = Centre::query()->orderBy('created_at')->value('id');
        $extended = [];
        foreach ($order->lines as $line) {
            if ($line['type'] === 'centre') {
                Centre::query()->whereKey($line['centre'])->update(['plan_until' => $renews]);

                continue;
            }
            if ($line['type'] !== 'seats') {
                continue;
            }
            $programmeId = DB::table('packages')->where('id', $line['package'])->value('programme_id');
            $pools = LicencePool::query()->lockForUpdate()->where('programme_id', $programmeId)->where('billing', 'term')
                ->where(fn ($q) => $q->where('centre_id', $line['centre'])->when($line['centre'] === $first, fn ($q) => $q->orWhereNull('centre_id')))
                ->whereIn('status', [LicencePool::ACTIVE, LicencePool::EXPIRED])->orderByDesc('ends_on')->get();
            $left = (int) $line['quantity'];
            foreach ($pools as $i => $pool) {
                $used = SeatUsage::used($pool);
                $seats = $i === 0 ? max($used, $left - $pools->slice(1)->sum(fn (LicencePool $p) => SeatUsage::used($p))) : $used;
                $pool->fill(['seats' => $seats, 'status' => LicencePool::ACTIVE, 'ends_on' => $renews->copy()->subDay(), 'term_months' => 12, 'unit_price_cents' => (int) $line['year_cents'], 'package_id' => $line['package']])->save();
                $extended[] = $pool->id;
            }
            if ($pools->isEmpty()) {
                $extended[] = LicencePool::query()->create([
                    'package_id' => $line['package'], 'programme_id' => $programmeId, 'centre_id' => $line['centre'], 'billing' => 'term', 'term_months' => 12,
                    'unit_price_cents' => (int) $line['year_cents'], 'seats' => $left, 'status' => LicencePool::ACTIVE, 'starts_on' => $order->starts_on ?? today(), 'ends_on' => $renews->copy()->subDay(),
                ])->id;
            }
        }
        $activate = $tenant->status === Tenant::STATUS_TRIAL;
        $tenant->forceFill(['renews_on' => $renews, 'status' => $activate ? Tenant::STATUS_ACTIVE : $tenant->status, 'status_changed_at' => $activate ? now() : $tenant->status_changed_at])->save();
        $order->update(['status' => PlanOrder::PAID, 'opened' => ['centres' => [], 'pools' => $extended]]);
        $this->audit->record('billing.plan_renewed', $order, null, ['pools' => count($extended), 'renews_on' => $renews->toDateString()]);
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
