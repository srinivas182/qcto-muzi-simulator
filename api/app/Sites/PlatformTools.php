<?php

declare(strict_types=1);

namespace App\Sites;

use App\Billing\PlanPricing;
use App\Models\BillingSetting;
use App\Models\Programme;
use Illuminate\Validation\ValidationException;

/**
 * LP-1b: the platform website's tools a visitor uses before talking to anyone. Plain forms (GET), worked out on the
 * server, nothing saved:
 * - the site-visit self-check (ten yes/no questions, a score and what to fix);
 * - "your own numbers" (the admin time the visitor tells us about, added up; we never claim a saving);
 * - "see my price" (programmes and seats priced from HQ's real price list, as at sign-up).
 */
final class PlatformTools
{
    /** The self-check: each question, and what to fix when the answer is no (good practice, whatever system is used). */
    public const CHECK = [
        'register' => ['Can you show who was present at every class, and how you know?', 'Keep a register for every session that shows how each mark was made (by the learner, or by the facilitator with a reason), and file it with the class.'],
        'evidence' => ['Is every learner’s evidence in one place, by module?', 'File evidence per learner and per module, so a verifier can follow one learner from start to finish.'],
        'logbooks' => ['Are all workplace logbooks signed by mentors?', 'Ask mentors to sign every week rather than at the end, and follow up unsigned logbooks every Friday.'],
        'ids' => ['Do your learners’ details match their ID documents?', 'Check names and ID numbers against a certified copy before registration, and note the date of the copy.'],
        'eisa' => ['Do you know which learners are ready for the external assessment (EISA)?', 'Keep a readiness list per learner: knowledge modules, practical skills, workplace hours and sign-offs.'],
        'signoffs' => ['Is every assessor and moderator sign-off named and dated?', 'Make sure each sign-off shows who signed and when, and that moderation comes after assessment.'],
        'contracts' => ['Can you produce every learner’s signed agreement within minutes?', 'Keep signed learner and employer agreements with the learner’s record, not in email.'],
        'registrations' => ['Are your accreditation and your facilitators’, assessors’ and moderators’ registrations current?', 'List every expiry date and start renewals at least 90 days before.'],
        'consent' => ['Is consent recorded for every learner’s personal information (POPIA)?', 'Record consent at application, and limit who can open ID copies and bank details.'],
        'curriculum' => ['Does your delivery follow the curriculum’s modules and practical skills?', 'Map each lesson and practical task to the module it covers in the QCTO curriculum.'],
    ];

    /** Working weeks a year used for "your own numbers" (shown to the visitor). */
    public const WEEKS = 46;

    /**
     * @param  array<string, mixed>  $query
     * @return array{answered: int, score: int, gaps: list<array{q: string, fix: string}>, answers: array<string, string>}|null
     */
    public function check(array $query): ?array
    {
        $answers = [];
        foreach (array_keys(self::CHECK) as $key) {
            $a = $query[$key] ?? null;
            if ($a === 'yes' || $a === 'no') {
                $answers[$key] = $a;
            }
        }
        if ($answers === []) {
            return null;
        }
        $gaps = [];
        foreach (self::CHECK as $key => [$q, $fix]) {
            if (($answers[$key] ?? 'no') === 'no') {
                $gaps[] = ['q' => $q, 'fix' => $fix];
            }
        }

        return ['answered' => count($answers), 'score' => count(array_filter($answers, fn ($a) => $a === 'yes')), 'gaps' => $gaps, 'answers' => $answers];
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array{learners: int, centres: int, hours: int, year: int, per_learner: float, weeks: float}|null
     */
    public function numbers(array $query): ?array
    {
        $learners = self::int($query['learners'] ?? null, 1, 100_000);
        $centres = self::int($query['centres'] ?? null, 1, 500);
        $hours = self::int($query['hours'] ?? null, 1, 2_000);
        if ($learners === null || $centres === null || $hours === null) {
            return null;
        }
        $year = $hours * self::WEEKS;

        return ['learners' => $learners, 'centres' => $centres, 'hours' => $hours, 'year' => $year,
            'per_learner' => round($year / $learners, 1), 'weeks' => round($year / 40, 1)];
    }

    /**
     * The programmes on sale, with their seat price bands (from HQ's price list).
     *
     * @return list<array{code: string, title: string, min: int, from_cents: int}>
     */
    public function priced(): array
    {
        $out = [];
        foreach (Programme::query()->where('status', 'active')->orderBy('title')->get() as $p) {
            $package = PlanPricing::seatPackage($p);
            $low = $package?->prices->sortBy('unit_price_cents')->first();
            if ($package !== null && $low !== null) {
                $out[] = ['code' => $p->code, 'title' => $p->title, 'min' => max(1, $package->min_seats), 'from_cents' => $low->unit_price_cents];
            }
        }

        return $out;
    }

    /**
     * A price for programmes and seats at a number of new centres, from HQ's price list (the sign-up quote).
     *
     * @param  array<string, mixed>  $query
     * @return array{centres: int, seats: array<string, int>, quote: array<string, mixed>|null, error: string|null}|null
     */
    public function price(array $query): ?array
    {
        $raw = is_array($query['seats'] ?? null) ? $query['seats'] : [];
        $seats = [];
        foreach ($raw as $code => $n) {
            $n = self::int($n, 1, 10_000);
            if (is_string($code) && preg_match('/^[a-z0-9-]{2,40}$/', $code) === 1 && $n !== null) {
                $seats[$code] = $n;
            }
        }
        $centres = self::int($query['centres'] ?? null, 1, 50);
        if ($centres === null && $seats === []) {
            return null;
        }
        $centres ??= 1;
        $cart = [];
        for ($i = 1; $i <= $centres; $i++) {
            $cart[] = ['type' => 'centre', 'ref' => "new-{$i}", 'name' => $centres === 1 ? 'Your centre' : "Centre {$i}"];
        }
        foreach ($seats as $code => $n) {
            $cart[] = ['type' => 'seats', 'centre' => 'new-1', 'programme' => $code, 'seats' => $n];
        }
        try {
            $quote = app(PlanPricing::class)->quote(null, $cart);
        } catch (ValidationException $e) {
            return ['centres' => $centres, 'seats' => $seats, 'quote' => null, 'error' => (string) collect($e->errors())->flatten()->first()];
        }

        return ['centres' => $centres, 'seats' => $seats, 'quote' => $quote, 'error' => null];
    }

    /** Whether HQ has set the centre plan price (the calculator is shown only when prices are published). */
    public function pricesPublished(): bool
    {
        return BillingSetting::current()->centre_year_cents !== null && $this->priced() !== [];
    }

    public static function rand(int $cents): string
    {
        return 'R '.number_format($cents / 100, 2, '.', ' ');
    }

    private static function int(mixed $v, int $min, int $max): ?int
    {
        if (! is_scalar($v) || ! preg_match('/^\d{1,7}$/', trim((string) $v))) {
            return null;
        }
        $n = (int) trim((string) $v);

        return $n >= $min && $n <= $max ? $n : null;
    }
}
