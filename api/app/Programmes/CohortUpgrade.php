<?php

declare(strict_types=1);

namespace App\Programmes;

use App\Audit\AuditLogger;
use App\Models\Programme;
use App\Models\ProgrammeVersion;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * 13 Dec 2026: classes that have not started learning move to the newest published version of their programme.
 * A class enrolled on version 1 kept seeing version 1 after versions 2 and 3 were published (with the curriculum,
 * the new lessons and the presenter videos). A class whose learners have any learning record (a simulator run, a
 * test, an assessor's decision, flashcards, a logbook...) stays where it is: those records belong to that version.
 */
final class CohortUpgrade
{
    /** Records that belong to the content of a version: any one of them keeps the class on its version. */
    public const LEARNING = ['attempts', 'test_sittings', 'assessment_decisions', 'practice_runs', 'flashcard_states', 'flashcard_reviews',
        'logbook_entries', 'rush_scores', 'roleplay_turns', 'unit_badges', 'learner_ratings', 'checklist_shares', 'moderations'];

    public function __construct(private readonly TenantContext $context, private readonly AuditLogger $audit) {}

    /** @return array{moved: list<string>, learners: int, kept: list<string>} the classes moved, and those that stay */
    public function toLatest(Programme $programme): array
    {
        $latest = $programme->published()->first();
        if ($latest === null) {
            return ['moved' => [], 'learners' => 0, 'kept' => []];
        }

        return $this->context->runAs(null, function () use ($programme, $latest): array {
            $out = ['moved' => [], 'learners' => 0, 'kept' => []];
            $cohorts = DB::table('cohorts')->where('programme_id', $programme->id)->where('programme_version_id', '<>', $latest->id)->whereNull('archived_at')->get(['id', 'name', 'tenant_id']);
            foreach ($cohorts as $c) {
                $enrolments = DB::table('enrolments')->where('cohort_id', $c->id)->pluck('id')->all();
                $started = $enrolments !== [] && collect(self::LEARNING)->contains(fn (string $t) => DB::table($t)->whereIn('enrolment_id', $enrolments)->exists());
                if ($started) {
                    $out['kept'][] = (string) $c->name;

                    continue;
                }
                DB::transaction(function () use ($c, $latest): void {
                    DB::table('cohorts')->where('id', $c->id)->update(['programme_version_id' => $latest->id, 'updated_at' => now()]);
                    DB::table('enrolments')->where('cohort_id', $c->id)->update(['programme_version_id' => $latest->id, 'updated_at' => now()]);
                });
                $out['moved'][] = (string) $c->name;
                $out['learners'] += count($enrolments);
            }
            if ($out['moved'] !== []) {
                $this->audit->record('cohorts.moved_to_latest', $latest, null, ['programme' => $programme->code, 'version' => $latest->number, 'classes' => $out['moved'], 'learners' => $out['learners']]);
            }

            return $out;
        }, platform: true);
    }

    /** After a version is published: called by ProgrammeVersions::publish. */
    public function afterPublish(ProgrammeVersion $version): void
    {
        $this->toLatest($version->programme);
    }
}
