<?php

declare(strict_types=1);

namespace App\Programmes;

use App\Models\Activity;
use App\Models\Programme;
use App\Models\ProgrammeVersion;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\Cache;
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

    /** U5-3 (preview H1): a scenario pool is full at 6 per topic; the assessment bank wants 30 questions per topic. */
    public const POOL = 6;

    public const BANK_PER_TOPIC = 30;

    /**
     * OB-1: programmes ready for learners (every topic ready, or HQ put it live as a pilot). Sign-up offers only
     * these, so a new academy never buys a programme that shows "coming soon". Cached for five minutes.
     *
     * @return list<string> programme codes
     */
    public function liveCodes(): array
    {
        return Cache::remember('readiness:live-codes', 300, fn (): array => array_values(array_unique(array_merge(
            array_column(array_filter($this->grid(), fn (array $p) => $p['status'] === 'live'), 'code'),
            $this->context->runAs(null, fn () => Programme::query()->where('pilot_live', true)->where('status', 'active')->pluck('code')->all(), platform: true),
        ))));
    }

    /**
     * Per programme: its status and, per topic, what is live (lesson, video, guided/practice/real-job pools, quiz) and
     * reviewed; the totals for the Programmes table (preview H1).
     *
     * @return list<array<string, mixed>>
     */
    public function grid(): array
    {
        return $this->context->runAs(null, function (): array {
            $out = [];
            foreach (Programme::query()->orderBy('title')->get() as $p) {
                $version = $p->published()->first();
                $inReview = ProgrammeVersion::query()->where('programme_id', $p->id)->where('status', ProgrammeVersion::IN_REVIEW)->exists();
                if (! $version instanceof ProgrammeVersion) {
                    $out[] = ['code' => $p->code, 'title' => $p->title, 'version' => null, 'status' => $p->status === 'paused' ? 'paused' : ($inReview ? 'in_review' : 'needs_curriculum'),
                        'topics' => [], 'ready' => 0, 'partly' => 0, 'missing' => 0, 'percent' => 0, 'totals' => null];

                    continue;
                }
                $areas = DB::table('duty_areas')->where('programme_version_id', $version->id)->where('number', '>', 0)->orderBy('number')->get(['id', 'number', 'title']);
                $codes = DB::table('outcomes')->where('programme_version_id', $version->id)->get(['code', 'duty_area_id'])->groupBy('duty_area_id');
                $live = Activity::query()->where('programme_version_id', $version->id)->where('status', Activity::PUBLISHED)->get(['id', 'kind', 'content', 'difficulty']);
                $links = DB::table('activity_outcomes')->whereIn('activity_id', $live->pluck('id'))->get(['activity_id', 'outcome_code'])->groupBy('outcome_code');
                $reviews = DB::table('simulator_reviews')->whereIn('activity_id', $live->pluck('id'))->pluck('status', 'activity_id');
                $feedback = DB::table('content_feedback')->whereIn('activity_id', $live->pluck('id'))->whereNull('resolved_at')->selectRaw('activity_id, count(*) as n')->groupBy('activity_id')->pluck('n', 'activity_id');
                $byId = $live->keyBy('id');
                $topics = [];
                foreach ($areas as $a) {
                    $ids = collect($codes[$a->id] ?? [])->flatMap(fn ($o) => collect($links[$o->code] ?? [])->pluck('activity_id'))->unique();
                    $mine = $ids->map(fn ($id) => $byId->get($id))->filter();
                    $lessons = $mine->where('kind', Activity::LESSON);
                    $blocks = $lessons->flatMap(fn (Activity $l) => (array) ($l->content['blocks'] ?? []));
                    // 19 Dec 2026: the topic quiz and practice draw from every check question in the lessons, the lesson's
                    // question bank included, so the Quiz column counts them all (as the topic drawer already did).
                    $bank = $blocks->filter(fn ($b) => ($b['type'] ?? '') === 'check')->count();
                    $questions = $bank;
                    $videos = $lessons->filter(fn (Activity $l) => collect((array) ($l->content['blocks'] ?? []))->contains(fn ($b) => in_array($b['type'] ?? '', ['video', 'avatar', 'classroom'], true) && (($b['asset_id'] ?? $b['video_asset_id'] ?? null) !== null)))->count();
                    $sims = $mine->where('kind', Activity::SCENARIO);
                    $levels = $sims->map(fn (Activity $x) => $x->level())->countBy()->all();
                    $practice = ($levels['easy'] ?? 0) + ($levels['medium'] ?? 0);
                    $job = ($levels['medium'] ?? 0) + ($levels['tough'] ?? 0) + ($levels['expert'] ?? 0);
                    $simIds = $sims->pluck('id');
                    $has = ['lesson' => $lessons->count() > 0, 'simulator' => $sims->count() > 0, 'quiz' => $questions >= self::QUIZ_MIN];
                    $topics[] = ['number' => (int) $a->number, 'title' => (string) $a->title, 'lessons' => $lessons->count(), 'simulators' => $sims->count(), 'questions' => $questions,
                        'videos' => $videos, 'guided' => $sims->count() > 0, 'practice' => $practice, 'job' => $job, 'bank' => $bank,
                        'validated' => $simIds->filter(fn ($id) => ($reviews[$id] ?? null) === 'validated')->count(),
                        'comments' => (int) $mine->sum(fn (Activity $x) => (int) ($feedback[$x->id] ?? 0)) + $simIds->filter(fn ($id) => ($reviews[$id] ?? null) === 'changes')->count(),
                        'status' => ! in_array(false, $has, true) ? 'ready' : (in_array(true, $has, true) ? 'partly' : 'missing')];
                }
                $count = fn (string $s) => count(array_filter($topics, fn (array $t) => $t['status'] === $s));
                $n = fn (callable $f) => count(array_filter($topics, $f));
                $percent = $topics === [] ? 0 : (int) round(100 * $count('ready') / count($topics));
                $comments = array_sum(array_column($topics, 'comments'));
                $out[] = ['code' => $p->code, 'title' => $p->title, 'version' => $version->number,
                    'status' => $p->status === 'paused' ? 'paused' : ($inReview ? 'in_review' : ($topics !== [] && $percent === 100 ? 'live' : 'building')),
                    'topics' => $topics, 'ready' => $count('ready'), 'partly' => $count('partly'), 'missing' => $count('missing'), 'percent' => $percent,
                    'totals' => [
                        'lessons' => $n(fn ($t) => $t['lessons'] > 0), 'videos' => $n(fn ($t) => $t['videos'] > 0),
                        'simulators' => $n(fn ($t) => $t['practice'] > 0 && $t['job'] > 0), 'pools' => $n(fn ($t) => $t['simulators'] >= self::POOL),
                        'quizzes' => $n(fn ($t) => $t['questions'] >= self::QUIZ_MIN), 'bank' => array_sum(array_column($topics, 'bank')),
                        'bank_target' => count($topics) * self::BANK_PER_TOPIC, 'reviews' => $comments,
                    ]];
            }

            return $out;
        }, platform: true);
    }

    /**
     * U4-2: one programme's topics for the one-page builder: each topic's outcomes, its lessons (with a video or not, and
     * their quiz questions), its simulators (level and skill), its open tester feedback, and its readiness.
     *
     * @return array{version: int|null, topics: list<array<string, mixed>>}
     */
    public function topics(Programme $programme): array
    {
        return $this->context->runAs(null, function () use ($programme): array {
            $version = $programme->published()->first();
            if (! $version instanceof ProgrammeVersion) {
                return ['version' => null, 'topics' => []];
            }
            $areas = DB::table('duty_areas')->where('programme_version_id', $version->id)->orderBy('number')->get(['id', 'number', 'title']);
            $outcomes = DB::table('outcomes')->where('programme_version_id', $version->id)->orderBy('position')->get(['code', 'statement', 'duty_area_id'])->groupBy('duty_area_id');
            $items = Activity::query()->where('programme_version_id', $version->id)->where('status', '<>', 'retired')->orderBy('position')->get(['id', 'code', 'title', 'kind', 'status', 'content', 'family', 'difficulty']);
            $links = DB::table('activity_outcomes')->whereIn('activity_id', $items->pluck('id'))->get(['activity_id', 'outcome_code'])->groupBy('outcome_code');
            $feedback = DB::table('content_feedback')->whereIn('activity_id', $items->pluck('id'))->whereNull('resolved_at')
                ->selectRaw("activity_id, count(*) as open, sum(case when verdict = 'wrong' then 1 else 0 end) as wrong")->groupBy('activity_id')->get()->keyBy('activity_id');
            $byId = $items->keyBy('id');
            $topics = [];
            foreach ($areas as $a) {
                $codes = collect($outcomes[$a->id] ?? []);
                $mine = $codes->flatMap(fn ($o) => collect($links[$o->code] ?? [])->pluck('activity_id'))->unique()->map(fn ($id) => $byId->get($id))->filter()->values();
                $lessons = $mine->where('kind', Activity::LESSON)->map(function (Activity $l): array {
                    $blocks = (array) ($l->content['blocks'] ?? []);

                    return ['id' => $l->id, 'code' => $l->code, 'title' => $l->title, 'status' => $l->status,
                        'video' => collect($blocks)->contains(fn ($b) => in_array($b['type'] ?? '', ['video', 'avatar', 'classroom'], true) && (($b['asset_id'] ?? $b['video_asset_id'] ?? null) !== null)),
                        'questions' => count(array_filter($blocks, fn ($b) => ($b['type'] ?? '') === 'check'))];
                })->values();
                $sims = $mine->where('kind', Activity::SCENARIO)->map(fn (Activity $x) => ['id' => $x->id, 'code' => $x->code, 'title' => $x->title, 'status' => $x->status, 'level' => $x->level(), 'family' => (string) ($x->family ?? '')])->values();
                $live = fn ($list) => $list->where('status', Activity::PUBLISHED);
                $questions = (int) $live($lessons)->sum('questions');
                $has = ['lesson' => $live($lessons)->isNotEmpty(), 'simulator' => $live($sims)->isNotEmpty(), 'quiz' => $questions >= self::QUIZ_MIN];
                $fb = $mine->map(fn (Activity $x) => $feedback->get($x->id))->filter();
                $topics[] = [
                    'number' => (int) $a->number, 'title' => (string) $a->title,
                    'outcomes' => $codes->map(fn ($o) => ['code' => (string) $o->code, 'statement' => (string) $o->statement])->values()->all(),
                    'lessons' => $lessons->all(), 'simulators' => $sims->all(), 'questions' => $questions,
                    'feedback' => ['open' => (int) $fb->sum('open'), 'wrong' => (int) $fb->sum('wrong')],
                    'status' => ! in_array(false, $has, true) ? 'ready' : (in_array(true, $has, true) ? 'partly' : 'missing'),
                ];
            }

            return ['version' => $version->number, 'topics' => $topics];
        }, platform: true);
    }
}
