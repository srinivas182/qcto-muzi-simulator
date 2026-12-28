<?php

declare(strict_types=1);

namespace Tests\Feature\Assessment;

use App\Assessment\PracticalChecklists;
use App\Models\AssessmentTask;
use App\Models\DutyArea;
use App\Models\ProgrammeVersion;
use App\Models\UnitStandard;
use App\Programmes\GuideImporter;
use App\Programmes\ProgrammeVersions;
use App\Tenancy\TenantContext;
use Tests\Feature\Access\AccessTestCase;

/** PE-2a (Srini, 25 Dec 2026): an observation checklist per practical module, copied from the curriculum on publish. */
final class PracticalChecklistsTest extends AccessTestCase
{
    private function version(string $code): ProgrammeVersion
    {
        return app(TenantContext::class)->runAs(null, fn () => ProgrammeVersion::query()->where('status', 'published')
            ->whereHas('programme', fn ($q) => $q->where('code', $code))->firstOrFail(), platform: true);
    }

    /** @return list<AssessmentTask> */
    private function checklists(ProgrammeVersion $v): array
    {
        return app(TenantContext::class)->runAs(null, fn () => AssessmentTask::query()->where('programme_version_id', $v->id)->where('kind', 'observation')
            ->where('title', 'like', 'Practical: %')->orderBy('position')->get()->all(), platform: true);
    }

    public function test_a_workplace_guide_without_module_codes_gets_one_checklist_per_duty_area(): void
    {
        app(GuideImporter::class)->import(publish: true);
        $v = $this->version('technical-support');
        $tasks = $this->checklists($v); // made when the guide was published (Srini, 28 Dec 2026: every class has practical tasks)
        $areas = app(TenantContext::class)->runAs(null, fn () => DutyArea::query()->where('programme_version_id', $v->id)->orderBy('number')->pluck('title')->all(), platform: true);
        $this->assertSame(array_map(fn (string $a) => 'Practical: '.$a, $areas), array_map(fn (AssessmentTask $t) => $t->title, $tasks));
        $this->assertNotEmpty($tasks[0]->settings['items']);
        $this->assertFalse($tasks[0]->settings['source']['expert_reviewed']);
        $this->assertSame(['already there'], array_values(array_unique(array_column(app(PracticalChecklists::class)->autoFill($v, null, true), 'status'))));
    }

    public function test_a_coded_qcto_curriculum_gets_one_checklist_per_practical_module_from_its_criteria(): void
    {
        app(GuideImporter::class)->import(publish: true);
        $programme = $this->version('systems-support')->programme;
        $area = fn (int $n, string $title, array $outcomes, array $evidence = []) => ['number' => $n, 'title' => $title, 'outcomes' => $outcomes, 'evidence' => $evidence];
        $content = ['summary' => 'S', 'purpose' => 'P', 'occupations' => [], 'workplace_requirements' => [], 'tools' => [], 'to_confirm' => [], 'qualifications' => [],
            'duty_areas' => [
                $area(1, '251201-005-00-KM-01 Computer systems knowledge', [['code' => 'SYS-KM01-T1', 'statement' => 'Explain the parts of a computer']]),
                $area(2, '251201-005-00-PM-01 Install and configure a workstation', [['code' => 'SYS-PM01-PA1', 'statement' => 'Install a workstation (PS01: Workstations)']], [
                    ['description' => 'PS01 C1: Connects the cables safely', 'type' => 'observation'],
                    ['description' => 'PS01 C2: Checks the network settings', 'type' => 'observation'],
                    ['description' => "PM-01 mentor's observation checklist", 'type' => 'observation'],
                ]),
                $area(3, '251201-005-00-PM-02 Fix a printer', [['code' => 'SYS-PM02-PA1', 'statement' => 'Replace the toner (PS01: Printers)'], ['code' => 'SYS-PM02-PA2', 'statement' => 'Clear a paper jam (PS02: Printers)']]),
                $area(4, '251201-005-00-WM-01 Workplace experience', [['code' => 'SYS-WM01-WE01', 'statement' => 'Workplace experience']]),
            ]];
        $v = app(TenantContext::class)->runAs(null, function () use ($programme, $content) {
            $draft = app(ProgrammeVersions::class)->createDraft($programme, $content, ['kind' => 'test']);

            // Before publishing, the dry run shows what would be added and changes nothing.
            $dry = app(PracticalChecklists::class)->autoFill($draft, null, true);
            $this->assertSame(['would be added', 'would be added'], array_column($dry, 'status'));

            return app(ProgrammeVersions::class)->publish($draft);
        }, platform: true);

        $tasks = array_values(array_filter($this->checklists($v), fn (AssessmentTask $t) => str_contains($t->title, '-PM-')));
        $this->assertSame(['Practical: 251201-005-00-PM-01 Install and configure a workstation', 'Practical: 251201-005-00-PM-02 Fix a printer'], array_map(fn ($t) => $t->title, $tasks));
        $this->assertSame(['Connects the cables safely', 'Checks the network settings'], $tasks[0]->settings['items']); // the module's criteria
        $this->assertSame(['Replace the toner', 'Clear a paper jam'], $tasks[1]->settings['items']); // no criteria: its outcomes
        $this->assertCount(0, array_filter($this->checklists($v), fn (AssessmentTask $t) => str_contains($t->title, '-KM-') || str_contains($t->title, '-WM-')));

        $this->artisan('practical:checklists', ['--programme' => ['systems-support']])->expectsOutputToContain('already there')->assertSuccessful();
        $again = app(TenantContext::class)->runAs(null, fn () => app(PracticalChecklists::class)->autoFill($v, null), platform: true);
        $this->assertSame(['already there'], array_values(array_unique(array_column($again, 'status')))); // nothing added twice
        $this->assertTrue(PracticalChecklists::isPractical('PM-02 Debug a program'));
        $this->assertFalse(PracticalChecklists::isPractical('KM-02 Programming concepts'));
    }

