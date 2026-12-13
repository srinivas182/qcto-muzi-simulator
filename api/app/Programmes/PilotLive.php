<?php

declare(strict_types=1);

namespace App\Programmes;

use App\Assessment\AssessmentPlans;
use App\Audit\AuditLogger;
use App\Learning\ActivityCatalogue;
use App\Learning\LessonStudio;
use App\Learning\ScenarioStudio;
use App\Models\Activity;
use App\Models\AssessmentTask;
use App\Models\Programme;
use App\Models\ProgrammeVersion;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Pilot go-live (Srini, 13 Dec 2026): "all existing lessons, simulators and quizzes can go live; the experts review
 * and come back, and we rebuild or modify". With a programme's pilot switch on:
 *  - every lesson and simulator of its published version is published, and knowledge tests are published without an
 *    expert's sign-off (they stay in the review queue: nothing is ever marked as reviewed on an expert's behalf);
 *  - its simulators may be offered on the academies' websites before an expert validates them;
 *  - content loaded later (content waves) goes live in the same way.
 * Turning it off stops new unreviewed content going live; what is live stays live.
 */
final class PilotLive
{
    public function __construct(
        private readonly ActivityCatalogue $catalogue,
        private readonly LessonStudio $lessons,
        private readonly ScenarioStudio $scenarios,
        private readonly AssessmentPlans $plans,
        private readonly AuditLogger $audit,
        private readonly TenantContext $context,
    ) {}

    /** Whether an item may go live before an expert's review: its programme is in pilot go-live. */
    public static function allows(Activity|AssessmentTask $item): bool
    {
        return (bool) DB::table('programmes')->join('programme_versions', 'programme_versions.programme_id', '=', 'programmes.id')
            ->where('programme_versions.id', $item->programme_version_id)->value('programmes.pilot_live');
    }

    /** @return array{lessons: int, simulators: int, tests: int, held: list<string>} */
    public function set(Programme $programme, bool $on, User $actor): array
    {
        $programme->forceFill(['pilot_live' => $on])->save();
        $result = $on ? $this->publishAll($programme, $actor) : ['lessons' => 0, 'simulators' => 0, 'tests' => 0, 'held' => []];
        $this->context->runAs(null, fn () => $this->audit->record('programmes.pilot_live', $programme, ['pilot_live' => [! $on, $on]],
            ['programme' => $programme->code] + $result, $actor), platform: true);

        return $result;
    }

    /**
     * Publishes everything in the programme's published version that is not live yet. A test whose questions are not
     * complete (a structural problem, not a missing review) is held and named, so HQ can fix it.
     *
     * @return array{lessons: int, simulators: int, tests: int, held: list<string>}
     */
    public function publishAll(Programme $programme, ?User $actor = null): array
    {
        return $this->context->runAs(null, function () use ($programme, $actor): array {
            $out = ['lessons' => 0, 'simulators' => 0, 'tests' => 0, 'held' => []];
            $version = $programme->published()->first();
            if (! $version instanceof ProgrammeVersion) {
                return $out;
            }
            // Only what is not live yet: HQ's unpublished edits to a live item stay edits until HQ publishes them.
            foreach (Activity::query()->where('programme_version_id', $version->id)->whereNotIn('status', [Activity::PUBLISHED, 'retired'])->get() as $a) {
                try {
                    if ($a->draft !== null && in_array($a->kind, [Activity::LESSON, Activity::SCENARIO], true)) {
                        // An AI draft (or edits): published through its studio, so its content goes live, not just its status.
                        $a->kind === Activity::SCENARIO ? $this->scenarios->publish($a, $actor ?? $this->publisher()) : $this->lessons->publish($a, $actor ?? $this->publisher());
                    } elseif ((array) $a->content !== []) {
                        $this->catalogue->publish($a, $actor);
                    } else {
                        continue; // nothing to show yet
                    }
                    $a->kind === Activity::SCENARIO ? $out['simulators']++ : $out['lessons']++;
                } catch (Throwable) {
                    $out['held'][] = $a->code;
                }
            }
            foreach (AssessmentTask::query()->where('programme_version_id', $version->id)->where('kind', 'test')->where('status', '<>', 'published')->where('status', '<>', 'retired')->get() as $t) {
                try {
                    $this->plans->publish($t, $actor);
                    $out['tests']++;
                } catch (Throwable) {
                    $out['held'][] = $t->code;
                }
            }

            return $out;
        }, platform: true);
    }

    /** Studio publishing records a person: without one (deploys, background jobs), the platform's first super admin. */
    private function publisher(): User
    {
        return User::query()->whereHas('roles', fn ($q) => $q->where('key', 'super_admin'))->orderBy('created_at')->firstOrFail();
    }
}
