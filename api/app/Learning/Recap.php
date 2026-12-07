<?php

declare(strict_types=1);

namespace App\Learning;

use App\Models\Activity;
use App\Models\Attempt;
use App\Models\Enrolment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The learner's recap on home (Sprint W4.1): cards to review today, what they learned this week (the key points of
 * their latest lessons), and the one thing to practise next (the weakest outcome, with its lesson and simulator).
 */
final class Recap
{
    public function __construct(private readonly Rewards $rewards) {}

    /** @return array<string, mixed> */
    public function for(Enrolment $e, string $locale, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now(Flashcards::TZ);
        $session = Flashcards::session($e, $locale, $now);
        $recent = Attempt::query()->where('enrolment_id', $e->id)->where('completed', true)->where('finished_at', '>=', $now->subDays(7)->utc())
            ->whereIn('activity_id', Activity::query()->where('programme_version_id', $e->programme_version_id)->where('kind', Activity::LESSON)->select('id'))
            ->orderByDesc('finished_at')->get(['activity_id'])->pluck('activity_id')->unique()->take(3);
        $lessons = Activity::query()->whereIn('id', $recent)->get(['id', 'title', 'content'])->keyBy('id');
        $learned = $recent->map(function ($id) use ($lessons, $locale): ?array {
            $a = $lessons->get($id);
            if ($a === null) {
                return null;
            }
            $points = [];
            foreach (LessonContent::localise($a->content ?? [], $locale) as $b) {
                if ($b['type'] === 'keypoints') {
                    $points = (array) $b['items'];
                    break;
                }
            }

            return $points === [] ? null : ['lesson_id' => $a->id, 'title' => $a->title, 'points' => array_slice((array) $points, 0, 3)];
        })->filter()->values()->all();

        $r = $this->rewards->of($e, $now);
        $order = ['weak' => 0, 'untried' => 1, 'growing' => 2];
        /** @var list<array{outcome: string, ratio: float|null, status: string, practise: string}> $strengths */
        $strengths = $r['strengths'];
        $pick = collect($strengths)->filter(fn ($s) => isset($order[$s['status']]))->sortBy(fn ($s) => [$order[$s['status']], $s['ratio'] ?? 0])->first();
        $next = null;
        if ($pick !== null) {
            $words = DB::table('outcomes')->where('programme_version_id', $e->programme_version_id)->where('code', $pick['outcome'])->first(['statement', 'plain_words']);
            $lesson = Activity::query()->where('programme_version_id', $e->programme_version_id)->where('kind', Activity::LESSON)->where('status', Activity::PUBLISHED)
                ->whereIn('id', DB::table('activity_outcomes')->where('outcome_code', $pick['outcome'])->select('activity_id'))->orderBy('position')->first(['id', 'title']);
            $sim = $pick['practise'] !== '' ? Activity::query()->find($pick['practise'], ['id', 'title']) : null;
            $next = ['outcome' => $pick['outcome'], 'status' => $pick['status'], 'text' => (string) ($words->plain_words ?? $words->statement ?? ''),
                'lesson' => $lesson ? ['id' => $lesson->id, 'title' => $lesson->title] : null, 'simulator' => $sim ? ['id' => $sim->id, 'title' => $sim->title] : null];
        }

        return ['cards' => ['due' => count($session['due']), 'new' => count($session['new'])] + $session['stats'], 'learned' => $learned, 'next' => $next];
    }
}
