<?php

declare(strict_types=1);

namespace App\Programmes;

use App\Models\Activity;
use App\Models\Programme;
use App\Models\ProgrammeVersion;
use Illuminate\Support\Facades\DB;

/**
 * P3-2 (14 Dec 2026): what teaches each outcome, counted from the content itself: its lessons (published or in
 * draft), its questions (each check names its outcome, or counts for all the lesson's outcomes) and its
 * simulators. An outcome is "taught" with a lesson, and "practised" with at least BANK_TARGET questions, so HQ sees
 * which knowledge topics still need a lesson or more questions before mastery quizzes (P5) can use them.
 */
final class TeachingCoverage
{
    public const BANK_TARGET = 10;

    /** @return array<string, mixed> */
    public function forProgramme(Programme $programme): array
    {
        $version = $programme->published()->first() ?? $programme->versions()->first();
        if (! $version instanceof ProgrammeVersion) {
            return ['version' => null, 'target' => self::BANK_TARGET, 'summary' => ['outcomes' => 0, 'lessons' => 0, 'banked' => 0, 'simulators' => 0], 'outcomes' => []];
        }
        $outcomes = DB::table('outcomes')->join('duty_areas', 'duty_areas.id', '=', 'outcomes.duty_area_id')->where('outcomes.programme_version_id', $version->id)
            ->orderBy('duty_areas.number')->orderBy('outcomes.position')->get(['outcomes.code', 'outcomes.plain_words', 'outcomes.statement', 'duty_areas.number', 'duty_areas.title as area']);
        $activities = Activity::query()->where('programme_version_id', $version->id)->get(['id', 'kind', 'code', 'title', 'status', 'content', 'draft']);
        $links = DB::table('activity_outcomes')->whereIn('activity_id', $activities->pluck('id'))->get(['activity_id', 'outcome_code'])->groupBy('activity_id');
        $rows = [];
        foreach ($outcomes as $o) {
            $rows[$o->code] = ['code' => $o->code, 'unit' => (int) $o->number, 'area' => $o->area, 'title' => $o->plain_words ?: mb_substr((string) $o->statement, 0, 160),
                'lessons' => [], 'questions' => 0, 'simulators' => 0];
        }
        foreach ($activities as $a) {
            $codes = array_values(array_filter($links->get($a->id, collect())->pluck('outcome_code')->all(), fn ($c) => isset($rows[$c])));
            if ($a->kind === Activity::SCENARIO) {
                foreach ($codes as $c) {
                    $rows[$c]['simulators']++;
                }

                continue;
            }
            foreach ($codes as $c) {
                $rows[$c]['lessons'][] = ['id' => $a->id, 'code' => $a->code, 'title' => $a->title, 'status' => $a->status];
            }
            // The newest text of the lesson: its draft if one is open, else what is published.
            $blocks = (array) (($a->draft['blocks'] ?? null) ?? ($a->content['blocks'] ?? []));
            foreach ($blocks as $b) {
                if (! is_array($b) || ($b['type'] ?? '') !== 'check') {
                    continue;
                }
                $for = isset($b['outcome']) && isset($rows[$b['outcome']]) ? [$b['outcome']] : $codes;
                foreach ($for as $c) {
                    $rows[$c]['questions']++;
                }
            }
        }
        $rows = array_values($rows);

        return [
            'version' => $version->number,
            'target' => self::BANK_TARGET,
            'summary' => [
                'outcomes' => count($rows),
                'lessons' => count(array_filter($rows, fn ($r) => $r['lessons'] !== [])),
                'banked' => count(array_filter($rows, fn ($r) => $r['questions'] >= self::BANK_TARGET)),
                'simulators' => count(array_filter($rows, fn ($r) => $r['simulators'] > 0)),
            ],
            'outcomes' => $rows,
        ];
    }
}
