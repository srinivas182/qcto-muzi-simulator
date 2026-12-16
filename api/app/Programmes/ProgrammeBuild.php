<?php

declare(strict_types=1);

namespace App\Programmes;

use App\Ai\AiUsage;
use App\Ai\Claude;
use App\Assessment\AssessmentPlans;
use App\Audit\AuditLogger;
use App\Avatar\AvatarVideos;
use App\Jobs\BuildProgrammeItem;
use App\Jobs\MakeAvatarVideo;
use App\Learning\ActivityCatalogue;
use App\Learning\LessonStudio;
use App\Learning\ScenarioStudio;
use App\Models\Activity;
use App\Models\AssessmentTask;
use App\Models\Programme;
use App\Models\ProgrammeVersion;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * B1 "Build a programme in one go": for every outcome of the published curriculum, the three things a learner needs,
 * in this order: an avatar video lesson, a hands-on simulator, and an assessment that tests the situations a worker
 * meets. HQ sees the plan, starts it once, watches it fill in, then reviews and publishes everything on one page.
 *
 * Nothing that exists is replaced. Every draft is an AI draft that a subject expert must review before it can be
 * published; "Publish reviewed" publishes only what an expert has signed off.
 */
final class ProgrammeBuild
{
    public const KINDS = ['lesson', 'simulator', 'assessment'];

    /** Questions in each outcome's assessment. */
    public const QUESTIONS = 6;

    public function __construct(
        private readonly ActivityCatalogue $catalogue,
        private readonly LessonStudio $lessons,
        private readonly ScenarioStudio $scenarios,
        private readonly AssessmentPlans $plans,
        private readonly AvatarVideos $avatar,
        private readonly AuditLogger $audit,
        private readonly TenantContext $context,
        private readonly AiUsage $usage,
        private readonly Claude $ai,
    ) {}

    /**
     * U4-1: what "Generate missing" would draft, its cost estimate in rand, and this month's AI spend and budget.
     *
     * @param  list<string>  $kinds
     * @param  list<string>|null  $outcomes  U4-2: only these outcomes (one topic)
     * @return array{counts: array<string, int>, estimate: array{items: int, zar: float}, month: array{spent: float, budget: float|null, left: float|null, calls: int}, ai: bool}
     */
    public function estimate(Programme $programme, array $kinds, ?array $outcomes = null): array
    {
        $counts = array_fill_keys($kinds, 0);
        foreach ($this->board($programme)['outcomes'] as $o) {
            if ($outcomes !== null && ! in_array($o['code'], $outcomes, true)) {
                continue;
            }
            foreach ($kinds as $k) {
                $o[$k] === null && $counts[$k]++;
            }
        }

        return ['counts' => $counts, 'estimate' => AiUsage::estimate($counts), 'month' => $this->usage->month(), 'ai' => $this->ai->configured()];
    }

    public static function key(string $programmeId): string
    {
        return "programme-build:{$programmeId}";
    }

