<?php

declare(strict_types=1);

namespace App\Reports;

use App\Learning\ScenarioContent;
use App\Models\Activity;
use App\Models\Attempt;
use Illuminate\Support\Collection;

/**
 * Where learners go wrong (Sprint 9): for each simulator step, how many runs reached it and how many got it wrong
 * at least once, and the wrong answer chosen most. Used for a class (what to practise together) and across all
 * providers for HQ and the SMEs (what to improve in the content). Counts only: no learner is named.
 */
final class HardestSteps
{
    /**
     * @param  Collection<string, Activity>  $activities  scenarios, keyed by id
     * @param  iterable<Attempt>  $attempts  finished runs
     * @return list<array{activity_id: string, code: string, title: string, step: string, prompt: string, outcome: string|null, reached: int, wrong: int, rate: int, common_wrong: string|null}>
     */
    public static function of(Collection $activities, iterable $attempts, int $limit = 5, int $minReached = 3): array
    {
        $count = []; // activity|step => [reached, wrong, wrong answers]
        foreach ($attempts as $a) {
            $act = $activities->get($a->activity_id);
            $per = (array) ($a->result['steps'] ?? []);
            if ($act === null || $per === []) {
                continue;
            }
            $steps = collect((array) ($act->content['steps'] ?? []))->keyBy('id');
            foreach ($per as $id => $r) {
                $k = $a->activity_id.'|'.$id;
                $count[$k] ??= [0, 0, []];
                $count[$k][0]++;
                if (($r['mistakes'] ?? 0) > 0) {
                    $count[$k][1]++;
                }
            }
            // The wrong answers themselves, from the moves.
            foreach ((array) ($a->result['events'] ?? []) as $e) {
                $st = is_array($e) ? $steps->get($e['step'] ?? '') : null;
                if (! is_array($st) || in_array($e['action'] ?? '', ['hint', 'coach'], true) || ScenarioContent::isRight($st, (string) ($e['action'] ?? ''), (string) ($e['value'] ?? ''))) {
                    continue;
                }
                $label = self::label($st, (string) ($e['value'] ?? ''));
                $k = $a->activity_id.'|'.$st['id'];
                if (isset($count[$k])) {
                    $count[$k][2][$label] = ($count[$k][2][$label] ?? 0) + 1;
                }
            }
        }
        $out = [];
        foreach ($count as $k => [$reached, $wrong, $answers]) {
            if ($reached < $minReached || $wrong === 0) {
                continue;
            }
            [$aid, $sid] = explode('|', $k, 2);
            $act = $activities->get($aid);
            $st = collect((array) ($act->content['steps'] ?? []))->firstWhere('id', $sid);
            arsort($answers);
            $out[] = ['activity_id' => $aid, 'code' => (string) $act->code, 'title' => (string) $act->title, 'step' => $sid, 'prompt' => (string) ($st['prompt'] ?? ''),
                'outcome' => $st['outcome'] ?? null, 'reached' => $reached, 'wrong' => $wrong, 'rate' => (int) round(100 * $wrong / $reached),
                'common_wrong' => $answers === [] ? null : (string) array_key_first($answers)];
        }
        usort($out, fn ($x, $y) => [$y['rate'], $y['wrong']] <=> [$x['rate'], $x['wrong']]);

        return array_slice($out, 0, $limit);
    }

    /**
     * A wrong move in words: the option chosen, or the object touched.
     *
     * @param  array<string, mixed>  $step
     */
    private static function label(array $step, string $value): string
    {
        if (($step['type'] ?? '') === 'choose') {
            return (string) (((array) ($step['options'] ?? []))[(int) $value] ?? $value);
        }
        if (($step['type'] ?? '') === 'type') {
            return mb_substr((string) substr($value, strpos($value, '=') !== false ? (int) strpos($value, '=') + 1 : 0), 0, 60);
        }

        return ucfirst(str_replace(['-', '_', '>'], [' ', ' ', ' → '], $value));
    }
}
