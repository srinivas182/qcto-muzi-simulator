<?php

declare(strict_types=1);

namespace App\Reports;

use App\Assessment\Readiness;
use App\Attendance\Attendance;
use App\Learning\CohortProgress;
use App\Learning\Rewards;
use App\Models\Activity;
use App\Models\AssessmentDecision;
use App\Models\AssessmentTask;
use App\Models\Attempt;
use App\Models\Cohort;
use App\Models\CourseAssessment;
use App\Models\Enrolment;
use App\Models\TestSitting;
use App\Staff\AttendanceRisk;
use App\Workplace\Logbook;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Consolidated performance reports (Sprint 9). One learner on one page, and one class on one page, from what the
 * platform already records: simulator runs, stars and strengths per outcome, lessons, tests, practical decisions,
 * workplace days, attendance and the readiness for the Statement of Results and the EISA.
 *
 * Everything is per outcome, because that is what the QCTO assesses and what a learner can practise.
 */
final class PerformanceReports
{
    public function __construct(private readonly Rewards $rewards) {}

    /** @return array<string, mixed> */
    public function learner(Enrolment $e): array
    {
        $e->loadMissing(['learner', 'cohort', 'programme']);
        $r = $this->rewards->of($e);
        $words = $this->outcomeWords($e->programme_version_id);
        $activities = Activity::query()->where('programme_version_id', $e->programme_version_id)->where('status', Activity::PUBLISHED)->orderBy('position')->get(['id', 'kind', 'code', 'title', 'content', 'required']);
        $scenarios = $activities->where('kind', Activity::SCENARIO);
        $lessonIds = $activities->where('kind', Activity::LESSON)->pluck('id');
        $lessonsDone = Attempt::query()->where('enrolment_id', $e->id)->whereIn('activity_id', $lessonIds)->where('completed', true)->distinct()->count('activity_id');
        $tasks = AssessmentTask::query()->where('programme_version_id', $e->programme_version_id)->where('status', 'published')->orderBy('position')->get(['id', 'code', 'title', 'component', 'kind']);
        $sittings = TestSitting::query()->where('enrolment_id', $e->id)->orderBy('attempt')->get(['assessment_task_id', 'score', 'result', 'status'])->groupBy('assessment_task_id');
        $decisions = AssessmentDecision::query()->where('enrolment_id', $e->id)->orderBy('round')->get(['assessment_task_id', 'result', 'round', 'created_at'])->groupBy('assessment_task_id');

        $strengths = array_map(fn ($s) => $s + ['text' => $words[$s['outcome']] ?? ''], $r['strengths']);
        $simulators = $scenarios->map(fn (Activity $a) => ['id' => $a->id, 'code' => $a->code, 'title' => $a->title] + ($r['simulators'][$a->id] ?? ['stars' => 0, 'best' => 0, 'runs' => 0]))->values()->all();

        return [
            'learner' => ['name' => $e->learner->fullName(), 'enrolment_id' => $e->id, 'cohort' => $e->cohort->name, 'programme' => $e->programme->title ?? '', 'status' => $e->status,
                'started_at' => $e->started_at?->toIso8601String(), 'progress' => $e->progress],
            'rewards' => ['xp' => $r['xp'], 'level' => $r['level'], 'stars' => $r['stars'], 'streak' => $r['streak'], 'badges' => array_values(array_filter($r['badges'], fn ($b) => $b['earned']))],
            'attendance' => ['rate' => Attendance::rate($e), 'at_risk' => (Attendance::rate($e) ?? 100) < AttendanceRisk::THRESHOLD],
            'simulators' => $simulators,
            'strengths' => $strengths,
            'next' => $this->nextQuest($strengths, $simulators),
            'lessons' => ['done' => $lessonsDone, 'of' => $lessonIds->count()],
            'tasks' => $tasks->map(function (AssessmentTask $t) use ($sittings, $decisions): array {
                $s = $sittings->get($t->id)?->last();
                $d = $decisions->get($t->id)?->last();

                return ['id' => $t->id, 'code' => $t->code, 'title' => $t->title, 'component' => $t->component, 'kind' => $t->kind,
                    'result' => $d->result ?? $s->result ?? null, 'score' => $s?->score, 'rounds' => $d ? (int) $d->round : ($sittings->get($t->id)?->count() ?? 0)];
            })->all(),
            'workplace' => Logbook::summary($e),
            'readiness' => array_intersect_key(Readiness::of($e), array_flip(['components', 'blockers', 'sor_ready', 'sor', 'eisa_ready', 'qcto_missing'])),
        ];
    }

