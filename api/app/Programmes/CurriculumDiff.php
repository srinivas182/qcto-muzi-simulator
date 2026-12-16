<?php

declare(strict_types=1);

namespace App\Programmes;

use App\Models\Programme;
use App\Models\ProgrammeVersion;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * U4-3 (Srini, 15 Dec 2026): before a new curriculum replaces the published one, HQ sees what changes: topics new,
 * removed or kept; outcomes new, removed or reworded; and how much content each change touches (lessons and simulators
 * linked to removed outcomes keep their codes as sources and are linked again through the crosswalk).
 */
final class CurriculumDiff
{
    /**
     * @param  array<string, mixed>  $structure  a previewed curriculum (as CurriculumImport::apply takes it)
     * @return array<string, mixed>
     */
    public static function compare(Programme $programme, array $structure): array
    {
        $published = $programme->published()->first();
        $newAreas = [];
        foreach (array_values((array) ($structure['duty_areas'] ?? [])) as $i => $d) {
            $n = $i + 1;
            $newAreas[] = ['title' => (string) ($d['title'] ?? ''), 'outcomes' => array_map(
                fn (array $o, int $k) => ['code' => isset($o['code']) && is_string($o['code']) ? $o['code'] : CurriculumImport::code($programme, $n, $k + 1), 'statement' => (string) ($o['statement'] ?? '')],
                array_values((array) ($d['outcomes'] ?? [])), array_keys(array_values((array) ($d['outcomes'] ?? [])))
            )];
        }
        $oldAreas = [];
        $content = [];
        if ($published instanceof ProgrammeVersion) {
            $outcomes = DB::table('outcomes')->where('programme_version_id', $published->id)->orderBy('position')->get(['code', 'statement', 'duty_area_id'])->groupBy('duty_area_id');
            foreach (DB::table('duty_areas')->where('programme_version_id', $published->id)->orderBy('number')->get(['id', 'title']) as $a) {
                $oldAreas[] = ['title' => (string) $a->title, 'outcomes' => collect($outcomes[$a->id] ?? [])->map(fn ($o) => ['code' => (string) $o->code, 'statement' => (string) $o->statement])->all()];
            }
            $content = DB::table('activity_outcomes')->join('activities', 'activities.id', '=', 'activity_outcomes.activity_id')
                ->where('activities.programme_version_id', $published->id)->where('activities.status', '<>', 'retired')
                ->selectRaw('activity_outcomes.outcome_code as code, count(distinct activities.id) as n')->groupBy('activity_outcomes.outcome_code')->pluck('n', 'code')->map(fn ($n) => (int) $n)->all();
        }
        $key = fn (string $t) => Str::of($t)->lower()->replaceMatches('/[^a-z0-9]+/', ' ')->trim()->toString();
        $oldTitles = array_map(fn (array $a) => $key($a['title']), $oldAreas);
        $newTitles = array_map(fn (array $a) => $key($a['title']), $newAreas);
        $oldOut = collect($oldAreas)->flatMap(fn (array $a) => $a['outcomes'])->keyBy('code');
        $newOut = collect($newAreas)->flatMap(fn (array $a) => $a['outcomes'])->keyBy('code');
        $removed = $oldOut->diffKeys($newOut)->values();
        $changed = $newOut->filter(fn (array $o, string $c) => $oldOut->has($c) && $key($oldOut[$c]['statement']) !== $key($o['statement']))
            ->map(fn (array $o, string $c) => ['code' => $c, 'before' => $oldOut[$c]['statement'], 'after' => $o['statement']])->values();

        return [
            'published' => $published?->number,
            'topics' => [
                'new' => array_values(array_map(fn (array $a) => $a['title'], array_filter($newAreas, fn (array $a) => ! in_array($key($a['title']), $oldTitles, true)))),
                'removed' => array_values(array_map(fn (array $a) => $a['title'], array_filter($oldAreas, fn (array $a) => ! in_array($key($a['title']), $newTitles, true)))),
                'kept' => count(array_intersect($newTitles, $oldTitles)),
            ],
            'outcomes' => [
                'new' => $newOut->diffKeys($oldOut)->values()->all(),
                'removed' => $removed->map(fn (array $o) => $o + ['content' => $content[$o['code']] ?? 0])->all(),
                'changed' => $changed->all(),
                'kept' => $newOut->count() - $newOut->diffKeys($oldOut)->count() - $changed->count(),
            ],
            'content_to_relink' => (int) $removed->sum(fn (array $o) => $content[$o['code']] ?? 0),
        ];
    }
}
