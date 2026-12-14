<?php

declare(strict_types=1);

namespace App\Learning;

use App\Models\Activity;
use App\Models\Attempt;
use App\Models\Cohort;
use App\Models\ConfidenceRating;
use App\Models\DutyArea;
use App\Models\Enrolment;
use App\Models\PracticeRun;
use App\Models\UnitBadge;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * P5-1 (15 Dec 2026): mastery gates, so no learner is called ready without proof.
 *
 * - A knowledge outcome (a QCTO knowledge topic, KM-…, or an outcome taught by lessons) is mastered with 80% or
 *   more on a mastery quiz of up to ten questions drawn from its lessons' questions (the question banks included).
 * - A practical outcome (a QCTO practical activity, PM-… or WM-…, or an outcome practised in simulators) is mastered
 *   with two clean passes, without hints or the coach's help, on two different jobs or cases.
 *
 * Everything is worked out from the learner's own attempts and quiz results, so it is never out of date.
 */
final class Mastery
{
    public const QUIZ_PASS = 80;

    public const QUIZ_SIZE = 10;

    /** A knowledge outcome needs this many questions before its quiz is offered. */
    public const QUIZ_MIN = 5;

    public const CLEAN_PASSES = 2;

    /**
     * @return array{badge: array<string, mixed>|null, outcomes: list<array<string, mixed>>, summary: array{outcomes: int, met: int, percent: int, flags: int}, ready: bool}
     */
    public static function for(Enrolment $e): array
    {
        $areas = DutyArea::query()->where('programme_version_id', $e->programme_version_id)->orderBy('number')
            ->with(['outcomes' => fn ($q) => $q->orderBy('position')])->get();
        $activities = Progress::activities($e);
        $links = DB::table('activity_outcomes')->whereIn('activity_id', $activities->pluck('id'))->get(['activity_id', 'outcome_code'])->groupBy('outcome_code');
        $byId = $activities->keyBy('id');
        $clean = self::cleanPasses($e);
        $confidence = ConfidenceRating::query()->where('enrolment_id', $e->id)->pluck('level', 'outcome');
        $quizzes = PracticeRun::query()->where('enrolment_id', $e->id)->where('kind', 'mastery')->get(['outcome', 'score'])->groupBy('outcome');
        $rows = [];
        foreach ($areas as $area) {
            foreach ($area->outcomes as $o) {
                $linked = collect($links->get($o->code, collect()))->map(fn ($l) => $byId->get($l->activity_id))->filter();
                $lessons = $linked->where('kind', Activity::LESSON);
                $sims = $linked->where('kind', Activity::SCENARIO)->values();
                $knowledge = str_contains($o->code, '-KM') || (! preg_match('/-(PM|WM)\d/', $o->code) && $lessons->isNotEmpty());
                $practical = (bool) preg_match('/-(PM|WM)\d/', $o->code) || (! str_contains($o->code, '-KM') && $sims->isNotEmpty());
                $questions = $knowledge ? self::pool($lessons->values(), $o->code, 'en')->count() : 0;
                $best = $quizzes->has($o->code) ? (int) $quizzes->get($o->code)->max('score') : null;
                // Two different cases of a job (or two different jobs); a job with one case counts each clean pass.
                $passes = $practical ? $sims->sum(fn (Activity $a) => count((array) ($a->content['variants'] ?? [])) >= 2
                    ? $clean->where('activity', $a->id)->pluck('case')->unique()->count() : $clean->where('activity', $a->id)->count()) : 0;
                $quizMet = ! $knowledge || ($best ?? 0) >= self::QUIZ_PASS;
                $jobsMet = ! $practical || $passes >= self::CLEAN_PASSES;
                $rows[] = [
                    'code' => $o->code, 'unit' => $area->number, 'area' => $area->title, 'title' => $o->plain_words ?: mb_substr((string) $o->statement, 0, 160),
                    'quiz' => $knowledge ? ['questions' => $questions, 'ready' => $questions >= self::QUIZ_MIN, 'best' => $best, 'met' => $quizMet] : null,
                    'jobs' => $practical ? ['passes' => $passes, 'needed' => self::CLEAN_PASSES, 'simulators' => $sims->map(fn (Activity $a) => ['id' => $a->id, 'title' => $a->title])->values()->all(), 'met' => $jobsMet] : null,
                    'met' => $met = ($knowledge || $practical) && $quizMet && $jobsMet,
                    // P5-2: how sure the learner feels, against what they proved.
                    'confidence' => $level = $confidence->get($o->code),
                    'flag' => $level === 3 && ! $met ? 'confident_not_able' : ($level === 1 && $met ? 'able_unsure' : null),
                ];
            }
        }
        $met = count(array_filter($rows, fn ($r) => $r['met']));
        $ready = $rows !== [] && $met === count($rows);
        // P5-2: the Ready badge, issued the first time every outcome is proven (and kept after that).
        $badge = $ready ? UnitBadges::issue($e, UnitBadges::READY, 'Ready: '.(string) $e->programme->title, null) : UnitBadge::query()->where('enrolment_id', $e->id)->where('unit', UnitBadges::READY)->first();

        return ['badge' => $badge === null ? null : UnitBadges::present($badge), 'outcomes' => $rows, 'summary' => ['outcomes' => count($rows), 'met' => $met, 'percent' => $rows === [] ? 0 : (int) floor($met * 100 / count($rows)),
            'flags' => count(array_filter($rows, fn ($r) => $r['flag'] !== null))], 'ready' => $ready];
    }

