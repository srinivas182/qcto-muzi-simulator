<?php

declare(strict_types=1);

namespace App\Billing;

use App\Models\BillingSetting;
use App\Models\Centre;
use App\Models\LicencePool;
use App\Models\Package;
use App\Models\Programme;
use App\Models\Tenant;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * CP-2: one price for anything a provider buys, from HQ's price list.
 *
 * - A **centre plan** costs HQ's yearly price per centre. A centre added before the provider's renewal date pays only
 *   for the whole months left until it.
 * - **Seats** cost the programme's published seat price for 12 months, at the band for the provider's total seats on
 *   that programme across all its centres (existing plus new), pro-rated the same way.
 * - **Bundles** (SMS, WhatsApp, Home Affairs checks) are HQ's bundle prices, for the year.
 *
 * A cart is a list of items:
 * - ['type' => 'centre', 'ref' => 'new-1', 'name' => 'Soweto'];
 * - ['type' => 'seats', 'centre' => '<centre id or new ref>', 'programme' => 'technical-support', 'seats' => 30];
 * - ['type' => 'bundle', 'kind' => 'sms'].
 */
final class PlanPricing
{
    public const BUNDLES = ['sms' => 'SMS messages', 'whatsapp' => 'WhatsApp messages', 'home_affairs' => 'Home Affairs ID checks'];

    /** Whole months from today to the renewal date (a part month counts as a month); 12 for a first purchase. */
    public static function months(?Carbon $renewsOn, ?Carbon $today = null): int
    {
        $today ??= today();
        if ($renewsOn === null || $renewsOn->lte($today)) {
            return 12;
        }
        $months = (int) ceil(abs($today->diffInMonths($renewsOn)) - 0.0001);

        return max(1, min(12, $months));
    }

    /** The renewal date a purchase today runs to: the provider's, or a year from today for a first purchase. */
    public static function renewsOn(?Tenant $tenant, ?Carbon $today = null): Carbon
    {
        $today ??= today();
        $current = $tenant?->renews_on;

        return $current !== null && $current->gt($today) ? $current->copy() : $today->copy()->addYear();
    }

    /** The programme's seat price (its newest published package). */
    public static function seatPackage(Programme $programme): ?Package
    {
        return Package::query()->with('prices')->where('programme_id', $programme->id)->where('status', Package::PUBLISHED)->latest('published_at')->first();
    }

