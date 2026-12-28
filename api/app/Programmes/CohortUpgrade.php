<?php

declare(strict_types=1);

namespace App\Programmes;

use App\Audit\AuditLogger;
use App\Learning\Progress;
use App\Models\Enrolment;
use App\Models\Programme;
use App\Models\ProgrammeVersion;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Every class follows the newest published version of its programme (Srini, 13 Dec 2026: "if update new version
 * should auto publish to every tenant"). It runs by itself when a version is published, and on every deploy.
 *
 * A class that has started learning moves too, and its learners keep what they did. Their records follow the same
 * lesson, simulator or assessment task in the new version, matched by code (TS-L04 is TS-L04 in every version):
 * runs, ratings, role-play turns, flashcards, class sessions, test sittings and assessor decisions.
 * One exception: a run an assessor judged stays on the version it was played on, because the decision's evidence
 * fingerprint includes it. The decision itself moves to the new task, so the learner stays competent.
 * Records of an item the new version no longer has stay where they are. Progress is worked out again afterwards.
 */
final class CohortUpgrade
{
    public function __construct(private readonly TenantContext $context, private readonly AuditLogger $audit) {}

    /** @return array{moved: list<string>, learners: int} the classes moved */
    public function toLatest(Programme $programme): array
    {
        $latest = $programme->published()->first();
        if ($latest === null) {
            return ['moved' => [], 'learners' => 0];
        }

        return $this->context->runAs(null, function () use ($programme, $latest): array {
            $out = ['moved' => [], 'learners' => 0];
            $cohorts = DB::table('cohorts')->where('programme_id', $programme->id)->where('programme_version_id', '<>', $latest->id)->whereNull('archived_at')->get(['id', 'name', 'programme_version_id']);
            foreach ($cohorts as $c) {
                $enrolments = DB::table('enrolments')->where('cohort_id', $c->id)->pluck('id')->all();
                DB::transaction(fn () => $this->move((string) $c->id, (string) $c->programme_version_id, $latest, $enrolments));
                Enrolment::query()->whereIn('id', $enrolments)->get()->each(fn (Enrolment $e) => $e->forceFill(['progress' => Progress::percent($e)])->save());
                $out['moved'][] = (string) $c->name;
                $out['learners'] += count($enrolments);
            }
            // Learners in no class (rare) follow too.
            DB::table('enrolments')->where('programme_id', $programme->id)->whereNull('cohort_id')->where('programme_version_id', '<>', $latest->id)->update(['programme_version_id' => $latest->id]);
            if ($out['moved'] !== []) {
                $this->audit->record('cohorts.moved_to_latest', $latest, null, ['programme' => $programme->code, 'version' => $latest->number, 'classes' => $out['moved'], 'learners' => $out['learners']]);
            }

            return $out;
        }, platform: true);
    }

    /** @param list<string> $enrolments */
    private function move(string $cohort, string $from, ProgrammeVersion $to, array $enrolments): void
    {
        $byCode = fn (string $table, string $version) => DB::table($table)->where('programme_version_id', $version)->pluck('id', 'code');
        $old = $byCode('activities', $from);
        $new = $byCode('activities', $to->id);
        $activities = $old->mapWithKeys(fn ($id, $code) => $new->has($code) ? [(string) $id => (string) $new[$code]] : [])->all();
        // PE-2c: the academy's own practical tasks move with its classes (copied to the new version once, same code).
        $tenant = DB::table('cohorts')->where('id', $cohort)->value('tenant_id');
        if ($tenant !== null) {
            foreach (DB::table('assessment_tasks')->where('programme_version_id', $from)->where('tenant_id', $tenant)->get() as $own) {
                if (! DB::table('assessment_tasks')->where('programme_version_id', $to->id)->where('code', $own->code)->exists()) {
                    DB::table('assessment_tasks')->insert(['id' => (string) Str::uuid(), 'programme_version_id' => $to->id] + array_diff_key((array) $own, ['id' => 1, 'programme_version_id' => 1]));
                }
            }
        }
        $oldTasks = $byCode('assessment_tasks', $from);
        $newTasks = $byCode('assessment_tasks', $to->id);
        $tasks = $oldTasks->mapWithKeys(fn ($id, $code) => $newTasks->has($code) ? [(string) $id => (string) $newTasks[$code]] : [])->all();

        DB::table('cohorts')->where('id', $cohort)->update(['programme_version_id' => $to->id, 'updated_at' => now()]);
        DB::table('enrolments')->where('cohort_id', $cohort)->update(['programme_version_id' => $to->id, 'updated_at' => now()]);
        if ($enrolments === []) {
            return;
        }
        $judged = DB::table('assessment_decisions')->whereIn('enrolment_id', $enrolments)->whereNotNull('attempt_id')->pluck('attempt_id')->all();
        foreach ($activities as $was => $now) {
            DB::table('attempts')->whereIn('enrolment_id', $enrolments)->where('activity_id', $was)->whereNotIn('id', $judged)->update(['activity_id' => $now]);
            foreach (['learner_ratings', 'roleplay_turns'] as $t) {
                DB::table($t)->whereIn('enrolment_id', $enrolments)->where('activity_id', $was)->update(['activity_id' => $now]);
            }
            DB::table('class_sessions')->where('cohort_id', $cohort)->where('activity_id', $was)->update(['activity_id' => $now]);
            // Flashcards are keyed "<lesson id>:<block>:<n>".
            if (preg_match('/^[0-9a-f-]{36}$/', $now) === 1) {
                foreach (['flashcard_states', 'flashcard_reviews'] as $t) {
                    DB::table($t)->whereIn('enrolment_id', $enrolments)->where('card', 'like', $was.':%')
                        ->update(['card' => DB::raw(DB::getPdo()->quote($now).' || substr(card, '.(strlen($was) + 1).')')]); // SEC-7: quoted, never pasted
                }
            }
        }
        foreach ($tasks as $was => $now) {
            foreach (['test_sittings', 'assessment_decisions', 'practical_records'] as $t) { // practical_records: PE-2c, so class work can still be signed off
                DB::table($t)->whereIn('enrolment_id', $enrolments)->where('assessment_task_id', $was)->update(['assessment_task_id' => $now]);
            }
            DB::table('attendance_sessions')->where('cohort_id', $cohort)->where('practical_task_id', $was)->update(['practical_task_id' => $now]);
            if ($tenant !== null) { // the academy's own checklist items follow the task (copied, so its other classes keep them)
                foreach (DB::table('practical_checklist_items')->where('tenant_id', $tenant)->where('assessment_task_id', $was)->whereNull('removed_at')->get() as $x) {
                    if (! DB::table('practical_checklist_items')->where('tenant_id', $tenant)->where('assessment_task_id', $now)->where('item', $x->item)->exists()) {
                        DB::table('practical_checklist_items')->insert(['id' => (string) Str::uuid(), 'assessment_task_id' => $now] + array_diff_key((array) $x, ['id' => 1, 'assessment_task_id' => 1]));
                    }
                }
            }
        }
    }

    /** After a version is published: called by ProgrammeVersions::publish. */
    public function afterPublish(ProgrammeVersion $version): void
    {
        $this->toLatest($version->programme);
    }
}
