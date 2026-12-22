<?php

declare(strict_types=1);

namespace App\Content;

use App\Assessment\QuestionBank;
use App\Learning\ActivityCatalogue;
use App\Learning\LessonContent;
use App\Learning\ScenarioContent;
use App\Learning\ScenarioStudio;
use App\Models\Activity;
use App\Models\AssessmentTask;
use App\Models\Programme;
use App\Models\ProgrammeVersion;
use App\Programmes\Crosswalk;
use App\Programmes\PilotLive;
use App\Tenancy\TenantContext;
use Database\Seeders\Content\CellphoneRepair;
use Database\Seeders\Content\CellphoneRepair25;
use Database\Seeders\Content\CppWorkbench;
use Database\Seeders\Content\CyberLogs;
use Database\Seeders\Content\JavaScriptGit;
use Database\Seeders\Content\JavaScriptWorkbench;
use Database\Seeders\Content\PythonGit;
use Database\Seeders\Content\PythonWorkbench;
use Database\Seeders\Content\Showcase3dPc;
use Database\Seeders\Content\Showcase3dPhone;
use Database\Seeders\Content\SpatialNotebooks;
use Database\Seeders\Content\TechnicalSupport;
use Database\Seeders\Content\TechnicalSupport25;
use Database\Seeders\Content\TechnicalSupportBuild;
use Database\Seeders\Content\TechnicalSupportCli;
use Database\Seeders\Content\TechnicalSupportDesk;
use Database\Seeders\Content\TechnicalSupportHardware;
use Database\Seeders\Content\TechnicalSupportMore;
use Database\Seeders\Content\TechnicalSupportNetwork;
use Database\Seeders\Content\TechnicalSupportSafety;
use Database\Seeders\Content\TechnicalSupportShift;
use Database\Seeders\Content\TechnicalSupportWindows;
use Database\Seeders\Content\TechnopreneurNumbers;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Content waves (CW1): MCS-drafted lessons, simulators and question banks loaded into a programme's published
 * version. Idempotent: an activity or test whose code already exists is left as it is (HQ may have edited it).
 *
 * Nothing is marked as reviewed. Lessons and simulators are published so learners can use them in the pilot, with
 * no subject-expert review on record; question banks stay drafts, because a knowledge test may only be published
 * after an SME review. The Production board therefore shows exactly what still waits for an expert.
 */
final class ContentWave
{
    /** Content packs in load order, by programme (a programme may have several waves). @var list<array{0: string, 1: class-string}> */
    public const PACKS = [
        ['technical-support', TechnicalSupport::class], ['cellphone-repair', CellphoneRepair::class], // CW1: full coverage
        ['technical-support', TechnicalSupport25::class], // CW2: 25 simulators
        ['cellphone-repair', CellphoneRepair25::class], // CW3: 25 simulators
        ['cellphone-repair', Showcase3dPhone::class], ['technical-support', Showcase3dPc::class], // R1: real 3D showcase jobs
        ['technical-support', TechnicalSupportHardware::class], // C3b: the power supply and upgrade jobs
        ['technical-support', TechnicalSupportMore::class], // 13 Dec 2026: cable, remote support, staff phone, reinstall
        ['technical-support', TechnicalSupportNetwork::class], // C4: the printer and Wi-Fi jobs
        ['technical-support', TechnicalSupportDesk::class], // C5b: multi-factor recovery and the knowledge article
        ['javascript-programmer', JavaScriptWorkbench::class], // P2a-1: the coding workbench's first jobs
        ['python-programmer', PythonWorkbench::class], // P2b-1: Python on the workbench
        ['spatial-data-scientist', SpatialNotebooks::class], // P2b-2: survey notebooks
        ['javascript-programmer', JavaScriptGit::class], // P2b-3: the Git simulator
        ['python-programmer', PythonGit::class],
        ['cpp-programmer', CppWorkbench::class], // P2c-1: C++ on the workbench (runs on the server)
        ['cybersecurity-defender', CyberLogs::class], // P4-1: log investigations (attack trails made by the log engine)
        ['technopreneur', TechnopreneurNumbers::class], // P4-2: business numbers (township cases made by the business engine)
        ['technical-support', TechnicalSupportCli::class], // U2-4a: network troubleshooting at the command prompt (faults made by the network engine)
        ['technical-support', TechnicalSupportBuild::class], // U2-4b: the network builder (offices made by the builder engine)
        ['technical-support', TechnicalSupportWindows::class], // U2-4c: Windows fix-it (PCs made by the Windows engine)
        ['technical-support', TechnicalSupportShift::class], // U2-4d: help-desk shift (queues made by the shift engine)
        ['technical-support', TechnicalSupportSafety::class], // U2-4e: workshop safety walk and maintenance (US 114636)
    ];