    /**
     * Every outcome with its lesson, simulator and assessment (what exists, its state), in curriculum order.
     *
     * @return array{version: int|null, outcomes: list<array<string, mixed>>, missing: array<string, int>, progress: array<string, mixed>|null, avatar: bool}
     */
    public function board(Programme $programme): array
    {
        return $this->context->runAs(null, function () use ($programme): array {
            $version = $programme->published()->first();
            if (! $version instanceof ProgrammeVersion) {
                return ['version' => null, 'outcomes' => [], 'missing' => ['lesson' => 0, 'simulator' => 0, 'assessment' => 0], 'progress' => null, 'avatar' => $this->avatar->configured()];
            }
            $outcomes = DB::table('outcomes')->join('duty_areas', 'duty_areas.id', '=', 'outcomes.duty_area_id')->where('outcomes.programme_version_id', $version->id)
                ->orderBy('duty_areas.number')->orderBy('outcomes.position')->get(['outcomes.code', 'outcomes.statement', 'outcomes.plain_words', 'duty_areas.number as area', 'duty_areas.title as area_title']);
            $links = DB::table('activity_outcomes')->join('activities', 'activities.id', '=', 'activity_outcomes.activity_id')->where('activities.programme_version_id', $version->id)
                ->orderBy('activities.code')->get(['activity_outcomes.outcome_code', 'activities.id', 'activities.code', 'activities.title', 'activities.kind', 'activities.status', 'activities.draft', 'activities.content']);
            $tests = AssessmentTask::query()->where('programme_version_id', $version->id)->where('kind', 'test')->orderBy('code')->get();
            $missing = ['lesson' => 0, 'simulator' => 0, 'assessment' => 0];
            $rows = [];
            foreach ($outcomes as $o) {
                $lesson = $links->first(fn ($l) => $l->outcome_code === $o->code && $l->kind === Activity::LESSON);
                $sim = $links->first(fn ($l) => $l->outcome_code === $o->code && $l->kind === Activity::SCENARIO);
                $test = $tests->first(fn (AssessmentTask $t) => in_array($o->code, $t->outcomeCodes(), true));
                foreach (['lesson' => $lesson, 'simulator' => $sim, 'assessment' => $test] as $k => $v) {
                    $v === null && $missing[$k]++;
                }
                $rows[] = [
                    'code' => $o->code, 'statement' => $o->statement, 'plain_words' => $o->plain_words, 'area' => (int) $o->area, 'area_title' => $o->area_title,
                    'lesson' => $lesson ? self::item($lesson->id, $lesson->code, $lesson->title, $lesson->status, $lesson->draft, $lesson->content) : null,
                    'simulator' => $sim ? self::item($sim->id, $sim->code, $sim->title, $sim->status, $sim->draft, $sim->content) : null,
                    'assessment' => $test ? self::item($test->id, $test->code, $test->title, $test->status, $test->draft, null) : null,
                ];
            }

            /** @var array<string, mixed>|null $progress */
            $progress = Cache::get(self::key($programme->id));

            return ['version' => $version->number, 'outcomes' => $rows, 'missing' => $missing, 'progress' => $progress, 'avatar' => $this->avatar->configured()];
        }, platform: true);
    }

    /**
     * Queues the missing items, one at a time (so the AI isn't overloaded), simulator before lesson so the lesson can
     * end with a "Try it" link to it.
     *
     * @param  list<string>  $kinds
     * @param  list<string>|null  $outcomes  U4-2: only these outcomes (one topic, from the topic editor)
     * @return array<string, mixed>
     */
    public function start(Programme $programme, array $kinds, User $actor, bool $videos = true, ?array $outcomes = null): array
    {
        $running = Cache::get(self::key($programme->id));
        if (is_array($running) && ($running['status'] ?? '') === 'running' && Carbon::parse($running['at'] ?? now())->diffInMinutes(now()) < 30) {
            throw ValidationException::withMessages(['build' => 'A build is already running for this programme.']);
        }
        // U4-1: the AI key first, and the cost within this month's budget (when HQ set one).
        $plan = $this->estimate($programme, $kinds, $outcomes);
        if (! $plan['ai']) {
            throw ValidationException::withMessages(['build' => 'Add the AI key in HQ → Integrations first.']);
        }
        if ($plan['month']['left'] !== null && $plan['estimate']['zar'] > $plan['month']['left']) {
            throw ValidationException::withMessages(['build' => sprintf('Not enough AI budget left this month: this needs about R%.2f and R%.2f is left. Raise the monthly budget, or generate fewer kinds.', $plan['estimate']['zar'], $plan['month']['left'])]);
        }
        $board = $this->board($programme);
        $order = ['simulator', 'lesson', 'assessment'];
        $items = [];
        foreach ($board['outcomes'] as $o) {
            if ($outcomes !== null && ! in_array($o['code'], $outcomes, true)) {
                continue;
            }
            foreach ($order as $k) {
                if (in_array($k, $kinds, true) && $o[$k] === null) {
                    $items[] = ['outcome' => $o['code'], 'kind' => $k, 'status' => 'queued', 'code' => null];
                }
            }
        }
        if ($items === []) {
            throw ValidationException::withMessages(['build' => 'Everything you chose already exists for every outcome.']);
        }
        $state = ['status' => 'running', 'total' => count($items), 'done' => 0, 'failed' => 0, 'items' => $items, 'at' => now()->toIso8601String(), 'by' => $actor->name, 'videos' => $videos];
        Cache::put(self::key($programme->id), $state, now()->addDays(3));
        $this->context->runAs(null, fn () => $this->audit->record('programmes.build_started', $programme, null, ['items' => count($items), 'kinds' => $kinds], $actor), platform: true);
        Bus::chain(array_map(fn (array $i) => new BuildProgrammeItem($programme->id, $i['outcome'], $i['kind'], $actor->id, $videos), $items))->dispatch();

        return $state;
    }