    public function test_a_unit_standard_curriculum_skips_the_communication_and_maths_fundamentals_and_retires_old_ones(): void
    {
        app(GuideImporter::class)->import(publish: true);
        $programme = $this->version('systems-support')->programme;
        $area = fn (int $n, string $title, string $kind, string $session) => ['number' => $n, 'title' => $title, 'outcomes' => [
            ['code' => 'TS-US'.$n.'-SO1', 'statement' => "{$session}. ({$title}, {$kind}, 5 credits)"],
        ], 'evidence' => []];
        $content = ['summary' => 'S', 'purpose' => 'P', 'occupations' => [], 'workplace_requirements' => [], 'tools' => [], 'to_confirm' => [], 'qualifications' => [],
            'duty_areas' => [
                // The pack marks it fundamental; its title alone would not say so.
                ['number' => 1, 'title' => 'US 119459 Write for a wide range of contexts', 'outcomes' => [['code' => 'TS-US1-SO1', 'statement' => 'Write a report. (US 119459: Write for a wide range of contexts, fundamental, 5 credits)']], 'evidence' => []],
                // No marker (core by default), but a maths fundamental by its title.
                ['number' => 2, 'title' => 'US 9015 Apply knowledge of statistics and probability', 'outcomes' => [['code' => 'TS-US2-SO1', 'statement' => 'Work out an average']], 'evidence' => []],
                $area(3, 'US 14939 Assemble a personal computer from modules', 'core', 'Fit the motherboard'),
                $area(4, 'US 14942 Demonstrate an understanding of computer network communication', 'core', 'Connect two computers'),
            ]];
        $v = app(TenantContext::class)->runAs(null, fn () => app(ProgrammeVersions::class)->publish(app(ProgrammeVersions::class)->createDraft($programme, $content, ['kind' => 'test'])), platform: true);

        $titles = array_map(fn (AssessmentTask $t) => $t->title, array_values(array_filter($this->checklists($v), fn (AssessmentTask $t) => str_starts_with($t->title, 'Practical: US'))));
        $this->assertSame(['Practical: US 14939 Assemble a personal computer from modules', 'Practical: US 14942 Demonstrate an understanding of computer network communication'], $titles);
        $kinds = app(TenantContext::class)->runAs(null, fn () => UnitStandard::query()->where('programme_id', $programme->id)->orderBy('position')->pluck('kind', 'saqa_id')->all(), platform: true);
        $this->assertSame('fundamental', $kinds['119459']); // read from the pack's marker
        $this->assertSame('core', $kinds['14939']);

        // A checklist added for a fundamental before this change is retired (records stay); a dry run only says so.
        $old = app(TenantContext::class)->runAs(null, fn () => AssessmentTask::query()->create([
            'programme_version_id' => $v->id, 'code' => 'OLD-PC09', 'title' => 'Practical: US 9015 Apply knowledge of statistics and probability', 'component' => 'practical',
            'kind' => 'observation', 'required' => false, 'position' => 99, 'settings' => ['items' => ['Work out an average'], 'source' => ['from' => 'curriculum', 'expert_reviewed' => false]],
            'content' => [], 'status' => 'published', 'published_at' => now(),
        ]), platform: true);
        $dry = app(PracticalChecklists::class)->autoFill($v, null, true);
        $this->assertStringStartsWith('would be retired', $dry[1]['status']);
        $this->assertSame('published', $old->fresh()?->status);
        $this->artisan('practical:checklists', ['--programme' => ['systems-support'], '--apply' => true])->expectsOutputToContain('1 retired')->assertSuccessful();
        $this->assertSame('retired', app(TenantContext::class)->runAs(null, fn () => $old->fresh()?->status, platform: true));
        $this->assertStringStartsWith('skipped', app(PracticalChecklists::class)->autoFill($v, null, true)[1]['status']);
    }
}
