<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Assessment\AssessmentPlans;
use App\Learning\LessonStudio;
use App\Models\Activity;
use App\Models\Programme;
use App\Models\ProgrammeVersion;
use App\Programmes\CurriculumImport;
use App\Programmes\ProgrammeCatalogue;
use App\Programmes\ProgrammePresenter;
use App\Programmes\ProgrammeVersions;
use App\Tenancy\TenantContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Sprint C6c repair: a programme published from a curriculum import with "start fresh" (B2) went live with no content.
 * Published versions are frozen (QCTO audit trail), so the imported curriculum is not edited: if its outcomes use the
 * guide's numbering (TS-1.1), the same curriculum is published again as the next version, numbered by module
 * (TS-M1.1). Then the content comes across from the last version that had it, keeping its earlier outcome codes for the
 * expert-confirmed crosswalk. Cohorts on any earlier version keep theirs. Idempotent.
 */
final class ProgrammesCarryAcross extends Command
{
    protected $signature = 'programmes:carry-across {programme : The programme code, e.g. technical-support}
        {--from= : Bring content from this version number (e.g. 1), putting its originals back in place of untouched, unused copies}';

    protected $description = 'Bring a programme\'s content across to its published curriculum version (C6c repair).';

    public function handle(TenantContext $context, ProgrammeCatalogue $catalogue, ProgrammeVersions $versions): int
    {
        return $context->runAs(null, function () use ($catalogue, $versions): int {
            $programme = Programme::query()->where('code', (string) $this->argument('programme'))->first();
            $published = $programme?->published()->first();
            if (! $programme instanceof Programme || ! $published instanceof ProgrammeVersion) {
                $this->error('No published version for that programme.');

                return self::FAILURE;
            }
            DB::transaction(function () use ($programme, &$published, $versions): void {
                $published = $this->renumbered($programme, $published, $versions);
                $chosen = $this->option('from');
                $from = ProgrammeVersion::query()->where('programme_id', $programme->id)->where('id', '<>', $published->id)
                    ->when($chosen !== null, fn ($q) => $q->where('number', (int) $chosen))
                    ->whereExists(fn ($q) => $q->from('activities')->whereColumn('activities.programme_version_id', 'programme_versions.id'))
                    ->orderByDesc('number')->first();
                if ($chosen !== null && $from !== null) {
                    $this->preferOriginals($from, $published);
                }
                if ($from === null) {
                    $this->info('No earlier version with content: nothing to bring across.');

                    return;
                }
                $activities = LessonStudio::carryForward($from, $published);
                $tasks = AssessmentPlans::carryForward($from, $published);
                $this->info("Brought across from version {$from->number}: {$activities} simulators and lessons, {$tasks} assessment tasks.");
            });
            $catalogue->forgetList();
            $now = Activity::query()->where('programme_version_id', $published->id)->count();
            $waiting = Activity::query()->where('programme_version_id', $published->id)->whereNotNull('source_outcomes')->count();
            $this->info("Version {$published->number} now has {$now} simulators and lessons; {$waiting} wait for the crosswalk (HQ → Programme → Coverage).");

            return self::SUCCESS;
        }, platform: true);
    }

    /**
     * A curriculum import numbered like the guide (TS-1.1) is published again as the next version, numbered by module
     * (TS-M1.1): the frozen version itself is never edited.
     */
    private function renumbered(Programme $programme, ProgrammeVersion $version, ProgrammeVersions $versions): ProgrammeVersion
    {
        $pattern = '/^'.preg_quote($programme->prefix, '/').'-(\d+)\.(\d+)$/';
        if (($version->source['imported_from'] ?? null) === null
            || ! DB::table('outcomes')->where('programme_version_id', $version->id)->pluck('code')->contains(fn ($c) => preg_match($pattern, (string) $c) === 1)) {
            return $version; // not a curriculum import, or already numbered by module
        }
        $content = ProgrammePresenter::version($version);
        $n = 0;
        foreach ($content['duty_areas'] as $i => $area) {
            foreach ($area['outcomes'] as $k => $o) {
                if (preg_match($pattern, (string) $o['code'], $m) === 1) {
                    $content['duty_areas'][$i]['outcomes'][$k]['code'] = CurriculumImport::code($programme, (int) $m[1], (int) $m[2]);
                    $n++;
                }
            }
        }
        $draft = $versions->createDraft($programme, $content, ['imported_from' => $version->source['imported_from'], 'renumbered_from' => $version->number],
            null, "The curriculum of version {$version->number}, numbered by module ({$programme->prefix}-M1.1 …) so no code means two things.");
        $new = $versions->publish($draft);
        $this->info("Published version {$new->number}: the same curriculum, {$n} outcomes numbered by module ({$programme->prefix}-M1.1 …).");

        return $new;
    }

    /**
     * The originals of the chosen version go back in place of copies made from the content packs (13 Dec 2026: a
     * half-finished content load put fresh copies in). Only a copy nobody has edited and nothing refers to (no
     * attempts, reviews, sessions, tasks, presenters: any table pointing at activities) is replaced; the rest stay.
     */
    private function preferOriginals(ProgrammeVersion $from, ProgrammeVersion $to): void
    {
        $refs = collect(DB::select("SELECT tc.table_name AS t, kcu.column_name AS c FROM information_schema.table_constraints tc
            JOIN information_schema.key_column_usage kcu ON kcu.constraint_name = tc.constraint_name AND kcu.table_schema = tc.table_schema
            JOIN information_schema.constraint_column_usage ccu ON ccu.constraint_name = tc.constraint_name AND ccu.table_schema = tc.table_schema
            WHERE tc.constraint_type = 'FOREIGN KEY' AND ccu.table_name = 'activities' AND tc.table_name <> 'activity_outcomes'"))
            ->map(fn (object $r) => [(string) $r->t, (string) $r->c]);
        $originals = Activity::query()->where('programme_version_id', $from->id)->where('status', '<>', 'retired')->pluck('code')->flip();
        $replaced = 0;
        $kept = [];
        foreach (Activity::query()->where('programme_version_id', $to->id)->get() as $copy) {
            if (! $originals->has($copy->code)) {
                continue; // only in the newer content (e.g. TS-S28 to TS-S33): stays
            }
            $used = $refs->contains(fn (array $r) => DB::table($r[0])->where($r[1], $copy->id)->exists());
            if ($used || $copy->content_version > 1 || $copy->draft !== null) {
                $kept[] = $copy->code;

                continue;
            }
            DB::table('activity_outcomes')->where('activity_id', $copy->id)->delete();
            $copy->delete();
            $replaced++;
        }
        $this->info("Put back {$replaced} originals from version {$from->number} in place of untouched copies.".($kept === [] ? '' : ' Kept (edited or in use): '.implode(', ', $kept).'.'));
    }
}