    public function __construct(private readonly TenantContext $context, private readonly ActivityCatalogue $catalogue) {}

    /**
     * @return array<string, array{lessons: int, scenarios: int, tests: int, skipped: int, refreshed: int}>
     */
    public function load(?string $only = null): array
    {
        $out = [];
        // All or nothing (13 Dec 2026): a pack that fails used to leave the packs before it loaded, half a wave.
        DB::transaction(function () use ($only, &$out): void {
            foreach (self::PACKS as [$code, $pack]) {
                if ($only !== null && $only !== $code) {
                    continue;
                }
                // A paused programme is not loaded on deploy (14 Dec 2026); loading it by name still works. Nor is one whose
                // curriculum is not imported yet (P2a: the JavaScript jobs wait for the JavaScript Programmer pack).
                if ($only === null && $this->context->runAs(null, fn () => Programme::query()->where('code', $code)->where('status', '<>', 'paused')
                    ->whereHas('versions', fn ($v) => $v->where('status', 'published'))->doesntExist(), platform: true)) {
                    continue;
                }
                $c = $this->context->runAs(null, fn () => $this->pack($code, $pack), platform: true);
                $prev = $out[$code] ?? ['lessons' => 0, 'scenarios' => 0, 'tests' => 0, 'skipped' => 0, 'refreshed' => 0];
                $out[$code] = ['lessons' => $prev['lessons'] + $c['lessons'], 'scenarios' => $prev['scenarios'] + $c['scenarios'], 'tests' => $prev['tests'] + $c['tests'],
                    'skipped' => $prev['skipped'] + $c['skipped'], 'refreshed' => $prev['refreshed'] + $c['refreshed']];
            }
            // A programme in pilot go-live puts what was just loaded live (tests too, without an expert's sign-off).
            foreach (array_keys($out) as $code) {
                $programme = Programme::query()->where('code', $code)->first();
                $programme?->pilot_live && app(PilotLive::class)->publishAll($programme);
            }
        });

        return $out;
    }

