<?php

declare(strict_types=1);

namespace App\Programmes;

use App\Ai\Claude;
use App\Audit\AuditLogger;
use App\Models\Activity;
use App\Models\AssessmentTask;
use App\Models\Outcome;
use App\Models\OutcomeCoverage;
use App\Models\OutcomeCrosswalk;
use App\Models\Programme;
use App\Models\ProgrammeVersion;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Sprint C6c: moving a programme's content onto a new outcome framework (an imported curriculum).
 *
 * Content always comes across to a newly published version (LessonStudio/AssessmentPlans::carryForward). Links to
 * outcomes the new version has are kept; the other codes stay on the copy as "source outcomes", so nothing is lost.
 * The crosswalk then says which new outcomes each earlier one serves: the AI proposes, an expert confirms, and only
 * confirmed entries link content (and so the coverage map). Rejecting removes only the links that came from it.
 */
final class Crosswalk
{
    public function __construct(private readonly Claude $ai, private readonly AuditLogger $audit, private readonly TenantContext $context) {}

    /**
     * The outcomes of a version that content tagged with these codes should link to: the codes the version has, and
     * the curriculum outcomes that confirmed crosswalk entries map them to.
     *
     * @param  list<string>  $codes
     * @return list<string>
     */
    public static function linksFor(ProgrammeVersion $version, array $codes): array
    {
        if ($codes === []) {
            return [];
        }
        $have = Outcome::query()->where('programme_version_id', $version->id)->pluck('code')->flip();
        $mapped = OutcomeCrosswalk::query()->where('programme_id', $version->programme_id)->whereIn('status', OutcomeCrosswalk::LINKING)
            ->whereIn('from_code', $codes)->pluck('to_code')->all();
        $links = array_values(array_unique(array_filter(array_merge($codes, $mapped), fn (string $c) => $have->has($c))));
        sort($links);

        return $links;
    }

    /**
     * The codes this version does not have (kept on the copy as source outcomes), or null when it has them all.
     *
     * @param  list<string>  $codes
     * @return list<string>|null
     */
    public static function sourcesFor(ProgrammeVersion $version, array $codes): ?array
    {
        $have = Outcome::query()->where('programme_version_id', $version->id)->whereIn('code', $codes)->pluck('code')->all();
        $missing = array_values(array_diff(array_unique($codes), $have));
        sort($missing);

        return $missing === [] ? null : $missing;
    }

    /** Coverage rows for the version's live links (a simulator or lesson that came across and is now linked). */
    public static function syncCoverage(ProgrammeVersion $version): void
    {
        $rows = DB::table('activity_outcomes')->join('activities', 'activities.id', '=', 'activity_outcomes.activity_id')
            ->where('activities.programme_version_id', $version->id)->where('activities.status', Activity::PUBLISHED)
            ->get(['activity_outcomes.outcome_code', 'activities.kind', 'activities.title']);
        foreach ($rows as $r) {
            $channel = $r->kind === Activity::SCENARIO ? 'simulator' : 'course';
            OutcomeCoverage::query()->firstOrCreate(['programme_id' => $version->programme_id, 'outcome_code' => $r->outcome_code, 'channel' => $channel],
                ['status' => 'linked', 'title' => $r->title]);
        }
    }

    /**
     * The crosswalk for HQ: each earlier outcome the live content still carries, how many items carry it, its statement
     * (from the version it came from), and its proposed or confirmed links; plus the curriculum outcomes to choose from.
     *
     * @return array<string, mixed>
     */
    public function view(Programme $programme): array
    {
        $version = $this->published($programme);
        $carried = $this->carried($version);
        $statements = $this->earlierStatements($programme, $version, array_keys($carried));
        $outcomes = DB::table('outcomes')->where('outcomes.programme_version_id', $version->id)->join('duty_areas', 'duty_areas.id', '=', 'outcomes.duty_area_id')
            ->orderBy('duty_areas.number')->orderBy('outcomes.position')->get(['outcomes.code', 'outcomes.statement', 'duty_areas.title as area'])
            ->map(fn (object $o) => ['code' => (string) $o->code, 'statement' => (string) $o->statement, 'area' => (string) $o->area]);
        $titles = $outcomes->pluck('statement', 'code');
        $rows = OutcomeCrosswalk::query()->where('programme_id', $programme->id)->whereIn('from_code', array_keys($carried))->orderBy('to_code')->get()->groupBy('from_code');
        $sources = [];
        foreach ($carried as $code => $items) {
            $sources[] = ['code' => $code, 'statement' => $statements[$code] ?? null, 'items' => $items,
                'links' => ($rows[$code] ?? collect())->map(fn (OutcomeCrosswalk $r) => ['to' => $r->to_code, 'statement' => $titles[$r->to_code] ?? null,
                    'status' => $r->status, 'reason' => $r->reason])->values()->all()];
        }

        return [
            'sources' => $sources,
            'outcomes' => $outcomes->values()->all(),
            'unconfirmed' => count(array_filter($sources, fn (array $s) => ! in_array(OutcomeCrosswalk::CONFIRMED, array_column($s['links'], 'status'), true))),
        ];
    }

