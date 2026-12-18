<?php

declare(strict_types=1);

namespace App\Assessment;

use App\Audit\AuditLogger;
use App\Documents\GeneratedDocuments;
use App\Models\AssessmentDecision;
use App\Models\AssessmentTask;
use App\Models\Cohort;
use App\Models\Enrolment;
use App\Models\GeneratedDocument;
use App\Models\Moderation;
use App\Models\TestSitting;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * U7-4a (Srini, 18 Dec 2026): moderation to the SETA standard. For a class (and optionally one module, for interim
 * moderation), how many judgements were moderated, and whether the sample reaches every centre, assessor, gender,
 * equity group, disability status and result. Strata with nothing moderated are flagged; "top up" adds judgements
 * from them until each reaches the provider's rate (25% at least). Equity and disability are read only to count
 * (POPIA): the report shows group codes and numbers, never who is in which group.
 */
final class ModerationCoverage
{
    public const DIMENSIONS = ['centre', 'assessor', 'gender', 'equity', 'disability', 'result'];

    public function __construct(private readonly AuditLogger $audit, private readonly GeneratedDocuments $documents) {}

    /** @return array<string, mixed> */
    public function coverage(Cohort $cohort, ?string $module, int $rate): array
    {
        $items = $this->judgements($cohort, $module);
        $modules = $this->judgements($cohort, null)->pluck('module')->unique()->sort()->values()->all();
        $dims = [];
        foreach (self::DIMENSIONS as $dim) {
            $rows = [];
            foreach ($items->groupBy($dim) as $value => $group) {
                $moderated = $group->where('moderated', true)->count();
                $rows[] = ['value' => (string) $value, 'judgements' => $group->count(), 'moderated' => $moderated,
                    'rate' => (int) round(100 * $moderated / max(1, $group->count())), 'short' => $moderated < (int) ceil($group->count() * $rate / 100)];
            }
            $dims[$dim] = $rows;
        }
        $total = $items->count();
        $moderated = $items->where('moderated', true)->count();

        return ['module' => $module, 'modules' => $modules, 'rate_target' => $rate, 'judgements' => $total, 'moderated' => $moderated,
            'rate' => (int) round(100 * $moderated / max(1, $total)), 'dimensions' => $dims,
            'short' => collect($dims)->flatten(1)->where('short', true)->count()];
    }

    /** Add judgements to the sample until the class (or module) and every stratum reach the rate. */
    public function topUp(Cohort $cohort, ?string $module, int $rate, User $actor): int
    {
        $items = $this->judgements($cohort, $module)->sortBy('order')->values();
        $added = 0;
        $add = function (array $item) use (&$items, &$added, $module): void {
            Moderation::query()->firstOrCreate(['subject_type' => $item['type'], 'subject_id' => $item['id'], 'reason' => $module !== null ? 'interim' : 'stratified'],
                ['enrolment_id' => $item['enrolment_id'], 'assessor_id' => $item['assessor_id']]);
            $items = $items->map(fn (array $i) => $i['id'] === $item['id'] ? ['moderated' => true] + $i : $i);
            $added++;
        };
        foreach (self::DIMENSIONS as $dim) {
            foreach ($items->groupBy($dim) as $group) {
                $need = (int) ceil($group->count() * $rate / 100) - $group->where('moderated', true)->count();
                foreach ($group->where('moderated', false)->take(max(0, $need)) as $item) {
                    $add($item);
                }
            }
        }
        $need = (int) ceil($items->count() * $rate / 100) - $items->where('moderated', true)->count();
        foreach ($items->where('moderated', false)->take(max(0, $need)) as $item) {
            $add($item);
        }
        $this->audit->record('moderation.topped_up', $cohort, null, ['module' => $module, 'added' => $added, 'rate' => $rate], $actor);

        return $added;
    }

