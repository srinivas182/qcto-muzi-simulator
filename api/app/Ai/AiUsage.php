<?php

declare(strict_types=1);

namespace App\Ai;

use App\Platform\PlatformSettings;
use Illuminate\Support\Facades\DB;

/**
 * U4-1: the AI's tokens per month (HQ's own key), what that costs in rand (an estimate from the prices in config), and
 * HQ's monthly AI budget, so "Generate missing" shows the cost and checks the budget before it starts.
 */
final class AiUsage
{
    public const SETTING_BUDGET = 'ai.monthly_budget_zar';

    /**
     * Tokens one item of a build uses, roughly (prompt with source excerpts, and the draft). U6-1: a simulator item reads
     * the outcome's class tasks once and makes up to three jobs with variants from them.
     */
    public const PER_ITEM = ['lesson' => [7000, 7000], 'simulator' => [24000, 26000], 'assessment' => [4000, 6500], 'repair' => [4000, 6000], 'quiz' => [4500, 5200], 'pool' => [12000, 13000]]; // 19 Dec 2026: 12 questions per test; 'repair' tops up a held test; 'quiz' is one call adding 12 bank questions; 'pool' is one more scenario for a topic

    public function __construct(private readonly PlatformSettings $settings) {}

    public static function record(string $model, int $in, int $out): void
    {
        $month = now()->format('Y-m');
        DB::table('ai_usage')->upsert([['month' => $month, 'model' => mb_substr($model, 0, 80), 'input_tokens' => max(0, $in), 'output_tokens' => max(0, $out), 'calls' => 1, 'created_at' => now(), 'updated_at' => now()]],
            ['month', 'model'], ['input_tokens' => DB::raw('ai_usage.input_tokens + excluded.input_tokens'), 'output_tokens' => DB::raw('ai_usage.output_tokens + excluded.output_tokens'), 'calls' => DB::raw('ai_usage.calls + 1'), 'updated_at' => now()]);
    }

    /** Rand for these tokens, rounded to the cent. */
    public static function zar(int $in, int $out): float
    {
        $usd = $in / 1e6 * (float) config('services.anthropic.price_in_usd_per_mtok') + $out / 1e6 * (float) config('services.anthropic.price_out_usd_per_mtok');

        return round($usd * (float) config('services.anthropic.usd_zar'), 2);
    }

    /** @return array{spent: float, budget: float|null, left: float|null, calls: int} this month */
    public function month(): array
    {
        $row = DB::table('ai_usage')->where('month', now()->format('Y-m'))->selectRaw('coalesce(sum(input_tokens),0) as i, coalesce(sum(output_tokens),0) as o, coalesce(sum(calls),0) as c')->first();
        $spent = self::zar((int) ($row->i ?? 0), (int) ($row->o ?? 0));
        $budget = $this->settings->get(self::SETTING_BUDGET);
        $b = $budget === null ? null : (float) $budget;

        return ['spent' => $spent, 'budget' => $b, 'left' => $b === null ? null : round(max(0, $b - $spent), 2), 'calls' => (int) ($row->c ?? 0)];
    }

    /**
     * The estimate for drafting these items.
     *
     * @param  array<string, int>  $counts  kind → items
     * @return array{items: int, zar: float}
     */
    public static function estimate(array $counts): array
    {
        $in = 0;
        $out = 0;
        foreach ($counts as $kind => $n) {
            [$i, $o] = self::PER_ITEM[$kind] ?? [0, 0];
            $in += $i * $n;
            $out += $o * $n;
        }

        return ['items' => array_sum($counts), 'zar' => self::zar($in, $out)];
    }
}