    /** P5-2: the learner says how sure they feel about an outcome of their programme (1 to 3). */
    public static function rate(Enrolment $e, string $code, int $level): void
    {
        $known = DB::table('outcomes')->where('programme_version_id', $e->programme_version_id)->where('code', $code)->exists();
        $known || throw ValidationException::withMessages(['outcome' => 'This outcome is not in your programme.']);
        ConfidenceRating::query()->updateOrCreate(['enrolment_id' => $e->id, 'outcome' => $code], ['level' => max(1, min(3, $level))]);
    }

    /**
     * P5-2, the facilitator's view: each learner's proven outcomes, whether they are ready, and where how sure they
     * feel differs from what they proved ("sure but not proven yet", "proven but unsure").
     *
     * @return list<array{enrolment: string, name: string, met: int, outcomes: int, percent: int, ready: bool, confident_not_able: int, able_unsure: int}>
     */
    public static function forClass(Cohort $c): array
    {
        $rows = [];
        foreach (Enrolment::query()->where('cohort_id', $c->id)->whereIn('status', ['enrolled', 'active', 'completed'])->with('learner')->get() as $e) {
            $m = self::for($e);
            $rows[] = ['enrolment' => $e->id, 'name' => trim(($e->learner->first_names ?? '').' '.($e->learner->surname ?? '')),
                'met' => $m['summary']['met'], 'outcomes' => $m['summary']['outcomes'], 'percent' => $m['summary']['percent'], 'ready' => $m['ready'],
                'confident_not_able' => count(array_filter($m['outcomes'], fn ($o) => $o['flag'] === 'confident_not_able')),
                'able_unsure' => count(array_filter($m['outcomes'], fn ($o) => $o['flag'] === 'able_unsure'))];
        }
        usort($rows, fn ($a, $b) => [$b['ready'], $b['percent'], $a['name']] <=> [$a['ready'], $a['percent'], $b['name']]);

        return $rows;
    }

    /**
     * Passed simulator attempts with no hints and no help from the coach, one per job and case.
     *
     * @return Collection<int, array{activity: string, case: string}>
     */
    public static function cleanPasses(Enrolment $e): Collection
    {
        return Attempt::query()->where('enrolment_id', $e->id)->whereNotNull('finished_at')->whereIn('mode', ['practice', 'job'])->get(['activity_id', 'result'])
            ->filter(fn (Attempt $a) => (bool) ($a->result['passed'] ?? false) && ! collect((array) ($a->result['events'] ?? []))
                ->contains(fn ($ev) => is_array($ev) && (($ev['action'] ?? '') === 'hint' || (($ev['action'] ?? '') === 'coach' && ($ev['value'] ?? '') === 'help'))))
            ->map(fn (Attempt $a) => ['activity' => $a->activity_id, 'case' => $a->activity_id.':'.((string) ($a->result['variant'] ?? ''))])->values();
    }

