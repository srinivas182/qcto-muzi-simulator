<?php

declare(strict_types=1);

namespace App\Programmes;

use App\Models\Activity;
use App\Models\Programme;
use App\Models\ProgrammeVersion;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * U4-1 (Srini, 15 Dec 2026): what is ready and what is missing, per programme and topic. A topic is ready when it has
 * a live lesson, a live simulator and enough quiz questions (5) for its topic quiz; partly ready when it has some.
 * HQ then generates what is missing in one click (with the cost and the budget shown first).
 */
final class Readiness
{
    public const QUIZ_MIN = 5;

    public function __construct(private readonly TenantContext $context) {}

    /** @return list<array<string, mixed>> */
    public function grid(): array
    {
        return $this->context->runAs(null, function (): array {
            $out = [];
            foreach (Programme::query()->orderBy('title')->get() as $p) {
                $version = $p->published()->first();
                if (! $version instanceof ProgrammeVersion) {
                    $out[] = ['code' => $p->code, 'title' => $p->title, 'version' => null, 'topics' => [], 'ready' => 0, 'partly' => 0, 'missing' => 0, 'percent' => 0];

                    continue;
                }
                $areas = DB::table('duty_areas')->where('programme_version_id', $version->id)->where('number', '>', 0)->orderBy('number')->get(['id', 'number', 'title']);
                $codes = DB::table('outcomes')->where('programme_version_id', $version->id)->get(['code', 'duty_area_id'])->groupBy('duty_area_id');
                $live = Activity::query()->where('programme_version_id', $version->id)->where('status', Activity::PUBLISHED)->get(['id', 'kind', 'content']);
                $links = DB::table('activity_outcomes')->whereIn('activity_id', $live->pluck('id'))->get(['activity_id', 'outcome_code'])->groupBy('outcome_code');
                $byId = $live->keyBy('id');
                $topics = [];
                foreach ($areas as $a) {
                    $ids = collect($codes[$a->id] ?? [])->flatMap(fn ($o) => collect($links[$o->code] ?? [])->pluck('activity_id'))->unique();
                    $mine = $ids->map(fn ($id) => $byId->get($id))->filter();
                    $lessons = $mine->where('kind', Activity::LESSON);
                    $questions = $lessons->sum(fn (Activity $l) => count(array_filter((array) ($l->content['blocks'] ?? []), fn ($b) => ($b['type'] ?? '') === 'check')));
                    $sims = $mine->where('kind', Activity::SCENARIO)->count();
                    $has = ['lesson' => $lessons->count() > 0, 'simulator' => $sims > 0, 'quiz' => $questions >= self::QUIZ_MIN];
                    $topics[] = ['number' => (int) $a->number, 'title' => (string) $a->title, 'lessons' => $lessons->count(), 'simulators' => $sims, 'questions' => $questions,
                        'status' => ! in_array(false, $has, true) ? 'ready' : (in_array(true, $has, true) ? 'partly' : 'missing')];
                }
                $count = fn (string $s) => count(array_filter($topics, fn (array $t) => $t['status'] === $s));
                $out[] = ['code' => $p->code, 'title' => $p->title, 'version' => $version->number, 'topics' => $topics,
                    'ready' => $count('ready'), 'partly' => $count('partly'), 'missing' => $count('missing'),
                    'percent' => $topics === [] ? 0 : (int) round(100 * $count('ready') / count($topics))];
            }

            return $out;
        }, platform: true);
    }
}