    /**
     * U2-4e: applies the links MCS drew for this programme (CrosswalkMaps) to every earlier outcome that links nothing
     * yet, so content links at launch without an AI key. Each is marked "linked by MCS, awaiting an expert"; an
     * expert's decision (confirmed or removed) is never overwritten.
     */
    public function applyBuiltIn(Programme $programme, ?User $actor = null): int
    {
        if (! isset(CrosswalkMaps::MAPS[$programme->code])) {
            return 0;
        }
        $version = $this->published($programme);
        $view = $this->view($programme);
        $codes = array_column($view['outcomes'], 'code');
        $n = 0;
        DB::transaction(function () use ($programme, $version, $view, $codes, &$n): void {
            foreach ($view['sources'] as $s) {
                $linking = array_filter($s['links'], fn (array $l) => in_array($l['status'], OutcomeCrosswalk::LINKING, true));
                if ($linking !== []) {
                    // Content loaded since (a new wave on deploy) carries this outcome too: link it the same way.
                    foreach ($linking as $l) {
                        $this->link($version, $s['code'], $l['to']);
                    }

                    continue;
                }
                foreach (CrosswalkMaps::targets($programme->code, $s['code'], $codes) as $to) {
                    $row = OutcomeCrosswalk::query()->firstOrNew(['programme_id' => $programme->id, 'from_code' => $s['code'], 'to_code' => $to]);
                    if ($row->exists && $row->status !== OutcomeCrosswalk::PROPOSED) {
                        continue;
                    }
                    $row->fill(['status' => OutcomeCrosswalk::MCS, 'reason' => CrosswalkMaps::REASON])->save();
                    $this->link($version, $s['code'], $to);
                    $n++;
                }
            }
        });
        $n > 0 && $this->record('programmes.crosswalk_mcs_linked', $programme, ['links' => $n], $actor);

        return $n;
    }

    /** The AI proposes links for every earlier outcome without a confirmed one. Only outcome statements are sent. */
    public function propose(Programme $programme, User $actor): int
    {
        if (! $this->ai->configured()) {
            throw ValidationException::withMessages(['crosswalk' => 'Add the AI key in HQ → Integrations first: the AI proposes the links for an expert to confirm.']);
        }
        $view = $this->view($programme);
        $open = array_values(array_filter($view['sources'], fn (array $s) => ! in_array(OutcomeCrosswalk::CONFIRMED, array_column($s['links'], 'status'), true)));
        if ($open === []) {
            return 0;
        }
        $valid = array_flip(array_column($view['outcomes'], 'code'));
        $prompt = "Earlier outcomes (what the simulators and lessons practise):\n"
            .implode("\n", array_map(fn (array $s) => "{$s['code']}: ".($s['statement'] ?? '(no statement)'), $open))
            ."\n\nCurriculum outcomes:\n".implode("\n", array_map(fn (array $o) => "{$o['code']} ({$o['area']}): {$o['statement']}", $view['outcomes']))
            ."\n\nFor each earlier outcome, list the curriculum outcomes it genuinely serves (0 to 4), with one short reason. "
            .'Answer as JSON: {"links":[{"from":"code","to":["code"],"why":"one short sentence"}]}. Use only codes listed above; do not stretch a match.';
        try {
            $data = $this->ai->json('You map South African QCTO occupational outcomes between two frameworks for a training provider. Be strict: a link means the work practised clearly builds that outcome.', $prompt, 6000);
        } catch (Throwable) {
            throw ValidationException::withMessages(['crosswalk' => 'The AI could not propose links just now. Try again in a minute, or add the links by hand.']);
        }
        $from = array_flip(array_column($open, 'code'));
        $n = 0;
        DB::transaction(function () use ($programme, $data, $from, $valid, &$n): void {
            OutcomeCrosswalk::query()->where('programme_id', $programme->id)->whereIn('from_code', array_keys($from))->where('status', OutcomeCrosswalk::PROPOSED)->delete();
            foreach ((array) ($data['links'] ?? []) as $l) {
                $f = is_array($l) ? (string) ($l['from'] ?? '') : '';
                if (! isset($from[$f])) {
                    continue;
                }
                foreach (array_slice(array_values(array_unique(array_filter((array) ($l['to'] ?? []), fn ($c) => is_string($c) && isset($valid[$c])))), 0, 4) as $to) {
                    $row = OutcomeCrosswalk::query()->firstOrNew(['programme_id' => $programme->id, 'from_code' => $f, 'to_code' => $to]);
                    if ($row->exists) {
                        continue; // already confirmed: an expert's decision stands
                    }
                    $row->fill(['status' => OutcomeCrosswalk::PROPOSED, 'reason' => mb_substr((string) ($l['why'] ?? ''), 0, 300) ?: null])->save();
                    $n++;
                }
            }
        });
        $this->record('programmes.crosswalk_proposed', $programme, ['proposed' => $n], $actor);

        return $n;
    }

