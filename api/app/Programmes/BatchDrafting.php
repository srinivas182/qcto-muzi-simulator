<?php

declare(strict_types=1);

namespace App\Programmes;

use App\Assessment\AssessmentPlans;
use App\Learning\ActivityCatalogue;
use App\Learning\LessonStudio;
use App\Learning\ScenarioStudio;
use App\Models\Activity;
use App\Models\AssessmentTask;
use App\Models\Programme;
use App\Models\ProgrammeVersion;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Batch AI drafting per duty area (Sprint 6.4): fill the gaps on the production board in one go.
 *
 * For a duty area of the published version it drafts what is missing:
 * - a lesson for each outcome with none;
 * - one scenario in the chosen scene for the duty area, if none practises any of its outcomes;
 * - a knowledge test with questions on its outcomes, if none tests them.
 *
 * Nothing that exists is touched. Every draft is marked as an AI draft and needs an SME's review before it can
 * be published (decision 1). Each part is tried on its own, so one failed AI call does not lose the rest, and
 * progress is kept for the board to show.
 */
final class BatchDrafting
{
    public const QUESTIONS_PER_OUTCOME = 4;

    public const MAX_QUESTIONS = 40;

    public function __construct(
        private readonly ActivityCatalogue $catalogue,
        private readonly LessonStudio $lessons,
        private readonly ScenarioStudio $scenarios,
        private readonly AssessmentPlans $plans,
        private readonly TenantContext $context,
    ) {}

    public static function key(string $programmeId, string $dutyAreaId): string
    {
        return "batch-draft:{$programmeId}:{$dutyAreaId}";
    }

    /** @return array{status: string, made: list<string>, failed: list<string>, at: string}|null */
    public static function progress(string $programmeId, string $dutyAreaId): ?array
    {
        /** @var array{status: string, made: list<string>, failed: list<string>, at: string}|null */
        return Cache::get(self::key($programmeId, $dutyAreaId));
    }

    /** The scene a duty area's simulator should use (config content.scenes), or null if none is set. */
    public static function sceneFor(string $programmeCode, string $dutyAreaTitle): ?string
    {
        $cfg = (array) config("content.scenes.{$programmeCode}", []);
        foreach ((array) ($cfg['by_title'] ?? []) as $word => $scene) {
            if (str_contains(mb_strtolower($dutyAreaTitle), (string) $word)) {
                return (string) $scene;
            }
        }

        return isset($cfg['default']) ? (string) $cfg['default'] : null;
    }

    /**
     * What a duty area is missing, without calling the AI: the outcomes needing a lesson, and whether it needs a
     * scenario and a test. AI calls = lessons + scenario + test.
     *
     * @return array{lessons: list<string>, scenario: bool, questions: bool}
     */
    public function plan(Programme $programme, string $dutyAreaId): array
    {
        return $this->context->runAs(null, function () use ($programme, $dutyAreaId): array {
            $version = $programme->published()->firstOrFail();
            $codes = DB::table('outcomes')->where('programme_version_id', $version->id)->where('duty_area_id', $dutyAreaId)->orderBy('position')->pluck('code')->all();
            $linked = DB::table('activity_outcomes')->join('activities', 'activities.id', '=', 'activity_outcomes.activity_id')
                ->where('activities.programme_version_id', $version->id)->whereIn('outcome_code', $codes)->get(['activities.kind', 'outcome_code']);
            $tested = AssessmentTask::query()->where('programme_version_id', $version->id)->where('kind', 'test')->get()
                ->contains(fn (AssessmentTask $t) => array_intersect($t->outcomeCodes(), $codes) !== []);

            return [
                'lessons' => array_values(array_filter($codes, fn ($c) => $linked->where('kind', Activity::LESSON)->where('outcome_code', $c)->isEmpty())),
                'scenario' => $codes !== [] && $linked->where('kind', Activity::SCENARIO)->isEmpty(),
                'questions' => $codes !== [] && ! $tested,
            ];
        }, platform: true);
    }