    /**
     * The one simulator that would lift the weakest outcome most: the learner's next "quest".
     *
     * @param  list<array<string, mixed>>  $strengths
     * @param  list<array<string, mixed>>  $simulators
     * @return array{outcome: string, text: string, activity_id: string, title: string}|null
     */
    private function nextQuest(array $strengths, array $simulators): ?array
    {
        $order = ['weak' => 0, 'untried' => 1, 'growing' => 2];
        $candidates = array_filter($strengths, fn ($s) => isset($order[$s['status']]) && $s['practise'] !== '');
        usort($candidates, fn ($a, $b) => [$order[$a['status']], $a['ratio'] ?? 0] <=> [$order[$b['status']], $b['ratio'] ?? 0]);
        $pick = $candidates[0] ?? null;
        $sim = $pick === null ? null : collect($simulators)->firstWhere('id', $pick['practise']);

        return $sim === null ? null : ['outcome' => $pick['outcome'], 'text' => $pick['text'], 'activity_id' => $sim['id'], 'title' => $sim['title']];
    }

    /** @return array<string, mixed> */
    public function cohort(Cohort $cohort): array
    {
        $enrolments = Enrolment::query()->with('learner:id,first_names,surname')->where('cohort_id', $cohort->id)
            ->whereIn('status', [Enrolment::ENROLLED, Enrolment::ACTIVE, Enrolment::COMPLETED])->get();
        $rewards = $this->rewards->many($enrolments);
        $rates = AttendanceRisk::rates($enrolments->pluck('id')->all());
        /** @var Collection<string, array<string, mixed>> $readiness */
        $readiness = collect(Readiness::many($enrolments))->keyBy('enrolment_id');
        $words = $this->outcomeWords($cohort->programme_version_id);
        $scenarios = Activity::query()->where('programme_version_id', $cohort->programme_version_id)->where('kind', Activity::SCENARIO)->where('status', Activity::PUBLISHED)
            ->get(['id', 'code', 'title', 'content'])->keyBy('id');
        $recent = Attempt::query()->whereIn('enrolment_id', $enrolments->pluck('id'))->whereIn('activity_id', $scenarios->keys())->whereNotNull('finished_at')
            ->where('finished_at', '>=', now()->subDays(60))->orderByDesc('finished_at')->limit(3000)->get(['enrolment_id', 'activity_id', 'result', 'completed', 'finished_at']);
        $latestNotYet = AssessmentDecision::query()->whereIn('enrolment_id', $enrolments->pluck('id'))->orderBy('round')->get(['enrolment_id', 'assessment_task_id', 'result'])
            ->groupBy(fn ($d) => $d->enrolment_id.'|'.$d->assessment_task_id)->map(fn ($g) => $g->last())->filter(fn ($d) => $d->result === 'not_yet')->groupBy('enrolment_id');

        // The outcome heatmap: one row per learner, one cell per outcome (strong · growing · weak · untried).
        $codes = array_keys($words);
        $rows = $enrolments->sortBy(fn ($e) => $e->learner->surname.' '.$e->learner->first_names)->map(function (Enrolment $e) use ($rewards, $codes, $rates, $readiness, $recent, $latestNotYet, $scenarios): array {
            $r = $rewards[$e->id];
            $cells = array_column((array) $r['strengths'], 'status', 'outcome');

            return [
                'enrolment_id' => $e->id, 'name' => $e->learner->fullName(), 'progress' => $e->progress, 'level' => $r['level']['number'],
                'stars' => $r['stars']['earned'], 'attendance' => $rates[$e->id] ?? null,
                'cells' => array_map(fn ($c) => $cells[$c] ?? 'none', $codes),
                'stage' => $this->stage($e, $r, $readiness->get($e->id)),
                'risks' => $this->risks($e, $rates[$e->id] ?? null, $recent->where('enrolment_id', $e->id), $latestNotYet->get($e->id, collect())->count(), $scenarios),
            ];
        })->values();

        $stages = ['enrolled', 'started', 'practising', 'job_ready', 'competent', 'sor'];
        $pipeline = array_map(fn ($s) => ['stage' => $s, 'count' => $rows->filter(fn ($r) => array_search($r['stage'], $stages, true) >= array_search($s, $stages, true))->count()], $stages);
        $outcomes = array_map(fn ($code, $i) => ['code' => $code, 'text' => $words[$code],
            'strong' => $rows->filter(fn ($r) => $r['cells'][$i] === 'strong')->count(), 'weak' => $rows->filter(fn ($r) => $r['cells'][$i] === 'weak')->count(),
            'tried' => $rows->filter(fn ($r) => in_array($r['cells'][$i], ['strong', 'growing', 'weak'], true))->count()], $codes, array_keys($codes));

        $improved = MostImproved::of($enrolments->pluck('id')->all());
        $improvedName = $improved === null ? null : $enrolments->firstWhere('id', $improved['enrolment_id'])?->learner->fullName();

        return [
            'cohort' => ['id' => $cohort->id, 'name' => $cohort->name],
            'most_improved' => $improved === null ? null : $improved + ['name' => $improvedName],
            'pipeline' => $pipeline,
            'outcomes' => $outcomes,
            'learners' => $rows->all(),
            'hardest' => HardestSteps::of($scenarios, $recent, 5, 2),
            'at_risk' => $this->atRiskRows($rows->all()),
            'attendance' => ['average' => ($a = array_filter($rates, fn ($x) => $x !== null)) === [] ? null : (int) round(array_sum($a) / count($a))],
        ];
    }

