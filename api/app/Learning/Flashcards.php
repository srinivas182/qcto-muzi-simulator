<?php

declare(strict_types=1);

namespace App\Learning;

use App\Models\Activity;
use App\Models\Attempt;
use App\Models\Enrolment;
use App\Models\FlashcardReview;
use App\Models\FlashcardState;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Flashcards with spaced review (Sprint W4.1).
 *
 * The deck is made from the programme's published lessons: every card in a cards block, and every check
 * question (front: the question; back: the right answer and why). A learner meets new cards only from lessons
 * they have finished, at most NEW_PER_DAY a day, so review stays short.
 *
 * Leitner boxes: "Got it" moves a card up a box, "Again" sends it back to box 0. A card comes back after
 * INTERVALS[box] days, so the ones you know well come back rarely and the hard ones often.
 */
final class Flashcards
{
    public const INTERVALS = [0, 1, 3, 7, 14, 30];

    public const NEW_PER_DAY = 5;

    public const SESSION = 15;

    /** XP for reviewing: one per card, at most this many a day. */
    public const XP_CAP = 20;

    public const TZ = 'Africa/Johannesburg';

    /**
     * Every card of the programme, in lesson order.
     *
     * @return Collection<string, array{card: string, front: string, back: string, lesson: string, lesson_id: string, outcome: string|null, from: string}>
     */
    public static function deck(Enrolment $e, string $locale): Collection
    {
        $lessons = Activity::query()->where('programme_version_id', $e->programme_version_id)->where('kind', Activity::LESSON)
            ->where('status', Activity::PUBLISHED)->orderBy('position')->get(['id', 'title', 'content']);
        $out = collect();
        foreach ($lessons as $a) {
            foreach (LessonContent::localise($a->content ?? [], $locale) as $b) {
                if ($b['type'] === 'cards') {
                    foreach ((array) $b['fronts'] as $i => $front) {
                        $key = "{$a->id}:{$b['id']}:{$i}";
                        $out->put($key, ['card' => $key, 'front' => (string) $front, 'back' => (string) ($b['backs'][$i] ?? ''), 'lesson' => $a->title, 'lesson_id' => $a->id, 'outcome' => null, 'from' => 'cards']);
                    }
                } elseif ($b['type'] === 'check') {
                    $key = "{$a->id}:{$b['id']}:0";
                    $answer = (string) ($b['options'][$b['answer']] ?? '');
                    $out->put($key, ['card' => $key, 'front' => (string) $b['prompt'], 'back' => trim($answer.' — '.(string) $b['explain'], ' —'), 'lesson' => $a->title,
                        'lesson_id' => $a->id, 'outcome' => $b['outcome'] ?? null, 'from' => 'check']);
                }
            }
        }

        return self::mistakes($e, $locale)->merge($out);
    }

    /**
     * W6.3: a card for every simulator step this learner got wrong (front: the step; back: the right move and why),
     * so review starts with their own mistakes. Cards stay in the deck; a step mastered later simply comes back rarely.
     *
     * @return Collection<string, array{card: string, front: string, back: string, lesson: string, lesson_id: string, outcome: string|null, from: string}>
     */
    public static function mistakes(Enrolment $e, string $locale): Collection
    {
        $wrong = [];
        foreach (Attempt::query()->where('enrolment_id', $e->id)->whereNotNull('finished_at')->orderBy('finished_at')->get(['activity_id', 'result']) as $a) {
            foreach ((array) ($a->result['steps'] ?? []) as $step => $r) {
                if ((int) ($r['mistakes'] ?? 0) > 0) {
                    $wrong[$a->activity_id][(string) $step] = true;
                }
            }
        }
        $out = collect();
        if ($wrong === []) {
            return $out;
        }
        $sims = Activity::query()->whereIn('id', array_keys($wrong))->where('kind', Activity::SCENARIO)->get(['id', 'title', 'content']);
        foreach ($sims as $sim) {
            $content = ScenarioContent::localise((array) $sim->content, $locale);
            foreach ((array) ($content['steps'] ?? []) as $st) {
                if (! isset($wrong[$sim->id][$st['id'] ?? ''])) {
                    continue;
                }
                $right = match ($st['type'] ?? '') {
                    'choose' => (string) ($st['options'][$st['answer'] ?? 0] ?? ''),
                    'type' => (string) ($st['answers'][0] ?? ''),
                    default => (string) (array_slice((array) ($st['hints'] ?? []), -1)[0] ?? ''),
                };
                $key = "m:{$sim->id}:{$st['id']}";
                $out->put($key, ['card' => $key, 'front' => (string) $st['prompt'], 'back' => trim($right.' — '.(string) ($st['why'] ?? ''), ' —'),
                    'lesson' => $sim->title, 'lesson_id' => $sim->id, 'outcome' => $st['outcome'] ?? null, 'from' => 'mistake']);
            }
        }

        return $out;
    }