    /** One item of the plan; any failure is recorded and the build carries on with the next. */
    public function make(Programme $programme, string $outcome, string $kind, User $actor, bool $videos = true): void
    {
        $code = null;
        $ok = true;
        try {
            $code = $this->context->runAs(null, fn () => match ($kind) {
                'simulator' => $this->simulator($programme, $outcome, $actor),
                'lesson' => $this->lesson($programme, $outcome, $actor, $videos),
                default => $this->assessment($programme, $outcome, $actor),
            }, platform: true);
        } catch (Throwable $e) {
            report($e);
            $ok = false;
        }
        // Pilot go-live (launch): what was just drafted goes live now; the experts review it afterwards.
        if ($ok && $programme->refresh()->pilot_live) {
            app(PilotLive::class)->publishAll($programme);
        }
        $state = Cache::get(self::key($programme->id));
        if (! is_array($state)) {
            return;
        }
        foreach ($state['items'] as &$i) {
            if ($i['outcome'] === $outcome && $i['kind'] === $kind && $i['status'] === 'queued') {
                $i['status'] = $ok ? 'done' : 'failed';
                $i['code'] = $code;
                break;
            }
        }
        unset($i);
        $state['done'] += $ok ? 1 : 0;
        $state['failed'] += $ok ? 0 : 1;
        if ($state['total'] <= $state['done'] + $state['failed']) {
            $state['status'] = $state['failed'] === 0 ? 'done' : 'partial';
        }
        Cache::put(self::key($programme->id), $state, now()->addDays(3));
    }

    private function outcome(ProgrammeVersion $version, string $code): object
    {
        $o = DB::table('outcomes')->where('programme_version_id', $version->id)->where('code', $code)->first(['code', 'statement', 'plain_words']);
        if ($o === null) {
            throw ValidationException::withMessages(['outcome' => "{$code} is not in the published curriculum."]);
        }

        return $o;
    }

    private function simulator(Programme $programme, string $code, User $actor): string
    {
        $o = $this->outcome($programme->published()->firstOrFail(), $code);
        $a = $this->scenarios->fromDescription($programme, "A realistic job that practises this outcome hands-on: {$o->statement}"
            .($o->plain_words ? " (In plain words: {$o->plain_words})" : '')
            .'. A real South African customer or workplace, a clear fault or task, safe working steps, and a check at the end.', $actor, $code);

        return $a->code;
    }