    /** @return array{status: string, made: list<string>, failed: list<string>, at: string} */
    public function run(Programme $programme, string $dutyAreaId, ?string $scene, User $actor): array
    {
        return $this->context->runAs(null, function () use ($programme, $dutyAreaId, $scene, $actor): array {
            $version = $programme->published()->firstOrFail();
            $area = DB::table('duty_areas')->where('programme_version_id', $version->id)->where('id', $dutyAreaId)->first(['id', 'number', 'title']);
            $outcomes = DB::table('outcomes')->where('programme_version_id', $version->id)->where('duty_area_id', $dutyAreaId)->orderBy('position')->get(['code', 'statement', 'plain_words']);
            $state = ['status' => 'running', 'made' => [], 'failed' => [], 'at' => now()->toIso8601String()];
            $save = function () use (&$state, $programme, $dutyAreaId): void {
                Cache::put(self::key($programme->id, $dutyAreaId), $state, now()->addDay());
            };
            $save();
            if ($area === null || $outcomes->isEmpty()) {
                $state['status'] = 'done';
                $save();

                return $state;
            }
            $codes = $outcomes->pluck('code')->all();
            $linked = DB::table('activity_outcomes')->join('activities', 'activities.id', '=', 'activity_outcomes.activity_id')
                ->where('activities.programme_version_id', $version->id)->whereIn('outcome_code', $codes)->get(['activities.kind', 'outcome_code']);
            $attempt = function (string $what, callable $make) use (&$state, $save): void {
                try {
                    $made = $make();
                    $made !== null && $state['made'][] = $made;
                } catch (Throwable $e) {
                    report($e);
                    $state['failed'][] = $what;
                }
                $save();
            };

            foreach ($outcomes as $o) {
                if ($linked->where('kind', Activity::LESSON)->where('outcome_code', $o->code)->isEmpty()) {
                    $attempt($o->code.' lesson', function () use ($version, $programme, $o, $actor): string {
                        $a = $this->catalogue->create($version, ['kind' => Activity::LESSON, 'code' => $this->code($version, $programme, 'L'), 'title' => Str::limit((string) ($o->plain_words ?: $o->statement), 140, ''), 'summary' => Str::limit((string) $o->statement, 480, '…'), 'weight' => 1], [$o->code], $actor);

                        return $this->lessons->aiDraft($a, $actor)->code;
                    });
                }
            }
            if ($scene !== null && $linked->where('kind', Activity::SCENARIO)->isEmpty()) {
                $attempt('scenario', function () use ($version, $programme, $area, $codes, $scene, $actor): string {
                    $a = $this->catalogue->create($version, ['kind' => Activity::SCENARIO, 'code' => $this->code($version, $programme, 'S'), 'title' => Str::limit("Real job: {$area->title}", 140, ''), 'summary' => "Practise duty area {$area->number} on the job.", 'weight' => 2, 'minutes' => 12], $codes, $actor);

                    return $this->scenarios->aiDraft($a, $scene, $actor)->code;
                });
            }
            $tested = AssessmentTask::query()->where('programme_version_id', $version->id)->where('kind', 'test')->get()
                ->contains(fn (AssessmentTask $t) => array_intersect($t->outcomeCodes(), $codes) !== []);
            if (! $tested) {
                $attempt('questions', function () use ($version, $area, $codes, $actor): string {
                    $task = $this->plans->create($version, ['title' => Str::limit("Duty area {$area->number}: {$area->title}", 190, ''), 'component' => 'knowledge', 'kind' => 'test'], $codes, $actor);

                    return $this->plans->aiDraft($task, min(self::MAX_QUESTIONS, self::QUESTIONS_PER_OUTCOME * count($codes)), $actor)->code;
                });
            }
            $state['status'] = $state['failed'] === [] ? 'done' : 'partial';
            $save();

            return $state;
        }, platform: true);
    }

    private function code(ProgrammeVersion $version, Programme $programme, string $letter): string
    {
        $n = Activity::query()->where('programme_version_id', $version->id)->where('kind', $letter === 'S' ? Activity::SCENARIO : Activity::LESSON)->count() + 1;
        do {
            $code = sprintf('%s-%s%02d', $programme->prefix, $letter, $n++);
        } while (Activity::query()->where('programme_version_id', $version->id)->where('code', $code)->exists());

        return $code;
    }
}
