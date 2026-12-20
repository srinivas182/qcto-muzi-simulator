<?php

declare(strict_types=1);

namespace App\Billing;

use App\Audit\AuditLogger;
use App\Models\BillingSetting;
use App\Models\Package;
use App\Models\Programme;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * CP-2: HQ's price list on one page: the centre plan (yearly, optional monthly), each programme's seat price bands,
 * the bundles, and whether providers may sign up themselves. A programme's new seat price is published as a new
 * package and the old one retired, so every past purchase keeps the price it was bought at.
 */
final class PriceList
{
    public function __construct(private readonly PackageCatalogue $catalogue, private readonly AuditLogger $audit) {}

    /** @return array<string, mixed> */
    public function present(): array
    {
        $s = BillingSetting::current();
        $programmes = Programme::query()->where('status', 'active')->whereHas('versions', fn ($q) => $q->where('status', 'published'))->orderBy('position')->orderBy('title')->get();

        return [
            'centre_year_cents' => $s->centre_year_cents, 'centre_month_cents' => $s->centre_month_cents,
            'bundles' => array_map(fn (string $kind) => ['kind' => $kind, 'label' => PlanPricing::BUNDLES[$kind], 'size' => (int) ($s->bundle_prices[$kind]['size'] ?? 0), 'cents' => (int) ($s->bundle_prices[$kind]['cents'] ?? 0)], array_keys(PlanPricing::BUNDLES)),
            'public_signup' => $s->public_signup, 'vat_rate' => $s->vatRate(), 'includes' => PlanPricing::INCLUDES,
            'trial_days' => $s->trial_days, 'trial_programmes' => $s->trial_programmes, 'signup_approval' => $s->signup_approval,
            'signup_validate_numbers' => $s->signup_validate_numbers,
            'programmes' => $programmes->map(function (Programme $p): array {
                $pkg = PlanPricing::seatPackage($p);

                return ['code' => $p->code, 'title' => $p->title, 'prefix' => $p->prefix, 'min_seats' => $pkg?->min_seats,
                    'prices' => $pkg?->prices->map(fn ($b) => ['from_seats' => $b->from_seats, 'unit_price_cents' => $b->unit_price_cents])->values()->all() ?? []];
            })->values()->all(),
        ];
    }

    /** @param array<string, mixed> $data */
    public function update(array $data, User $actor): void
    {
        $s = BillingSetting::current();
        $fields = array_intersect_key($data, array_flip(['centre_year_cents', 'centre_month_cents', 'public_signup', 'trial_days', 'trial_programmes', 'signup_approval', 'signup_validate_numbers']));
        if (isset($data['bundles']) && is_array($data['bundles'])) {
            $b = [];
            foreach ($data['bundles'] as $row) {
                if (isset(PlanPricing::BUNDLES[$row['kind'] ?? '']) && (int) ($row['size'] ?? 0) > 0 && (int) ($row['cents'] ?? 0) > 0) {
                    $b[(string) $row['kind']] = ['size' => (int) $row['size'], 'cents' => (int) $row['cents']];
                }
            }
            $fields['bundle_prices'] = $b;
        }
        $s->update($fields + ['updated_by' => $actor->id]);
        $this->audit->record('billing.price_list_changed', $s, null, ['fields' => array_keys($fields)], $actor);
    }

    /**
     * A programme's new seat price: a new package published, the old one retired.
     *
     * @param  list<array{from_seats: int, unit_price_cents: int}>  $bands
     */
    public function setSeatPrices(Programme $programme, int $minSeats, array $bands, User $actor): Package
    {
        usort($bands, fn ($a, $b) => $a['from_seats'] <=> $b['from_seats']);
        if ($bands === [] || $bands[0]['from_seats'] > $minSeats) {
            throw ValidationException::withMessages(['prices' => "Add a price that starts at {$minSeats} seat(s) or fewer."]);
        }

        return DB::transaction(function () use ($programme, $minSeats, $bands, $actor): Package {
            $old = PlanPricing::seatPackage($programme);
            $package = $old !== null ? $this->catalogue->duplicate($old, $actor) : $this->catalogue->create([
                'name' => "{$programme->title}: simulators and courses, 12 months", 'programme' => $programme->code,
                'description' => 'Everything a class needs for a full year: every course, simulator, quiz and assessment.',
                'includes_simulators' => true, 'includes_courses' => true, 'billing' => Package::TERM, 'term_months' => 12, 'min_seats' => $minSeats,
            ], $actor);
            $package = $this->catalogue->update($package, ['min_seats' => $minSeats], $actor);
            $this->catalogue->setPrices($package, $bands, $actor);
            $package = $this->catalogue->publish($package, $actor);
            if ($old !== null) {
                $this->catalogue->retire($old, $actor);
            }

            return $package;
        });
    }
}