    /**
     * Today's review: cards due first, then a few new ones from finished lessons.
     *
     * @return array{due: list<array<string, mixed>>, new: list<array<string, mixed>>, stats: array<string, int>}
     */
    public static function session(Enrolment $e, string $locale, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now(self::TZ);
        $today = $now->setTimezone(self::TZ)->toDateString();
        $deck = self::deck($e, $locale);
        $states = FlashcardState::query()->where('enrolment_id', $e->id)->get()->keyBy('card');
        $due = $states->filter(fn (FlashcardState $s) => $s->due_on->toDateString() <= $today && $deck->has($s->card))->sortBy(fn ($s) => [$s->due_on->toDateString(), $s->box])
            ->take(self::SESSION)->map(fn (FlashcardState $s) => $deck[$s->card] + ['box' => $s->box])->values()->all();
        $finished = Attempt::query()->where('enrolment_id', $e->id)->where('completed', true)->whereIn('activity_id', $deck->pluck('lesson_id')->unique())->distinct()->pluck('activity_id')->all();
        $finished = [...$finished, ...$deck->where('from', 'mistake')->pluck('lesson_id')->unique()->all()]; // own mistakes are always ready (W6.3)
        $startedToday = $states->filter(fn (FlashcardState $s) => $s->created_at !== null && $s->created_at->setTimezone(self::TZ)->toDateString() === $today)->count();
        $room = max(0, min(self::NEW_PER_DAY - $startedToday, self::SESSION - count($due)));
        $new = $deck->filter(fn ($c) => ! $states->has($c['card']) && in_array($c['lesson_id'], $finished, true))->take($room)->map(fn ($c) => $c + ['box' => 0])->values()->all();

        return ['due' => $due, 'new' => $new, 'stats' => self::stats($e, $deck, $states, $now)];
    }

    /**
     * @param  Collection<string, mixed>  $deck
     * @param  Collection<string, FlashcardState>  $states
     * @return array<string, int>
     */
    private static function stats(Enrolment $e, Collection $deck, Collection $states, CarbonImmutable $now): array
    {
        $today = $now->setTimezone(self::TZ);
        $reviewedToday = FlashcardReview::query()->where('enrolment_id', $e->id)->where('reviewed_at', '>=', $today->startOfDay()->utc())->count();

        return ['total' => $deck->count(), 'learned' => $states->filter(fn ($s) => $s->box >= 3 && $deck->has($s->card))->count(),
            'due_today' => $states->filter(fn ($s) => $s->due_on->toDateString() <= $today->toDateString() && $deck->has($s->card))->count(),
            'reviewed_today' => $reviewedToday, 'xp_today' => min(self::XP_CAP, $reviewedToday)];
    }

    /**
     * Record reviews made on a phone or the web, oldest first. A review sent twice (same client id) is ignored.
     *
     * @param  list<array{client_id: string, card: string, grade: string, at?: string|null}>  $reviews
     * @return int how many were new
     */
    public static function review(Enrolment $e, array $reviews): int
    {
        $now = CarbonImmutable::now();
        usort($reviews, fn ($a, $b) => strcmp((string) ($a['at'] ?? ''), (string) ($b['at'] ?? '')));
        $n = 0;
        DB::transaction(function () use ($e, $reviews, $now, &$n): void {
            foreach ($reviews as $r) {
                if (FlashcardReview::query()->where('client_id', $r['client_id'])->exists()) {
                    continue;
                }
                $at = isset($r['at']) ? CarbonImmutable::parse($r['at']) : $now;
                $at = $at->gt($now) ? $now : $at;
                FlashcardReview::query()->create(['enrolment_id' => $e->id, 'client_id' => $r['client_id'], 'card' => $r['card'], 'grade' => $r['grade'], 'reviewed_at' => $at]);
                $s = FlashcardState::query()->where('enrolment_id', $e->id)->where('card', $r['card'])->lockForUpdate()->first()
                    ?? new FlashcardState(['enrolment_id' => $e->id, 'card' => $r['card'], 'box' => 0, 'reps' => 0, 'lapses' => 0]);
                $good = $r['grade'] === 'good';
                $s->box = $good ? min(count(self::INTERVALS) - 1, $s->box + 1) : 0;
                $s->reps++;
                $good || $s->lapses++;
                $s->due_on = Carbon::instance($at->setTimezone(self::TZ)->startOfDay()->addDays(self::INTERVALS[$s->box]));
                $s->last_reviewed_at = Carbon::instance($at);
                $s->save();
                $n++;
            }
        });

        return $n;
    }

    /**
     * Days (South African time) the learner reviewed, and the XP earned for reviewing (capped per day). For Rewards.
     *
     * @param  list<string>  $enrolmentIds
     * @return array<string, array{days: list<string>, xp: int}>
     */
    public static function activity(array $enrolmentIds): array
    {
        $rows = FlashcardReview::query()->whereIn('enrolment_id', $enrolmentIds)
            ->selectRaw("enrolment_id, (reviewed_at at time zone 'Africa/Johannesburg')::date as day, count(*) as n")->groupBy('enrolment_id', 'day')->toBase()->get();
        $out = [];
        foreach ($rows as $r) {
            $out[$r->enrolment_id]['days'][] = (string) $r->day;
            $out[$r->enrolment_id]['xp'] = ($out[$r->enrolment_id]['xp'] ?? 0) + min(self::XP_CAP, (int) $r->n);
        }

        return $out;
    }
}
