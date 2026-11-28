<?php

declare(strict_types=1);

namespace App\Assessment;

use App\Models\AssessmentDecision;
use App\Models\AssessmentTask;
use App\Models\Enrolment;
use App\Models\LogbookEntry;
use App\Models\Moderation;
use App\Models\TestSitting;
use App\Qcto\QctoDetails;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Where a learner stands for the Statement of Results and the EISA (Sprint 5.5): every required task of the
 * three QCTO components (knowledge, practical, workplace), and what still blocks.
 *
 * A task counts as done when it is competent and not waiting for moderation or an appeal. The Statement of
 * Results can be issued when every component is done; the learner is ready for the EISA once it is issued and
 * their QCTO details are complete.
 *
 * Sprint 5.6: a whole cohort is worked out from six queries in total, not a set per learner.
 */
final class Readiness
{
    public const COMPONENTS = ['knowledge', 'practical', 'workplace'];

    /** @return array<string, mixed> */
    public static function of(Enrolment $e): array
    {
        return self::many(collect([$e->loadMissing('learner')]))[0];
    }

    /**
     * @param  Collection<int, Enrolment>  $enrolments  with their learner loaded
     * @return list<array<string, mixed>>
     */
    public static function many(Collection $enrolments): array
    {
        if ($enrolments->isEmpty()) {
            return [];
        }
        $ids = $enrolments->pluck('id')->all();
        $tasks = AssessmentTask::query()->whereIn('programme_version_id', $enrolments->pluck('programme_version_id')->unique()->values()->all())
            ->where('status', 'published')->orderBy('position')->get()->groupBy('programme_version_id');
        $sittings = TestSitting::query()->whereIn('enrolment_id', $ids)->where('status', 'marked')->get(['id', 'enrolment_id', 'assessment_task_id', 'result', 'marked_at', 'submitted_at'])->groupBy('enrolment_id');
        $decisions = AssessmentDecision::query()->whereIn('enrolment_id', $ids)->get(['id', 'enrolment_id', 'assessment_task_id', 'result', 'created_at'])->groupBy('enrolment_id');
        $open = Moderation::query()->whereIn('enrolment_id', $ids)->where('status', 'open')->get(['enrolment_id', 'subject_type', 'subject_id'])->groupBy('enrolment_id');
        $days = LogbookEntry::query()->whereIn('enrolment_id', $ids)->get(['enrolment_id', 'status'])->groupBy('enrolment_id');

        return $enrolments->map(function (Enrolment $e) use ($tasks, $sittings, $decisions, $open, $days): array {
            /** @var Collection<array-key, Collection<array-key, TestSitting>> $mySittings */
            $mySittings = $sittings->get($e->id, collect())->groupBy('assessment_task_id');
            /** @var Collection<array-key, Collection<array-key, AssessmentDecision>> $myDecisions */
            $myDecisions = $decisions->get($e->id, collect())->groupBy('assessment_task_id');

            return self::build($e, $tasks->get($e->programme_version_id, collect()), $mySittings, $myDecisions,
                $open->get($e->id, collect())->map(fn (Moderation $m) => $m->subject_type.'|'.$m->subject_id)->flip(), $days->get($e->id, collect()));
        })->values()->all();
    }

    /**
     * @param  Collection<int, AssessmentTask>  $tasks
     * @param  Collection<array-key, Collection<array-key, TestSitting>>  $sittings
     * @param  Collection<array-key, Collection<array-key, AssessmentDecision>>  $decisions
     * @param  Collection<array-key, int>  $open
     * @param  Collection<int, LogbookEntry>  $days
     * @return array<string, mixed>
     */
    private static function build(Enrolment $e, Collection $tasks, Collection $sittings, Collection $decisions, Collection $open, Collection $days): array
    {
        $confirmed = $days->where('status', 'confirmed')->count();
        $rows = $tasks->map(function (AssessmentTask $t) use ($sittings, $decisions, $open, $confirmed, $days): array {
            $min = $t->kind === 'logbook' ? (isset($t->settings['min_days']) ? (int) $t->settings['min_days'] : null) : null;
            [$status, $date] = match ($t->kind) {
                'test' => self::fromJudgements($sittings->get($t->id, collect()), 'sitting', $open, fn (TestSitting $s) => $s->marked_at ?? $s->submitted_at),
                'simulator', 'observation' => self::fromJudgements($decisions->get($t->id, collect()), 'decision', $open, fn (AssessmentDecision $d) => $d->created_at),
                default => [$confirmed >= max(1, (int) ($min ?? 1)) ? 'competent' : ($days->isNotEmpty() ? 'in_progress' : 'pending'), null],
            };

            return ['id' => $t->id, 'code' => $t->code, 'title' => $t->title, 'component' => $t->component, 'kind' => $t->kind, 'required' => $t->required,
                'status' => $status, 'date' => $date?->toDateString(), 'detail' => $t->kind === 'logbook' ? ['confirmed_days' => $confirmed, 'min_days' => $min] : null];
        });

        $components = [];
        foreach (self::COMPONENTS as $c) {
            $mine = $rows->where('component', $c)->where('required', true);
            $done = $mine->isNotEmpty() && $mine->every(fn ($r) => $r['status'] === 'competent');
            $components[$c] = ['done' => $done, 'tasks' => $mine->count(), 'competent' => $mine->where('status', 'competent')->count(), 'date' => $done ? $mine->max('date') : null];
        }
        $missing = QctoDetails::missing($e->learner);
        $all = collect($components)->every(fn ($c) => $c['done']);
        $blockers = array_values(array_filter([
            ...array_map(fn ($c) => $components[$c]['done'] ? null : "component:{$c}", self::COMPONENTS),
            $open->isNotEmpty() ? 'moderation' : null,
            $missing !== [] ? 'qcto_details' : null,
        ]));

        return [
            'enrolment_id' => $e->id, 'learner' => $e->learner->fullName(), 'tasks' => $rows->values()->all(), 'components' => $components,
            'qcto_missing' => $missing, 'open_moderation' => $open->count(), 'blockers' => $blockers,
            'sor_ready' => $all && $open->isEmpty(), 'sor' => $e->sor_number === null ? null : ['number' => $e->sor_number, 'issued_on' => $e->sor_issued_on?->toDateString()],
            'eisa_ready' => $e->sor_number !== null && $missing === [],
        ];
    }

    /**
     * @template T of AssessmentDecision|TestSitting
     *
     * @param  Collection<array-key, T>  $judgements
     * @param  Collection<array-key, int>  $open
     * @param  callable(T): ?Carbon  $when
     * @return array{0: string, 1: ?Carbon}
     */
    private static function fromJudgements(Collection $judgements, string $type, Collection $open, callable $when): array
    {
        $competent = $judgements->first(fn ($j) => $j->result === 'competent');
        if ($competent !== null) {
            return [$open->has($type.'|'.$competent->id) ? 'moderation' : 'competent', $when($competent)];
        }

        return [$judgements->isEmpty() ? 'pending' : 'not_yet', null];
    }
}
