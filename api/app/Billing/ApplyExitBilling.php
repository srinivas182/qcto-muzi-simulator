<?php

declare(strict_types=1);

namespace App\Billing;

use App\Models\BillingSetting;
use App\Models\Centre;
use App\Models\Cohort;
use App\Models\Enrolment;
use App\Models\Invoice;
use App\Models\Tenant;
use App\Models\UsageEvent;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * U7-6: the monthly apply-to-exit invoice, for the month just ended. It has these lines:
 * - a fixed fee per training centre that had at least one active learner in a project class that month (a centre's
 *   billing starts with its first active learner);
 * - a fee per active learner in project classes;
 * - the metered add-ons (Home Affairs checks, SMS and WhatsApp messages).
 * Only lines HQ has priced appear. Run inside the provider's tenant context; one invoice per month.
 */
final class ApplyExitBilling
{
    public const KIND = 'apply_exit';

    public function __construct(private readonly Invoicer $invoicer) {}

    /**
     * What the month costs, line by line (also shown to the provider before the invoice).
     *
     * @return list<array{description: string, quantity: int, unit_cents: int, amount_cents: int}>
     */
    public function lines(Carbon $month): array
    {
        $s = BillingSetting::current();
        $from = $month->copy()->startOfMonth();
        $to = $month->copy()->endOfMonth();
        $active = $this->activeLearners($from, $to);
        $label = $from->format('F Y');
        $lines = [];
        if ($s->a2e_centre_cents !== null) {
            $centres = Centre::query()->whereIn('id', $active->pluck('centre_id')->unique())->orderBy('name')->get(['id', 'name']);
            foreach ($centres as $c) {
                $lines[] = ['description' => "Apply to exit: {$c->name} training centre, {$label}", 'quantity' => 1, 'unit_cents' => $s->a2e_centre_cents, 'amount_cents' => $s->a2e_centre_cents];
            }
        }
        if ($s->a2e_learner_cents !== null && $active->isNotEmpty()) {
            $n = $active->count();
            $lines[] = ['description' => "Apply to exit: active learners, {$label}", 'quantity' => $n, 'unit_cents' => $s->a2e_learner_cents, 'amount_cents' => $n * $s->a2e_learner_cents];
        }
        $usage = UsageEvent::query()->whereBetween('occurred_on', [$from->toDateString(), $to->toDateString()])->get(['kind'])->countBy('kind');
        foreach (['home_affairs' => ['Home Affairs ID checks', $s->addon_home_affairs_cents], 'sms' => ['SMS messages', $s->addon_sms_cents], 'whatsapp' => ['WhatsApp messages', $s->addon_whatsapp_cents]] as $kind => [$name, $price]) {
            $n = (int) ($usage[$kind] ?? 0);
            if ($price !== null && $n > 0) {
                $lines[] = ['description' => "{$name}, {$label}", 'quantity' => $n, 'unit_cents' => $price, 'amount_cents' => $n * $price];
            }
        }

        return $lines;
    }

    /** Invoice the month just ended, once. Returns whether an invoice was issued. */
    public function invoice(Tenant $tenant, Carbon $today): bool
    {
        if (($tenant->settings['apply_exit'] ?? false) !== true) {
            return false;
        }
        $month = $today->copy()->startOfMonth()->subMonth();
        if (Invoice::query()->where('kind', self::KIND)->where('period_start', $month->toDateString())->exists()) {
            return false;
        }
        $lines = $this->lines($month);
        if ($lines === []) {
            return false;
        }
        $this->invoicer->issue($tenant, self::KIND, $lines, null, null, [$month, $month->copy()->endOfMonth()->startOfDay()]);

        return true;
    }

    /**
     * Learners in project classes active at any time in the month (started on or before its end; not ended before
     * it began), with their centre.
     *
     * @return Collection<int, Enrolment>
     */
    private function activeLearners(Carbon $from, Carbon $to): Collection
    {
        $cohorts = Cohort::query()->whereNotNull('project_id')->pluck('centre_id', 'id');

        return Enrolment::query()->whereIn('cohort_id', $cohorts->keys())
            ->whereNotIn('status', [Enrolment::NO_SHOW])
            ->where(fn ($q) => $q->whereNotNull('started_at')->where('started_at', '<=', $to->copy()->endOfDay())->orWhere(fn ($w) => $w->whereNull('started_at')->where('seat_taken_at', '<=', $to->copy()->endOfDay())))
            ->where(fn ($q) => $q->whereNull('ended_at')->orWhere('ended_at', '>=', $from->copy()->startOfDay()))
            ->get(['id', 'cohort_id'])
            ->each(fn (Enrolment $e) => $e->setAttribute('centre_id', $cohorts[$e->cohort_id]));
    }
}
