<?php

declare(strict_types=1);

namespace App\Assessment;

use App\Ai\Claude;
use App\Audit\AuditLogger;
use App\Models\Activity;
use App\Models\AssessmentTask;
use App\Models\Programme;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * C6e, the final practical assessment (13 Dec 2026). It is drawn from the programme's skill families:
 *  - one practical simulator task per family: the toughest live real job in that family (learners get different
 *    variants of it), judged by an assessor from the learner's real-job run, as any practical simulator task;
 *  - one workplace observation: a checklist of 8 to 12 things the assessor must see, drafted by the AI from the
 *    curriculum outcomes (only programme content is sent).
 * In a pilot programme the tasks are published at once (nothing is marked as reviewed); otherwise they stay drafts for
 * HQ. Running it again only adds what is missing: families that already have a practical task, and the observation.
 */
final class FinalPractical
{
    private const RANK = ['expert' => 4, 'tough' => 3, 'medium' => 2, 'easy' => 1]; // U2-1: L4 expert

    public const OBSERVATION_TITLE = 'Final practical: workplace observation';

    public function __construct(
        private readonly AssessmentPlans $plans,
        private readonly Claude $ai,
        private readonly AuditLogger $audit,
    ) {}

    /** @return array{tasks: int, families: list<string>, observation: bool} what was added */
    public function build(Programme $programme, User $actor): array
    {
        $version = $programme->published()->first() ?? throw ValidationException::withMessages(['final' => 'Publish a version of the programme first.']);
        $sims = Activity::query()->where('programme_version_id', $version->id)->where('kind', Activity::SCENARIO)->where('status', Activity::PUBLISHED)->orderBy('position')->get();
        if ($sims->isEmpty()) {
            throw ValidationException::withMessages(['final' => 'Put simulators live first: the final practical is drawn from them.']);
        }
        $tasks = AssessmentTask::query()->where('programme_version_id', $version->id)->where('component', 'practical')->get();
        $family = fn (Activity $a): string => (string) ($a->family ?: $programme->family ?: $programme->title);
        $covered = $sims->whereIn('id', $tasks->where('kind', 'simulator')->pluck('activity_id')->filter()->all())->map($family)->unique();
        $outcomes = DB::table('activity_outcomes')->whereIn('activity_id', $sims->pluck('id')->all())->get()->groupBy('activity_id');

        $added = [];
        foreach ($sims->groupBy($family) as $name => $group) {
            if ($covered->contains($name)) {
                continue;
            }
            /** @var Collection<int, Activity> $group */
            $best = $group->sortByDesc(fn (Activity $a) => [self::RANK[$a->level()], $a->position])->first();
            $codes = collect($outcomes->get($best->id, []))->pluck('outcome_code')->unique()->values()->all();
            if ($codes === []) {
                continue; // a simulator linked to no outcome of this curriculum cannot evidence it
            }
            $task = $this->plans->create($version, ['title' => mb_substr("Final practical: {$name} ({$best->title})", 0, 190), 'component' => 'practical', 'kind' => 'simulator', 'activity_id' => $best->id], $codes, $actor);
            $this->publishInPilot($programme, $task, $actor);
            $added[] = (string) $name;
        }

        $observation = false;
        if (! $tasks->where('kind', 'observation')->contains('title', self::OBSERVATION_TITLE)) {
            $all = DB::table('outcomes')->where('programme_version_id', $version->id)->orderBy('position')->get(['code', 'statement']);
            $items = $this->checklist($programme, $all);
            $task = $this->plans->create($version, ['title' => self::OBSERVATION_TITLE, 'component' => 'practical', 'kind' => 'observation'], $items['outcomes'], $actor);
            $task = $this->plans->save($task, ['settings' => ['items' => $items['items']]], $actor);
            $this->publishInPilot($programme, $task, $actor);
            $observation = true;
        }
        $this->audit->record('assessment_tasks.final_practical', $programme, null, ['families' => $added, 'observation' => $observation], $actor);

        return ['tasks' => count($added) + ($observation ? 1 : 0), 'families' => $added, 'observation' => $observation];
    }

    /**
     * @param  Collection<int, \stdClass>  $outcomes
     * @return array{items: list<string>, outcomes: list<string>}
     */
    private function checklist(Programme $programme, Collection $outcomes): array
    {
        try {
            $data = $this->ai->json(
                'You write workplace observation checklists for South African QCTO occupational qualifications. Each item is one thing an assessor can SEE the '
                .'learner do at a real workplace, in plain words, starting with a verb. Safety and customer care come first. Never invent laws or standards.',
                "Programme: {$programme->title}\nOutcomes:\n".$outcomes->map(fn ($o) => "- {$o->code}: {$o->statement}")->implode("\n")
                ."\n\nReturn {\"items\": [\"...\"], \"outcomes\": [\"code\", ...]}: 8 to 12 observable items for the final practical, and the outcome codes they evidence.",
                2000,
            );
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['final' => $e->getMessage()]);
        }
        $items = array_values(array_filter(array_map(fn ($x) => mb_substr(trim((string) $x), 0, 200), (array) ($data['items'] ?? [])), fn ($x) => $x !== ''));
        $known = $outcomes->pluck('code');
        $codes = $known->intersect(array_map('strval', (array) ($data['outcomes'] ?? [])))->values()->all();
        if ($items === []) {
            throw ValidationException::withMessages(['final' => 'The AI did not write the observation checklist. Try again.']);
        }

        return ['items' => array_slice($items, 0, 12), 'outcomes' => $codes === [] ? $known->all() : $codes];
    }

    private function publishInPilot(Programme $programme, AssessmentTask $task, User $actor): void
    {
        if ($programme->pilot_live) {
            $this->plans->publish($task->refresh(), $actor);
        }
    }
}