    /** An expert confirms (or adds) a link: content carrying the earlier outcome is linked to the curriculum outcome. */
    public function confirm(Programme $programme, string $from, string $to, User $actor): void
    {
        $version = $this->published($programme);
        $this->check($version, $from, $to);
        DB::transaction(function () use ($programme, $version, $from, $to, $actor): void {
            OutcomeCrosswalk::query()->updateOrCreate(['programme_id' => $programme->id, 'from_code' => $from, 'to_code' => $to],
                ['status' => OutcomeCrosswalk::CONFIRMED, 'confirmed_by' => $actor->id, 'confirmed_at' => now()]);
            $this->link($version, $from, $to);
        });
        $this->record('programmes.crosswalk_confirmed', $programme, ['from' => $from, 'to' => $to], $actor);
    }

    /**
     * Confirms every proposed link at once, recorded under the person who clicks (never on someone else's behalf).
     * Each still goes through confirm(), so content and coverage update exactly as for one link.
     */
    public function confirmAll(Programme $programme, User $actor): int
    {
        $rows = OutcomeCrosswalk::query()->where('programme_id', $programme->id)->whereIn('status', [OutcomeCrosswalk::PROPOSED, OutcomeCrosswalk::AI, OutcomeCrosswalk::MCS])->get(['from_code', 'to_code']);
        foreach ($rows as $r) {
            $this->confirm($programme, $r->from_code, $r->to_code, $actor);
        }

        return $rows->count();
    }

    /**
     * Launch (pilot): every proposed link is applied as "linked by AI", so the content counts against the curriculum
     * now. Nobody is recorded as having confirmed it; an expert confirms or removes each later.
     */
    public function applyProposed(Programme $programme, ?User $actor = null): int
    {
        $version = $this->published($programme);
        $rows = OutcomeCrosswalk::query()->where('programme_id', $programme->id)->where('status', OutcomeCrosswalk::PROPOSED)->get();
        DB::transaction(function () use ($rows, $version): void {
            foreach ($rows as $r) {
                $r->update(['status' => OutcomeCrosswalk::AI]);
                $this->link($version, $r->from_code, $r->to_code);
            }
        });
        $rows->isNotEmpty() && $this->record('programmes.crosswalk_ai_linked', $programme, ['links' => $rows->count()], $actor);

        return $rows->count();
    }

    /** Links content carrying an earlier outcome to a curriculum outcome, and updates coverage. */
    private function link(ProgrammeVersion $version, string $from, string $to): void
    {
        foreach ($this->carrying(Activity::class, $version, $from) as $id) {
            DB::table('activity_outcomes')->insertOrIgnore(['activity_id' => $id, 'outcome_code' => $to]);
        }
        foreach ($this->carrying(AssessmentTask::class, $version, $from) as $id) {
            DB::table('assessment_task_outcomes')->insertOrIgnore(['assessment_task_id' => $id, 'outcome_code' => $to]);
        }
        self::syncCoverage($version);
    }