    /**
     * @param  array<string, mixed>  $rewards
     * @param  array<string, mixed>|null  $ready
     */
    private function stage(Enrolment $e, array $rewards, ?array $ready): string
    {
        return match (true) {
            $e->sor_number !== null => 'sor',
            (bool) ($ready['sor_ready'] ?? false) => 'competent',
            in_array(['id' => 'job_ready', 'earned' => true], (array) $rewards['badges'], true) => 'job_ready',
            $rewards['simulators'] !== [] => 'practising',
            $e->started_at !== null => 'started',
            default => 'enrolled',
        };
    }

    /**
     * Who needs attention. Varad, 2 Jan 2027: "Call the learner" calls: the learner's cellphone comes with that row
     * only (staff who can open the class report can already see it on the learner's page).
     *
     * @param  array<int, array{enrolment_id: string, name: string, risks: list<array<string, mixed>>}>  $rows
     * @return list<array{enrolment_id: string, name: string, risks: list<array<string, mixed>>, phone: string|null}>
     */
    private function atRiskRows(array $rows): array
    {
        $risky = collect($rows)->filter(fn ($r) => $r['risks'] !== []);
        $calls = $risky->filter(fn ($r) => in_array('call', array_column($r['risks'], 'action'), true))->pluck('enrolment_id')->all();
        $phones = $calls === [] ? collect() : Enrolment::query()->whereIn('id', $calls)->with('learner')->get()->mapWithKeys(fn (Enrolment $x) => [(string) $x->id => $x->learner->phone]);

        return $risky->map(fn ($r) => ['enrolment_id' => $r['enrolment_id'], 'name' => $r['name'], 'risks' => $r['risks'], 'phone' => $phones->get($r['enrolment_id'])])->values()->all();
    }

    /**
     * Varad, 2 Jan 2027: a report is for one programme, so a learner in two programmes looked like "zero" in one of
     * them. The learner's other programmes, with how much was done there, so staff open the right report.
     *
     * @return list<array{enrolment_id: string, programme: string, cohort: string, tries: int, assessments: int}>
     */
    public function otherProgrammes(Enrolment $e): array
    {
        return Enrolment::query()->where('learner_id', $e->learner_id)->whereKeyNot($e->id)->whereIn('status', ['enrolled', 'active', 'completed'])
            ->with(['programme', 'cohort'])->get()
            ->map(fn (Enrolment $x) => [
                'enrolment_id' => (string) $x->id, 'programme' => (string) $x->programme->title, 'cohort' => $x->cohort->name,
                'tries' => Attempt::query()->where('enrolment_id', $x->id)->where('completed', true)->count(),
                'assessments' => CourseAssessment::query()->where('enrolment_id', $x->id)->count(),
            ])->values()->all();
    }

    /**
     * Why a learner needs attention, each with one action.
     *
     * @param  Collection<int, Attempt>  $runs  recent simulator runs, newest first
     * @param  Collection<string, Activity>  $scenarios
     * @return list<array{reason: string, action: string, activity_id?: string, title?: string, detail?: int}>
     */
    private function risks(Enrolment $e, ?int $attendance, Collection $runs, int $notYet, Collection $scenarios): array
    {
        $out = [];
        CohortProgress::atRisk($e) && $out[] = ['reason' => 'quiet', 'action' => 'nudge'];
        $attendance !== null && $attendance < AttendanceRisk::THRESHOLD && $out[] = ['reason' => 'attendance', 'action' => 'call', 'detail' => $attendance];
        // Stuck: three runs or more of one simulator without a pass, the last one in the past two weeks.
        foreach ($runs->groupBy('activity_id') as $aid => $list) {
            if ($list->count() >= 3 && ! $list->contains(fn ($a) => (bool) ($a->result['passed'] ?? false)) && $list->first()->finished_at->gte(now()->subDays(14))) {
                $out[] = ['reason' => 'stuck', 'action' => 'practise', 'activity_id' => (string) $aid, 'title' => (string) $scenarios->get($aid)?->title, 'detail' => $list->count()];
                break;
            }
        }
        $notYet > 0 && $out[] = ['reason' => 'not_yet', 'action' => 'plan', 'detail' => $notYet];

        return $out;
    }

    /** @return array<string, string> outcome code => plain words (or the statement) */
    private function outcomeWords(string $versionId): array
    {
        return DB::table('outcomes')->where('programme_version_id', $versionId)->orderBy('position')->get(['code', 'statement', 'plain_words'])
            ->mapWithKeys(fn ($o) => [$o->code => (string) ($o->plain_words ?: $o->statement)])->sortKeysUsing('strnatcmp')->all();
    }
}