    /**
     * @param  list<array<string, mixed>>  $cart
     * @return array{lines: list<array{type: string, description: string, centre: string|null, programme: string|null, quantity: int, unit_cents: int, months: int, amount_cents: int, kind?: string, size?: int, year_cents?: int, package?: string}>, subtotal_cents: int, vat_rate: float, vat_cents: int, total_cents: int, months: int, renews_on: string, includes: list<string>}
     */
    public function quote(?Tenant $tenant, array $cart, ?Carbon $renewFrom = null): array
    {
        $settings = BillingSetting::current();
        // CP-5: a renewal is 12 months from the given date, and its seats are the whole count (nothing is "held").
        $renews = $renewFrom !== null ? $renewFrom->copy()->addYear() : self::renewsOn($tenant);
        $months = $renewFrom !== null ? 12 : self::months($tenant?->renews_on);
        $names = [];
        foreach ($cart as $item) {
            if (($item['type'] ?? null) === 'centre') {
                $names[(string) ($item['ref'] ?? '')] = trim((string) ($item['name'] ?? ''));
            }
        }
        $existingCentres = $tenant !== null ? Centre::query()->pluck('name', 'id')->all() : [];
        $centreName = function (string $ref) use ($names, $existingCentres): string {
            $name = $names[$ref] ?? $existingCentres[$ref] ?? null;
            if ($name === null || $name === '') {
                throw ValidationException::withMessages(['cart' => 'Each programme must be for one of your training centres.']);
            }

            return $name;
        };
        $prorate = fn (int $yearly) => (int) round($yearly * $months / 12);
        $lines = [];

        // Centre plans.
        foreach ($cart as $item) {
            if (($item['type'] ?? null) !== 'centre') {
                continue;
            }
            if ($settings->centre_year_cents === null) {
                throw ValidationException::withMessages(['cart' => 'HQ has not set the centre plan price yet.']);
            }
            $name = $centreName((string) ($item['ref'] ?? ''));
            $unit = $prorate($settings->centre_year_cents);
            $lines[] = ['type' => 'centre', 'description' => "Centre plan: {$name}, ".self::period($months, $renews), 'centre' => (string) $item['ref'], 'programme' => null,
                'quantity' => 1, 'unit_cents' => $unit, 'months' => $months, 'amount_cents' => $unit];
        }

        // Seats, at the band for the provider's total on each programme across its centres.
        $seatItems = array_values(array_filter($cart, fn ($i) => ($i['type'] ?? null) === 'seats' && (int) ($i['seats'] ?? 0) > 0));
        $byProgramme = [];
        foreach ($seatItems as $item) {
            $byProgramme[(string) $item['programme']][] = $item;
        }
        foreach ($byProgramme as $code => $items) {
            $programme = Programme::query()->where('code', $code)->where('status', 'active')->first()
                ?? throw ValidationException::withMessages(['cart' => "The programme {$code} is not on sale."]);
            $package = self::seatPackage($programme) ?? throw ValidationException::withMessages(['cart' => "{$programme->title} has no seat price yet."]);
            $held = $tenant !== null && $renewFrom === null ? (int) LicencePool::query()->where('programme_id', $programme->id)->whereIn('status', [LicencePool::ACTIVE, LicencePool::PENDING])->sum('seats') : 0;
            $total = $held + array_sum(array_map(fn ($i) => (int) $i['seats'], $items));
            if ($total < $package->min_seats) {
                throw ValidationException::withMessages(['cart' => "{$programme->title} starts at {$package->min_seats} seats across your centres."]);
            }
            $band = $package->prices->filter(fn ($p) => $p->from_seats <= $total)->sortByDesc('from_seats')->first() ?? $package->prices->sortBy('from_seats')->first();
            if ($band === null) {
                throw ValidationException::withMessages(['cart' => "{$programme->title} has no seat price yet."]);
            }
            $unit = $prorate($band->unit_price_cents);
            foreach ($items as $item) {
                $n = (int) $item['seats'];
                $lines[] = ['type' => 'seats', 'description' => "{$programme->title}: {$n} seats at ".$centreName((string) $item['centre']).', '.self::period($months, $renews),
                    'centre' => (string) $item['centre'], 'programme' => $code, 'quantity' => $n, 'unit_cents' => $unit, 'months' => $months, 'amount_cents' => $unit * $n,
                    'year_cents' => $band->unit_price_cents, 'package' => $package->id];
            }
        }

        // Bundles, for the year (not pro-rated: they are a quantity, not time).
        foreach ($cart as $item) {
            if (($item['type'] ?? null) !== 'bundle') {
                continue;
            }
            $kind = (string) ($item['kind'] ?? '');
            $b = $settings->bundle_prices[$kind] ?? null;
            if (! isset(self::BUNDLES[$kind]) || $b === null || $b['cents'] <= 0) {
                throw ValidationException::withMessages(['cart' => 'That bundle is not on sale.']);
            }
            $lines[] = ['type' => 'bundle', 'kind' => $kind, 'description' => number_format($b['size'], 0, '.', ' ').' '.self::BUNDLES[$kind], 'centre' => null, 'programme' => null,
                'quantity' => 1, 'unit_cents' => $b['cents'], 'months' => $months, 'amount_cents' => $b['cents'], 'size' => $b['size']];
        }

        if ($lines === []) {
            throw ValidationException::withMessages(['cart' => 'Choose a centre, a programme or seats.']);
        }
        $subtotal = array_sum(array_column($lines, 'amount_cents'));
        $rate = $settings->vatRate();
        $vat = PriceCalculator::vat($subtotal, $rate);

        return ['lines' => $lines, 'subtotal_cents' => $subtotal, 'vat_rate' => $rate, 'vat_cents' => $vat, 'total_cents' => $subtotal + $vat,
            'months' => $months, 'renews_on' => $renews->toDateString(), 'includes' => self::INCLUDES];
    }

    /** What a centre plan gives, shown before anyone pays. */
    public const INCLUDES = [
        'Website and online applications with ID checks',
        'Interviews, contracts and e-signing with location',
        'Attendance with selfie and location check-in',
        'Workplace logbook with mentor confirmation',
        'Assessment, moderation and the evidence chain',
        'SETA projects, monitoring reports and claim packs',
        'Exit by route: SoR, SoWE, EISA, exit verification',
        'Back office, staff accounts, reports and Ask',
    ];

    private static function period(int $months, Carbon $renews): string
    {
        return $months === 12 ? '12 months to '.$renews->format('j M Y') : "{$months} months to ".$renews->format('j M Y');
    }
}
