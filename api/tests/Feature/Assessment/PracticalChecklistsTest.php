<?php

declare(strict_types=1);

namespace Tests\Feature\Assessment;

use App\Assessment\PracticalChecklists;
use App\Models\AssessmentTask;
use App\Models\DutyArea;
use App\Models\ProgrammeVersion;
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
}
