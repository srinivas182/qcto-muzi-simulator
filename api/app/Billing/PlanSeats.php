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
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * CP-4: the academy's "Plan & seats": its centres, each centre's programmes and seats (used and free), the renewal
 * date, bundle credits and unpaid plan invoices; renaming a centre; and moving unused seats between centres.
 * Buying (a centre, a programme, seats, bundles) goes through PlanCheckout. Runs in the academy's context.
 */
final class PlanSeats
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @return array<string, mixed> */
    public function present(Tenant $tenant): array
    {
        $pools = LicencePool::query()->with('programme:id,code,title')->where('status', LicencePool::ACTIVE)->get();
        $used = DB::table('enrolments')->whereIn('licence_pool_id', $pools->pluck('id'))->where('holds_seat', true)
            ->selectRaw('licence_pool_id, count(*) as n')->groupBy('licence_pool_id')->pluck('n', 'licence_pool_id');
        $centres = Centre::query()->orderBy('created_at')->get();
        $first = $centres->first()?->id;

        $settings = BillingSetting::current();
        $pending = Invoice::query()->whereNotNull('plan_order_id')->where('status', Invoice::ISSUED)->orderBy('issue_date')->get()
            ->map(fn (Invoice $i) => ['id' => $i->id, 'number' => $i->number, 'total_cents' => $i->total_cents, 'balance_cents' => $i->balanceCents(), 'due_date' => $i->due_date->toDateString(),
                'lines' => array_column($i->lines, 'description')])->values()->all();

        return [
            'renews_on' => $tenant->renews_on?->toDateString(),
            'trial' => PlanCheckout::onTrial($tenant), // CP-5: a free trial, turned into a paid plan by renewing
            'months_left' => PlanPricing::months($tenant->renews_on),
            'centre_year_cents' => $settings->centre_year_cents,
            'bundle_credits' => $tenant->bundle_credits,
            'pending' => $pending,
            'centres' => $centres->map(function (Centre $c) use ($pools, $used, $first): array {
                // Pools from before CP-1 have no centre: they count at the first centre.
                $mine = $pools->filter(fn (LicencePool $p) => $p->centre_id === $c->id || ($p->centre_id === null && $c->id === $first));

                return [
                    'id' => $c->id, 'name' => $c->name, 'address' => $c->address, 'plan_until' => $c->plan_until?->toDateString(),
                    'programmes' => $mine->groupBy('programme_id')->map(function ($group) use ($used): array {
                        /** @var LicencePool $one */
                        $one = $group->first();
                        $seats = (int) $group->sum('seats');
                        $inUse = (int) $group->sum(fn (LicencePool $p) => (int) ($used[$p->id] ?? 0));

                        return ['code' => $one->programme->code, 'title' => $one->programme->title, 'seats' => $seats, 'used' => $inUse, 'free' => max(0, $seats - $inUse),
                            'ends_on' => $group->max(fn (LicencePool $p) => $p->ends_on?->toDateString())];
                    })->sortBy('title')->values()->all(),
                ];
            })->values()->all(),
        ];
    }

    public function rename(Centre $centre, string $name, ?string $address, User $actor): Centre
    {
        $before = $centre->only(['name', 'address']);
        $centre->update(['name' => trim($name), 'address' => $address !== null && trim($address) !== '' ? trim($address) : null]);
        $this->audit->record('centres.changed', $centre, ['before' => $before, 'after' => $centre->only(['name', 'address'])], [], $actor);

        return $centre;
    }

    /**
     * Move unused seats of one programme from one centre to another. The seats keep their price and end date: the
     * moved seats become a pool at the new centre with the same end date as the seats they came from.
     */
    public function move(string $programmeCode, Centre $from, Centre $to, int $seats, User $actor): void
    {
        if ($from->id === $to->id) {
            throw ValidationException::withMessages(['to' => 'Choose a different centre.']);
        }
        $programme = Programme::query()->where('code', $programmeCode)->firstOrFail();
        $first = Centre::query()->orderBy('created_at')->value('id');

        DB::transaction(function () use ($programme, $from, $to, $seats, $actor, $first): void {
            $pools = LicencePool::query()->lockForUpdate()->where('programme_id', $programme->id)->where('status', LicencePool::ACTIVE)
                ->where(fn ($q) => $q->where('centre_id', $from->id)->when($from->id === $first, fn ($q) => $q->orWhereNull('centre_id')))
                ->orderByDesc('ends_on')->get();
            $free = $pools->sum(fn (LicencePool $p) => max(0, $p->seats - SeatUsage::used($p)));
            if ($seats < 1 || $seats > $free) {
                throw ValidationException::withMessages(['seats' => "{$from->name} has {$free} unused {$programme->title} seats to move."]);
            }
            $left = $seats;
            foreach ($pools as $pool) {
                $take = min($left, max(0, $pool->seats - SeatUsage::used($pool)));
                if ($take === 0) {
                    continue;
                }
                $pool->decrement('seats', $take);
                LicencePool::query()->create([
                    'package_id' => $pool->package_id, 'programme_id' => $pool->programme_id, 'centre_id' => $to->id, 'billing' => $pool->billing,
                    'term_months' => $pool->term_months, 'unit_price_cents' => $pool->unit_price_cents, 'seats' => $take,
                    'status' => LicencePool::ACTIVE, 'starts_on' => today(), 'ends_on' => $pool->ends_on,
                ]);
                $left -= $take;
                if ($left === 0) {
                    break;
                }
            }
            $this->audit->record('billing.seats_moved', $to, null, ['programme' => $programme->code, 'from' => $from->name, 'to' => $to->name, 'seats' => $seats], $actor);
        });
    }

    /** @return array<string, mixed> */
    public static function orderResult(PlanOrder $order, Invoice $invoice): array
    {
        return ['opened' => $order->status === PlanOrder::PAID, 'invoice' => ['id' => $invoice->id, 'number' => $invoice->number, 'total_cents' => $invoice->total_cents, 'due_date' => $invoice->due_date->toDateString()]];
    }
}
