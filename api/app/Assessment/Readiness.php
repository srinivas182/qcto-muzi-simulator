<?php

declare(strict_types=1);

namespace App\Assessment;

use App\Models\AssessmentDecision;
use App\Models\AssessmentTask;
use App\Models\Enrolment;
use App\Models\Moderation;
use App\Models\TestSitting;
use App\Qcto\QctoDetails;
use App\Workplace\Logbook;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Where a learner stands for the Statement of Results and the EISA (Sprint 5.5): every required task of the
 * three QCTO components (knowledge, practical, workplace), and what still blocks.
 *
 * A task counts as done when it is competent and not waiting for moderation or an appeal. The Statement of
 * Results can be issued when every component is done; the learner is ready for the EISA once it is issued and
 * their QCTO details are complete.
 */
final class Readiness
{
    public const COMPONENTS = ['knowledge', 'practical', 'workplace'];

    /** @return array<string, mixed> */
    public static function of(Enrolment $e): array
    {
        $tasks = AssessmentTask::query()->where('programme_version_id', $e->programme_version_id)->where('status', 'published')->orderBy('position')->get();
        $sittings = TestSitting::query()->where('enrolment_id', $e->id)->where('status', 'marked')->get()->groupBy('assessment_task_id');
        $decisions = AssessmentDecision::query()->where('enrolment_id', $e->id)->get()->groupBy('assessment_task_id');
        $open = Moderation::query()->where('enrolment_id', $e->id)->where('status', 'open')->get()->map(fn (Moderation $m) => $m->subject_type.'|'.$m->subject_id)->flip();
        $log = Logbook::summary($e);

        $rows = $tasks->map(function (AssessmentTask $t) use ($sittings, $decisions, $open, $log): array {
            [$status, $date] = match ($t->kind) {
                'test' => self::fromJudgements($sittings->get($t->id, collect()), 'sitting', $open, fn (TestSitting $s) => $s->marked_at ?? $s->submitted_at),
                'simulator', 'observation' => self::fromJudgements($decisions->get($t->id, collect()), 'decision', $open, fn (AssessmentDecision $d) => $d->created_at),
                default => [$log['confirmed_days'] >= max(1, (int) ($log['min_days'] ?? 1)) ? 'competent' : ($log['days'] > 0 ? 'in_progress' : 'pending'), null],
            };

            return ['id' => $t->id, 'code' => $t->code, 'title' => $t->title, 'component' => $t->component, 'kind' => $t->kind, 'required' => $t->required,
                'status' => $status, 'date' => $date?->toDateString(), 'detail' => $t->kind === 'logbook' ? ['confirmed_days' => $log['confirmed_days'], 'min_days' => $log['min_days']] : null];
        });

        $components = [];
        foreach (self::COMPONENTS as $c) {
            $mine = $rows->where('component', $c)->where('required', true);
            $components[$c] = ['done' => $mine->isNotEmpty() && $mine->every(fn ($r) => $r['status'] === 'competent'), 'tasks' => $mine->count(),
                'competent' => $mine->where('status', 'competent')->count(), 'date' => $mine->every(fn ($r) => $r['status'] === 'competent') ? $mine->max('date') : null];
        }
        $missing = QctoDetails::missing($e->learner);
        $sor = collect($components)->every(fn ($c) => $c['done']);
        $blockers = array_values(array_filter([
            ...array_map(fn ($c) => $components[$c]['done'] ? null : "component:{$c}", self::COMPONENTS),
            $open->isNotEmpty() ? 'moderation' : null,
            $missing !== [] ? 'qcto_details' : null,
        ]));

        return [
            'enrolment_id' => $e->id, 'learner' => $e->learner->fullName(), 'tasks' => $rows->values()->all(), 'components' => $components,
            'qcto_missing' => $missing, 'open_moderation' => $open->count(), 'blockers' => $blockers,
            'sor_ready' => $sor && $open->isEmpty(), 'sor' => $e->sor_number === null ? null : ['number' => $e->sor_number, 'issued_on' => $e->sor_issued_on?->toDateString()],
            'eisa_ready' => $e->sor_number !== null && $missing === [],
        ];
    }

    /**
     * @template T of AssessmentDecision|TestSitting
     *
     * @param  Collection<int, T>  $judgements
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