    /**
     * Up to ten questions for an outcome's mastery quiz, in the learner's language.
     *
     * @return list<array<string, mixed>>
     */
    public static function questions(Enrolment $e, string $code, string $locale): array
    {
        return self::poolFor($e, $code, $locale)->shuffle()->take(self::QUIZ_SIZE)->values()->all();
    }

    /**
     * Marks a mastery quiz on the server (the English answer key) and keeps it.
     *
     * @param  list<array{key: string, choice: int}>  $answers
     * @return array{score: int, passed: bool, correct: int, total: int, results: list<array{key: string, correct: bool, answer: int}>, unit_done: bool, badge: null}
     */
    public static function submit(Enrolment $e, string $code, array $answers, ?\DateTimeInterface $doneAt = null): array
    {
        $key = self::poolFor($e, $code, 'en')->keyBy('key');
        $results = [];
        foreach ($answers as $a) {
            $q = $key->get($a['key']) ?? throw ValidationException::withMessages(['answers' => 'One of the questions is not part of this quiz. Start the quiz again.']);
            $results[] = ['key' => $a['key'], 'correct' => (int) $a['choice'] === $q['answer'], 'answer' => $q['answer']];
        }
        $correct = count(array_filter($results, fn ($r) => $r['correct']));
        $score = (int) round($correct * 100 / max(1, count($results)));
        $run = new PracticeRun(['enrolment_id' => $e->id, 'kind' => 'mastery', 'unit' => 0, 'outcome' => $code, 'score' => $score, 'questions' => count($results),
            'wrong' => array_values(array_map(fn ($r) => $r['key'], array_filter($results, fn ($r) => ! $r['correct'])))]);
        $run->created_at = $doneAt === null ? now() : Carbon::instance($doneAt);
        $run->save();

        return ['score' => $score, 'passed' => $score >= self::QUIZ_PASS, 'correct' => $correct, 'total' => count($results), 'results' => $results, 'unit_done' => false, 'badge' => null];
    }

    /** @return Collection<int, array{key: string, prompt: string, options: list<string>, answer: int, explain: string, hint: null, lesson: string}> */
    private static function poolFor(Enrolment $e, string $code, string $locale): Collection
    {
        $ids = DB::table('activity_outcomes')->where('outcome_code', $code)->pluck('activity_id');
        $lessons = Progress::activities($e)->where('kind', Activity::LESSON)->whereIn('id', $ids)->values();
        $pool = self::pool($lessons, $code, $locale);
        if ($pool->count() < self::QUIZ_MIN) {
            throw ValidationException::withMessages(['outcome' => 'This outcome has no mastery quiz yet.']);
        }

        return $pool;
    }

    /**
     * An outcome's questions: its lessons' checks that name it, or that name no outcome.
     *
     * @param  Collection<int, Activity>  $lessons
     * @return Collection<int, array{key: string, prompt: string, options: list<string>, answer: int, explain: string, hint: null, lesson: string}>
     */
    private static function pool(Collection $lessons, string $code, string $locale): Collection
    {
        return $lessons->flatMap(function (Activity $a) use ($code, $locale) {
            $served = $locale === 'en' || isset($a->content['review'][$locale]['by']) ? $locale : 'en';

            return collect(LessonContent::localise($a->content ?? [], $served))
                ->filter(fn ($b) => ($b['type'] ?? '') === 'check' && ($b['id'] ?? '') !== '' && count((array) ($b['options'] ?? [])) >= 2 && in_array($b['outcome'] ?? null, [null, '', $code], true))
                ->map(fn ($b) => ['key' => $a->id.':'.$b['id'], 'prompt' => (string) $b['prompt'], 'options' => array_values(array_map('strval', (array) $b['options'])),
                    'answer' => (int) $b['answer'], 'explain' => (string) ($b['explain'] ?? ''), 'hint' => null, 'lesson' => $a->title]);
        })->values();
    }
}