    /** An expert rejects a link: removes it, and only the content links that came from it. */
    public function reject(Programme $programme, string $from, string $to, User $actor): void
    {
        $version = $this->published($programme);
        $row = OutcomeCrosswalk::query()->where(['programme_id' => $programme->id, 'from_code' => $from, 'to_code' => $to])->first();
        abort_if($row === null, 404);
        DB::transaction(function () use ($programme, $version, $row, $from, $to): void {
            $wasLinking = in_array($row->status, OutcomeCrosswalk::LINKING, true);
            $row->delete();
            if (! $wasLinking) {
                return;
            }
            $unlinked = [];
            foreach ([[Activity::class, 'activity_outcomes', 'activity_id'], [AssessmentTask::class, 'assessment_task_outcomes', 'assessment_task_id']] as [$model, $table, $key]) {
                foreach ($this->carrying($model, $version, $from) as $id) {
                    /** @var list<string> $sources */
                    $sources = (array) $model::query()->whereKey($id)->value('source_outcomes');
                    // Still justified by another confirmed entry from one of its earlier outcomes? Then the link stays.
                    if (OutcomeCrosswalk::query()->where('programme_id', $programme->id)->whereIn('status', OutcomeCrosswalk::LINKING)
                        ->whereIn('from_code', $sources)->where('to_code', $to)->exists()) {
                        continue;
                    }
                    DB::table($table)->where($key, $id)->where('outcome_code', $to)->delete();
                    $model === Activity::class && $unlinked[] = (string) Activity::query()->whereKey($id)->value('title');
                }
            }
            // Coverage that only these items gave is withdrawn; anything set by hand (another title) stays.
            $still = DB::table('activity_outcomes')->join('activities', 'activities.id', '=', 'activity_outcomes.activity_id')
                ->where('activities.programme_version_id', $version->id)->where('outcome_code', $to)->exists();
            if (! $still && $unlinked !== []) {
                OutcomeCoverage::query()->where('programme_id', $programme->id)->where('outcome_code', $to)->where('status', 'linked')->whereIn('title', $unlinked)->delete();
            }
        });
        $this->record('programmes.crosswalk_rejected', $programme, ['from' => $from, 'to' => $to], $actor);
    }

    private function published(Programme $programme): ProgrammeVersion
    {
        $version = $programme->published()->first();
        abort_if(! $version instanceof ProgrammeVersion, 404);

        return $version;
    }

    /**
     * Earlier outcome code => how many live items (simulators, lessons, tasks) carry it.
     *
     * @return array<string, int>
     */
    private function carried(ProgrammeVersion $version): array
    {
        $count = [];
        foreach ([Activity::class, AssessmentTask::class] as $model) {
            foreach ($model::query()->where('programme_version_id', $version->id)->where('status', '<>', 'retired')->whereNotNull('source_outcomes')->pluck('source_outcomes') as $codes) {
                foreach ((array) $codes as $c) {
                    $count[(string) $c] = ($count[(string) $c] ?? 0) + 1;
                }
            }
        }
        ksort($count, SORT_NATURAL);

        return $count;
    }

    /**
     * The statement of each earlier code, from the EARLIEST version of the programme that has it: content keeps the
     * codes it was first tagged with, and before C6c a curriculum import could reuse a code with another meaning
     * (13 Dec 2026: TS-1.1 in version 2 was a curriculum outcome, while the content's TS-1.1 is the guide's from
     * version 1). Curriculum codes are numbered by module now, so this cannot recur.
     *
     * @param  list<string>  $codes
     * @return array<string, string>
     */
    private function earlierStatements(Programme $programme, ProgrammeVersion $version, array $codes): array
    {
        return Outcome::query()->join('programme_versions', 'programme_versions.id', '=', 'outcomes.programme_version_id')
            ->where('programme_versions.programme_id', $programme->id)->where('programme_versions.id', '<>', $version->id)->whereIn('outcomes.code', $codes)
            ->orderByDesc('programme_versions.number')->get(['outcomes.code', 'outcomes.statement'])->pluck('statement', 'code')->all(); // pluck keeps the last: the earliest
    }

    private function check(ProgrammeVersion $version, string $from, string $to): void
    {
        if (! array_key_exists($from, $this->carried($version))) {
            throw ValidationException::withMessages(['from' => 'No simulator or lesson in this programme carries that earlier outcome.']);
        }
        if (! Outcome::query()->where('programme_version_id', $version->id)->where('code', $to)->exists()) {
            throw ValidationException::withMessages(['to' => 'Choose an outcome of the published curriculum.']);
        }
    }

    /**
     * @param  class-string<Activity|AssessmentTask>  $model
     * @return list<string>
     */
    private function carrying(string $model, ProgrammeVersion $version, string $from): array
    {
        /** @var list<string> */
        return $model::query()->where('programme_version_id', $version->id)->whereJsonContains('source_outcomes', $from)->pluck('id')->map(fn ($id) => (string) $id)->all();
    }

    /** @param array<string, mixed> $data */
    private function record(string $event, Programme $programme, array $data, ?User $actor): void
    {
        $this->context->runAs(null, fn () => $this->audit->record($event, $programme, null, ['programme' => $programme->code] + $data, $actor), platform: true);
    }
}