    /**
     * @param  class-string  $pack
     * @return array{lessons: int, scenarios: int, tests: int, skipped: int, refreshed: int}
     */
    private function pack(string $programme, string $pack): array
    {
        $version = ProgrammeVersion::query()->whereHas('programme', fn ($q) => $q->where('code', $programme))->where('status', 'published')->first();
        if ($version === null) {
            throw new RuntimeException("{$programme} has no published version: import the programmes first.");
        }
        $count = ['lessons' => 0, 'scenarios' => 0, 'tests' => 0, 'skipped' => 0, 'refreshed' => 0];
        $exists = fn (string $code) => Activity::query()->where('programme_version_id', $version->id)->where('code', $code)->exists();

        DB::transaction(function () use ($pack, $version, $exists, &$count): void {
            // Families for the simulators that came before this wave, where HQ has not set any.
            // [family, difficulty, the earlier wave's family to move from (optional)]: HQ's own choices are never overwritten.
            foreach ($pack::FAMILIES as $code => $f) {
                Activity::query()->where('programme_version_id', $version->id)->where('code', $code)
                    ->where(fn ($q) => isset($f[2]) ? $q->whereNull('family')->orWhere('family', $f[2]) : $q->whereNull('family'))
                    ->update(['family' => $f[0], 'difficulty' => $f[1]]);
            }
            // Simulators first, so lessons can link to them with a "Try it" block.
            foreach (method_exists($pack, 'scenarios') ? $pack::scenarios() : $pack::SCENARIOS as $s) {
                if ($exists($s['code'])) {
                    // SC-1 (Srini, 21 Dec 2026: "we use simulators as developed"): every simulator is refreshed from its
                    // file while no person has edited it in HQ (no updated_by). Before, only coding jobs were (P2a-2), so
                    // fixes to desk and 3D simulators never reached a live site. Its content version goes up, so reviews
                    // and attempts stay tied to what they saw.
                    $count[$this->refresh($version, $s) ? 'refreshed' : 'skipped']++;

                    continue;
                }
                [$content, $problems] = ScenarioContent::clean($s['content']);
                if ($problems !== []) {
                    throw new RuntimeException("{$s['code']}: ".implode(' ', $problems));
                }
                $a = $this->catalogue->create($version, ['kind' => Activity::SCENARIO, 'code' => $s['code'], 'title' => $s['title'], 'summary' => $s['summary'], 'minutes' => $s['minutes'],
                    'weight' => $s['weight'], 'family' => $s['family'], 'difficulty' => $s['difficulty'], 'content' => $content + ['i18n' => [], 'review' => []] + self::proven($content),
                    'source_outcomes' => Crosswalk::sourcesFor($version, $s['outcomes'])], Crosswalk::linksFor($version, $s['outcomes']));
                $this->catalogue->publish($a);
                $count['scenarios']++;
            }
            foreach ($pack::LESSONS as $l) {
                $blocks = array_map(fn (array $b, int $i) => ['id' => strtolower(str_replace('-', '', $l['code'])).'b'.$i] + $b, $l['blocks'], array_keys($l['blocks']));
                if ($exists($l['code'])) {
                    // SC-2: lessons follow their files like simulators do, unless a person edited them in HQ.
                    $count[$this->refreshLesson($version, $l, $blocks) ? 'refreshed' : 'skipped']++;

                    continue;
                }
                [$clean, $problems] = LessonContent::clean($blocks);
                if ($problems !== []) {
                    throw new RuntimeException("{$l['code']}: ".implode(' ', $problems));
                }
                $a = $this->catalogue->create($version, ['kind' => Activity::LESSON, 'code' => $l['code'], 'title' => $l['title'], 'summary' => $l['summary'], 'minutes' => $l['minutes'],
                    'weight' => 1, 'content' => ['blocks' => $clean, 'i18n' => [], 'review' => []], 'source_outcomes' => Crosswalk::sourcesFor($version, $l['outcomes'])],
                    Crosswalk::linksFor($version, $l['outcomes']));
                $this->catalogue->publish($a);
                $count['lessons']++;
            }
            foreach ($pack::TESTS as $i => $t) {
                if (AssessmentTask::query()->where('programme_version_id', $version->id)->where('code', $t['code'])->exists()) {
                    $count['skipped']++;

                    continue;
                }
                $questions = array_map(fn (array $q, int $n) => ['id' => strtolower(str_replace('-', '', $t['code'])).'q'.$n] + $q, $t['questions'], array_keys($t['questions']));
                [$clean, $problems] = QuestionBank::clean($questions, $t['outcomes']);
                if ($problems !== []) {
                    throw new RuntimeException("{$t['code']}: ".implode(' ', $problems));
                }
                [$settings] = QuestionBank::settings('test', ['pick' => min(10, count($clean)), 'minutes' => 20], count($clean));
                $task = AssessmentTask::query()->create([
                    'programme_version_id' => $version->id, 'code' => $t['code'], 'title' => $t['title'], 'component' => 'knowledge', 'kind' => 'test', 'required' => true,
                    'position' => (int) AssessmentTask::query()->where('programme_version_id', $version->id)->max('position') + 1,
                    'settings' => $settings, 'content' => [], 'draft' => ['questions' => $clean, 'settings' => $settings, 'i18n' => [], 'review' => []], 'draft_updated_at' => now(), 'source_outcomes' => Crosswalk::sourcesFor($version, $t['outcomes']),
                ]);
                DB::table('assessment_task_outcomes')->insert(array_map(fn (string $c) => ['assessment_task_id' => $task->id, 'outcome_code' => $c], Crosswalk::linksFor($version, $t['outcomes'])));
                $count['tests']++;
            }
        });

        return $count;
    }

    /**
     * Coding jobs from the proven files carry the checked stamp: the checking engine proved them in CI.
     *
     * @param  array<string, mixed>  $content
     * @return array{checked?: string}
     */
    private static function proven(array $content): array
    {
        $hash = ScenarioStudio::checkHash($content);

        return $hash !== null ? ['checked' => $hash] : [];
    }

