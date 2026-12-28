<?php

declare(strict_types=1);

namespace App\Assessment;

use App\Audit\AuditLogger;
use App\Models\AssessmentTask;
use App\Models\DutyArea;
use App\Models\ProgrammeVersion;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * PE-2a (Srini, 25 Dec 2026): every practical module (PM) of a QCTO curriculum gets its own observation checklist the moment its programme
 * version is published, so a facilitator can record real work in class from day one. The items are copied from the
 * curriculum (the module's observation criteria, else its outcomes), never written by AI, and each task is linked to
 * the module's outcome codes. They go live marked "from the curriculum, waiting for an expert's review": nobody is
 * recorded as having reviewed them. Running it again only adds what is missing; nothing existing is changed.
 * 28 Dec 2026: a workplace guide (duty areas, no QCTO module codes) gets one checklist per duty area, so every class
 * has practical tasks to observe.
 */
final class PracticalChecklists
{
    public const TITLE_PREFIX = 'Practical: ';

    public const MAX_ITEMS = 30;

    public function __construct(private readonly AuditLogger $audit, private readonly TenantContext $context) {}

    /**
     * What would be added (dry run) or what was added.
     *
     * @return list<array{module: string, items: int, status: string}>
     */
    public function autoFill(ProgrammeVersion $version, ?User $actor = null, bool $dryRun = false): array
    {
        return $this->context->runAs(null, function () use ($version, $actor, $dryRun): array {
            $areas = DutyArea::query()->with(['outcomes', 'evidence'])->where('programme_version_id', $version->id)->orderBy('number')->get();
            // A QCTO curriculum codes its modules (KM, PM, WM): only its practical modules get a checklist. A workplace
            // guide has no module codes: each duty area is a real job done at work, so each gets one (Srini, 28 Dec 2026).
            $coded = $areas->contains(fn (DutyArea $a) => self::isCoded($a->title));
            if ($coded && ! $areas->contains(fn (DutyArea $a) => self::isPractical($a->title))) {
                return [['module' => '(whole programme)', 'items' => 0, 'status' => 'no practical (PM) modules in this curriculum']];
            }
            $existing = AssessmentTask::query()->where('programme_version_id', $version->id)->where('kind', 'observation')->pluck('title')->all();
            $out = [];
            foreach ($areas as $area) {
                // QCTO curricula code their modules (KM, PM, WM): practical modules only.
                if ($coded && ! self::isPractical($area->title)) {
                    continue;
                }
                $title = mb_substr(self::TITLE_PREFIX.$area->title, 0, 190);
                if (in_array($title, $existing, true)) {
                    $out[] = ['module' => $area->title, 'items' => 0, 'status' => 'already there'];

                    continue;
                }
                $items = self::itemsFor($area);
                $codes = $area->outcomes->pluck('code')->map(fn ($c) => (string) $c)->values()->all();
                if ($items === [] || $codes === []) {
                    $out[] = ['module' => $area->title, 'items' => 0, 'status' => 'nothing to copy from the curriculum'];

                    continue;
                }
                if (! $dryRun) {
                    $this->create($version, $area, $title, $items, $codes, $actor);
                }
                $out[] = ['module' => $area->title, 'items' => count($items), 'status' => $dryRun ? 'would be added' : 'added'];
            }

            return $out;
        }, platform: true);
    }

    /** A module with a QCTO code (knowledge, practical or workplace: …-KM-01, PM-02, WM01). */
    public static function isCoded(string $title): bool
    {
        return preg_match('/(^|[\s\-_])(KM|PM|WM)[\s\-_]?\d{1,2}\b/i', $title) === 1;
    }

    /** A practical module by its QCTO code (…-PM-01 or PM-01 or PM01 at the start of the title). */
    public static function isPractical(string $title): bool
    {
        return preg_match('/(^|[\s\-_])PM[\s\-_]?\d{1,2}\b/i', $title) === 1;
    }

    /**
     * The checklist: the module's observation criteria from the curriculum (two or more), else its outcomes.
     *
     * @return list<string>
     */
    public static function itemsFor(DutyArea $area): array
    {
        $from = $area->evidence->where('type', 'observation')->sortBy('position')->pluck('description')
            ->map(fn ($d) => preg_replace('/^\s*(?:[A-Z]{1,4}\d{1,3}\s*)?(?:[A-Z]{1,3}\d{1,3}(?:\.\d+)*\s*)?:\s*/', '', (string) $d) ?? (string) $d);
        $from = $from->reject(fn ($d) => str_contains(mb_strtolower($d), 'observation checklist'))->values();
        if ($from->count() < 2) { // too little to observe against: the module's outcomes, then any observation note
            $from = $area->outcomes->sortBy('position')->map(fn ($o) => trim((string) preg_replace('/\s*\([^()]*\)\s*$/', '', (string) $o->statement)))->merge($from);
        }
        $items = [];
        foreach ($from as $text) {
            $text = trim(Str::limit(preg_replace('/\s+/', ' ', (string) $text) ?? '', 200, '…'));
            if ($text !== '' && ! in_array($text, $items, true) && ! str_contains(mb_strtolower($text), 'observation checklist')) {
                $items[] = Str::ucfirst($text);
            }
        }

        return array_slice($items, 0, self::MAX_ITEMS);
    }

    /**
     * @param  list<string>  $items
     * @param  list<string>  $codes
     */
    private function create(ProgrammeVersion $version, DutyArea $area, string $title, array $items, array $codes, ?User $actor): AssessmentTask
    {
        $prefix = $version->programme->prefix;

        return DB::transaction(function () use ($version, $area, $title, $items, $codes, $actor, $prefix): AssessmentTask {
            $n = AssessmentTask::query()->where('programme_version_id', $version->id)->where('code', 'like', $prefix.'-PC%')->count() + 1;
            do {
                $code = sprintf('%s-PC%02d', $prefix, $n++);
            } while (AssessmentTask::query()->where('programme_version_id', $version->id)->where('code', $code)->exists());
            $task = AssessmentTask::query()->create([
                'programme_version_id' => $version->id, 'code' => $code, 'title' => $title, 'component' => 'practical', 'kind' => 'observation', 'required' => false, // counts when signed off; HQ can make it required in the assessment plan
                'position' => (int) AssessmentTask::query()->where('programme_version_id', $version->id)->max('position') + 1,
                'settings' => ['items' => $items, 'source' => ['from' => 'curriculum', 'module' => $area->title, 'expert_reviewed' => false]],
                'content' => [], 'status' => 'published', 'published_at' => now(), 'updated_by' => $actor?->id,
            ]);
            DB::table('assessment_task_outcomes')->insert(array_map(fn (string $c) => ['assessment_task_id' => $task->id, 'outcome_code' => $c], array_values(array_unique($codes))));
            $this->audit->record('assessment_tasks.checklist_from_curriculum', $task, null, ['code' => $code, 'module' => $area->title, 'items' => count($items), 'expert_reviewed' => false], $actor);

            return $task;
        });
    }
}