    /** The moderation report on the SETA template (U7-1), for the class or one module. */
    public function report(Cohort $cohort, ?string $module, User $actor): GeneratedDocument
    {
        $first = Enrolment::query()->where('cohort_id', $cohort->id)->with(['learner', 'cohort.centre', 'cohort.version', 'programme'])->firstOrFail();
        $items = $this->judgements($cohort, $module);
        $assessors = User::query()->whereIn('id', $items->pluck('assessor_id')->unique())->pluck('name')->implode(', ');

        return $this->documents->make('moderation_report', null, $first, [], false, $actor, [
            'moderator.name' => $actor->name, 'assessor.name' => $assessors !== '' ? $assessors : null,
            'class.name' => $cohort->name.($module !== null ? " · {$module}" : ''),
        ]);
    }

    /**
     * Every judgement in the class (decisions still counting, and marked tests), with its strata.
     *
     * @return Collection<int, array{type: string, id: string, enrolment_id: string, assessor_id: string, module: string, centre: string, assessor: string, gender: string, equity: string, disability: string, result: string, moderated: bool, order: string}>
     */
    private function judgements(Cohort $cohort, ?string $module): Collection
    {
        $enrolments = Enrolment::query()->with('learner')->where('cohort_id', $cohort->id)->get()->keyBy('id');
        $decisions = AssessmentDecision::query()->whereIn('enrolment_id', $enrolments->keys())->whereNull('withdrawn_at')->get();
        $sittings = TestSitting::query()->whereIn('enrolment_id', $enrolments->keys())->whereNotNull('marked_by')->get();
        $taskIds = $decisions->pluck('assessment_task_id')->merge($sittings->pluck('assessment_task_id'))->unique();
        $modules = AssessmentTask::query()->whereIn('id', $taskIds)->get()->mapWithKeys(fn (AssessmentTask $t) => [$t->id => self::moduleOf($t)]);
        $moderated = Moderation::query()->where('reason', '!=', 'appeal')->whereIn('subject_id', $decisions->pluck('id')->merge($sittings->pluck('id')))->pluck('subject_id')->flip();
        $names = User::query()->whereIn('id', $decisions->pluck('assessor_id')->merge($sittings->pluck('marked_by'))->unique())->pluck('name', 'id');
        $centre = $cohort->centre->name;
        $row = function (string $type, string $id, string $enrolmentId, string $assessor, string $task, string $result) use ($enrolments, $modules, $moderated, $names, $centre): array {
            $l = $enrolments->get($enrolmentId)?->learner;

            return ['type' => $type, 'id' => $id, 'enrolment_id' => $enrolmentId, 'assessor_id' => $assessor, 'module' => (string) ($modules[$task] ?? 'Other'),
                'centre' => $centre, 'assessor' => (string) ($names[$assessor] ?? 'Unknown'), 'gender' => (string) ($l->gender ?? 'not recorded'),
                'equity' => (string) ($l?->equity_encrypted ?: 'not recorded'), 'disability' => (string) ($l->disability_encrypted['status'] ?? 'not recorded'),
                'result' => $result, 'moderated' => isset($moderated[$id]), 'order' => hash('sha256', $id)];
        };
        $all = $decisions->map(fn (AssessmentDecision $d) => $row('decision', $d->id, $d->enrolment_id, $d->assessor_id, $d->assessment_task_id, $d->result))
            ->merge($sittings->map(fn (TestSitting $s) => $row('sitting', $s->id, $s->enrolment_id, (string) $s->marked_by, $s->assessment_task_id, (string) $s->result)));

        return $all->when($module !== null, fn (Collection $c) => $c->where('module', $module))->values();
    }

    /** A task's module: KM/PM/WM and its number, a unit standard, or the task's component. */
    public static function moduleOf(AssessmentTask $t): string
    {
        foreach ([...$t->outcomeCodes(), $t->code] as $code) {
            if (preg_match('/\b(KM|PM|WM)-?(\d{2})\b|-(KM|PM|WM)(\d{2})-/', (string) $code, $m) === 1) {
                return ($m[1] !== '' ? $m[1] : $m[3]).'-'.($m[2] !== '' ? $m[2] : $m[4]);
            }
            if (preg_match('/US-?(\d{4,6})/', (string) $code, $m) === 1) {
                return 'US'.$m[1];
            }
        }

        return $t->component !== '' ? $t->component : 'Other';
    }
}