    /**
     * SC-1: bring a live simulator up to its file. Skipped when a person saved it in HQ (their copy wins) or the file
     * has problems. Translations of steps that still exist are kept; the review copy of a pilot-live simulator follows.
     *
     * @param  array<string, mixed>  $s
     */
    private function refresh(ProgrammeVersion $version, array $s): bool
    {
        $a = Activity::query()->where('programme_version_id', $version->id)->where('code', $s['code'])->where('kind', Activity::SCENARIO)->first();
        if ($a === null || $a->updated_by !== null) {
            return false;
        }
        $old = (array) $a->content;
        // Steps written without a valid id get a random one when cleaned: keep the live step's id at the same place, so
        // the same job compares equal and translations and learners' progress stay tied to their steps.
        $file = $s['content'];
        $liveIds = array_column((array) ($old['steps'] ?? []), 'id');
        foreach ((array) ($file['steps'] ?? []) as $i => $st) {
            if (is_array($st) && preg_match('/^[a-z0-9]{4,12}$/', (string) ($st['id'] ?? '')) !== 1 && isset($liveIds[$i])) {
                $file['steps'][$i]['id'] = $liveIds[$i];
            }
        }
        [$content, $problems] = ScenarioContent::clean($file);
        if ($problems !== []) {
            return false;
        }
        [$live] = ScenarioContent::clean($old);
        if (self::canonical($content) === self::canonical($live)) {
            // Same job: only add the checked stamp if it predates P2a-3 (no new version for learners).
            ! isset($old['checked']) && self::proven($content) !== [] && $a->forceFill(['content' => $old + self::proven($content)])->save();

            return false;
        }
        // A translation stays only for a step whose English words did not change; the rest is translated again.
        $same = [];
        $was = array_column((array) ($live['steps'] ?? []), null, 'id');
        foreach ($content['steps'] as $st) {
            $before = $was[$st['id']] ?? null;
            $words = fn (array $x) => self::canonical([$x['prompt'] ?? '', $x['why'] ?? '', $x['hints'] ?? [], $x['options'] ?? null, $x['line'] ?? null, array_column((array) ($x['wrong'] ?? []), 'message')]);
            $before !== null && $words($before) === $words($st) && $same[$st['id']] = true;
        }
        $i18n = (array) ($old['i18n'] ?? []);
        foreach ($i18n as $loc => $tr) {
            if (is_array($tr)) {
                $i18n[$loc]['steps'] = array_intersect_key((array) ($tr['steps'] ?? []), $same);
            }
        }
        $new = $content + ['i18n' => ScenarioStudio::cleanI18n($i18n, $content), 'review' => []] + self::proven($content);
        $draft = $a->draft === null ? null : $new + ['live' => true];
        $a->forceFill(['content' => $new, 'draft' => $draft, 'draft_updated_at' => $draft === null ? $a->draft_updated_at : now(), 'title' => $s['title'], 'summary' => $s['summary'],
            'content_version' => $a->content_version + 1, 'published_at' => now()])->save();

        return true;
    }

    /**
     * SC-2 (Srini, 21 Dec 2026): bring a live lesson up to its file, as SC-1 does for simulators. Skipped when a person
     * saved it in HQ or the file has problems. A translation stays only for a block whose English is unchanged, and an
     * expert's review stays (it still holds for those blocks); changed blocks show in English until translated again.
     *
     * @param  array<string, mixed>  $l
     * @param  list<array<string, mixed>>  $blocks
     */
    private function refreshLesson(ProgrammeVersion $version, array $l, array $blocks): bool
    {
        $a = Activity::query()->where('programme_version_id', $version->id)->where('code', $l['code'])->where('kind', Activity::LESSON)->first();
        if ($a === null || $a->updated_by !== null) {
            return false;
        }
        [$clean, $problems] = LessonContent::clean($blocks);
        if ($problems !== []) {
            return false;
        }
        $old = (array) $a->content;
        [$live] = LessonContent::clean((array) ($old['blocks'] ?? []));
        // Media made for the live lesson (a presenter video, narration audio, captions, a picture) stays: the file has none.
        $liveById = array_column($live, null, 'id');
        foreach ($clean as $i => $b) {
            foreach ((array) ($liveById[$b['id']] ?? []) as $key => $value) {
                if (str_ends_with((string) $key, 'asset_id') && array_key_exists($key, $b) && in_array($b[$key], [null, ''], true) && $value !== null && $value !== '') {
                    $clean[$i][$key] = $value;
                }
            }
        }
        if (self::canonical($clean) === self::canonical($live) && $a->title === $l['title']) {
            return false;
        }
        $was = array_column($live, null, 'id');
        $same = [];
        foreach ($clean as $b) {
            isset($was[$b['id']]) && self::canonical($was[$b['id']]) === self::canonical($b) && $same[$b['id']] = true;
        }
        $i18n = [];
        foreach ((array) ($old['i18n'] ?? []) as $loc => $tr) {
            $i18n[$loc] = array_intersect_key((array) $tr, $same);
        }
        $new = ['blocks' => $clean, 'i18n' => LessonContent::cleanI18n($i18n, $clean), 'review' => (array) ($old['review'] ?? [])] + $old;
        $a->forceFill(['content' => $new, 'draft' => $a->draft === null ? null : $new + ['live' => true], 'title' => $l['title'], 'summary' => $l['summary'], 'minutes' => $l['minutes'],
            'content_version' => $a->content_version + 1, 'published_at' => now()])->save();

        return true;
    }

    /** Keys in a fixed order (a step's "sets" may be stored in another order) and text trimmed, so the same job compares equal. */
    private static function canonical(mixed $v): mixed
    {
        if (! is_array($v)) {
            return is_string($v) ? trim($v) : $v;
        }
        $v = array_map(self::canonical(...), $v);
        array_is_list($v) || ksort($v);

        return $v;
    }
}