    private function lesson(Programme $programme, string $code, User $actor, bool $videos = true): string
    {
        $version = $programme->published()->firstOrFail();
        $o = $this->outcome($version, $code);
        $a = $this->catalogue->create($version, ['kind' => Activity::LESSON, 'code' => $this->nextCode($version, $programme), 'title' => Str::limit((string) ($o->plain_words ?: $o->statement), 140, ''), 'summary' => Str::limit((string) $o->statement, 480, '…'), 'weight' => 1], [$code], $actor);
        $a = $this->lessons->aiDraft($a, $actor);
        // The presenter video, made in the background when the avatar service is set up and HQ asked for videos now
        // (B2: or later, per lesson in Studio, once the expert has reviewed the script).
        if ($videos && $this->avatar->configured()) {
            $block = collect(LessonStudio::draftOf($a)['blocks'])->firstWhere('type', 'avatar');
            if (is_array($block)) {
                // Marked as being made at once, so "with presenter videos" on Launch does not start a second one.
                Cache::put(MakeAvatarVideo::statusKey($a->id, (string) $block['id']), ['status' => 'making', 'at' => now()->toIso8601String()], now()->addDays(7));
                MakeAvatarVideo::dispatch($a->id, (string) $block['id'], $actor->id);
            }
        }

        return $a->code;
    }

    private function assessment(Programme $programme, string $code, User $actor): string
    {
        $version = $programme->published()->firstOrFail();
        $o = $this->outcome($version, $code);
        $task = $this->plans->create($version, ['title' => Str::limit("Check {$code}: ".($o->plain_words ?: $o->statement), 190, ''), 'component' => 'knowledge', 'kind' => 'test'], [$code], $actor);

        return $this->plans->aiDraft($task, self::QUESTIONS, $actor)->code;
    }

    private function nextCode(ProgrammeVersion $version, Programme $programme): string
    {
        $n = Activity::query()->where('programme_version_id', $version->id)->where('kind', Activity::LESSON)->count() + 1;
        do {
            $code = sprintf('%s-L%02d', $programme->prefix, $n++);
        } while (Activity::query()->where('programme_version_id', $version->id)->where('code', $code)->exists());

        return $code;
    }

    /**
     * Publishes every item of the programme that a subject expert has reviewed in English and is not live yet.
     *
     * @return array{published: list<string>, waiting: int}
     */
    public function publishReviewed(Programme $programme, User $actor): array
    {
        $board = $this->board($programme);
        $published = [];
        $waiting = 0;
        $seen = [];
        foreach ($board['outcomes'] as $o) {
            foreach (self::KINDS as $k) {
                $item = $o[$k];
                if ($item === null || isset($seen[$item['id']]) || $item['status'] === 'published' && ! $item['changed']) {
                    continue;
                }
                $seen[$item['id']] = true;
                if (! $item['reviewed']) {
                    $waiting++;

                    continue;
                }
                try {
                    $this->context->runAs(null, function () use ($k, $item, $actor): void {
                        if ($k === 'assessment') {
                            $this->plans->publish(AssessmentTask::query()->findOrFail($item['id']), $actor);
                        } elseif ($k === 'lesson') {
                            $this->lessons->publish(Activity::query()->findOrFail($item['id']), $actor);
                        } else {
                            $this->scenarios->publish(Activity::query()->findOrFail($item['id']), $actor);
                        }
                    }, platform: true);
                    $published[] = $item['code'];
                } catch (Throwable $e) {
                    report($e);
                    $waiting++;
                }
            }
        }

        return ['published' => $published, 'waiting' => $waiting];
    }

    /**
     * @return array{id: string, code: string, title: string, status: string, ai: bool, reviewed: bool, changed: bool}
     */
    private static function item(string $id, string $code, string $title, string $status, mixed $draft, mixed $content): array
    {
        $d = is_string($draft) ? json_decode($draft, true) : (array) ($draft ?? []);
        $c = is_string($content) ? json_decode($content, true) : (array) ($content ?? []);
        $review = (array) (($d ?: $c)['review']['en'] ?? []);

        return [
            'id' => $id, 'code' => $code, 'title' => $title, 'status' => $status, 'changed' => ! empty($d) && empty($d['live']), // a pilot's "live" review copy is not a change
            'ai' => ($review['ai'] ?? false) === true, 'reviewed' => isset($review['by']),
        ];
    }
}
