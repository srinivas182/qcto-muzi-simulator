<?php

declare(strict_types=1);

namespace Tests\Feature\Content;

use App\Content\ContentWave;
use App\Learning\ScenarioContent;
use App\Learning\ScenarioStudio;
use App\Models\Activity;
use App\Models\Programme;
use App\Programmes\GuideImporter;
use App\Programmes\ProgrammeVersions;
use App\Tenancy\TenantContext;
use Database\Seeders\Content\JavaScriptWorkbench;
use Database\Seeders\Content\PythonWorkbench;
use Tests\Feature\Access\AccessTestCase;

/**
 * P2a-1 (Srini, 14 Dec 2026): coding workbench jobs. Steps are built by the server so a job is scored like every
 * simulator; the reference solution never reaches a learner; a fix job also asks why it broke.
 */
final class WorkbenchJobTest extends AccessTestCase
{
    private const JOB = ['scene' => 'code-workbench', 'pass_mark' => 70, 'outcome' => 'JSP-PM02-PA0501', 'workbench' => [
        'language' => 'javascript', 'mode' => 'fix', 'file' => 'rank.js',
        'task' => ['title' => 'Find the bug and fix it.', 'detail' => '', 'lines' => '4–8'],
        'starter' => 'function f(a) { for (let i = 0; i <= a.length; i++) {} return 0; }',
        'solution' => 'function f(a) { for (let i = 0; i < a.length; i++) {} return 0; }',
        'tests' => [['name' => 'Empty', 'call' => 'f([])', 'expect' => 0]], 'hidden' => [['name' => 'One', 'call' => 'f([1])', 'expect' => 0]],
        'hints' => ['Look at the loop.'],
    ]];

    public function test_a_fix_job_gets_its_steps_from_the_server_and_is_scored_like_any_simulator(): void
    {
        [$content, $problems] = ScenarioContent::clean(self::JOB);
        $this->assertSame([], $problems);
        $this->assertSame(['wbcode', 'wbwhy'], array_column($content['steps'], 'id'));
        $this->assertSame(['pass'], $content['steps'][0]['answers']);
        $this->assertSame(['Look at the loop.'], $content['steps'][0]['hints']);
        $this->assertSame('JSP-PM02-PA0501', $content['steps'][0]['outcome']);

        $done = ScenarioContent::score($content, [
            ['step' => 'wbcode', 'action' => 'type', 'value' => 'code=fail:2/3:off-by-one'], // a submit that failed: a mistake
            ['step' => 'wbcode', 'action' => 'type', 'value' => 'code=pass'],
            ['step' => 'wbwhy', 'action' => 'type', 'value' => 'why=short'], // too short to count as an explanation
            ['step' => 'wbwhy', 'action' => 'type', 'value' => 'why=The loop went one past the last taxi.'],
        ], 'practice');
        $this->assertTrue($done['completed']);
        $this->assertTrue($done['passed']);
        $this->assertLessThan(100, $done['score']);

        // The learner's copy never carries the reference solution.
        $learner = ScenarioContent::localise($content, 'en');
        $this->assertArrayNotHasKey('solution', $learner['workbench']);
        $this->assertSame('f([])', $learner['workbench']['tests'][0]['call']);
    }

    public function test_an_incomplete_job_is_refused(): void
    {
        $bad = self::JOB;
        $bad['workbench']['solution'] = '';
        $bad['workbench']['starter'] = '';
        $bad['workbench']['tests'] = [];
        [, $problems] = ScenarioContent::clean($bad);
        $this->assertContains('Add at least one check the learner can see.', $problems);
        $this->assertContains('Add the reference solution (never shown to learners).', $problems);

        $same = self::JOB;
        $same['workbench']['starter'] = $same['workbench']['solution'];
        $this->assertContains('In a fix or review job, the starting code must contain the bug.', ScenarioContent::clean($same)[1]);
    }

    public function test_the_javascript_jobs_load_once_the_javascript_curriculum_is_published(): void
    {
        app(GuideImporter::class)->import(publish: true);
        $this->assertArrayNotHasKey('javascript-programmer', app(ContentWave::class)->load()); // no curriculum yet: skipped
        app(TenantContext::class)->runAs(null, function (): void {
            $p = Programme::query()->create(['code' => 'javascript-programmer', 'prefix' => 'JSP', 'title' => 'JavaScript Programmer', 'family' => 'Services SETA: ICT and business services', 'position' => 21]);
            $versions = app(ProgrammeVersions::class);
            $codes = array_values(array_unique(array_merge(...array_map(fn ($j) => $j['outcomes'], JavaScriptWorkbench::scenarios()))));
            $outcomes = array_map(fn ($c) => ['code' => $c, 'statement' => $c], $codes);
            $versions->publish($versions->createDraft($p, ['summary' => 'JS', 'purpose' => '', 'occupations' => [], 'workplace_requirements' => [], 'tools' => [], 'to_confirm' => [], 'qualifications' => [],
                'duty_areas' => [['number' => 1, 'title' => 'PM-02 Programme with JavaScript', 'outcomes' => $outcomes, 'evidence' => []]]], []));
        }, platform: true);

        $this->assertSame(12, app(ContentWave::class)->load()['javascript-programmer']['scenarios']);
        // A review job: its right answers are only in the scored steps; learners never get the fixed code.
        $review = app(TenantContext::class)->runAs(null, fn () => Activity::query()->where('code', 'JSP-S10')->firstOrFail(), platform: true);
        $this->assertSame(['wbpredict', 'wblines', 'wbdecide', 'wbwhy'], array_column($review->content['steps'], 'id'));
        $this->assertSame([['1'], ['6'], ['request']], array_column(array_slice($review->content['steps'], 0, 3), 'answers'));
        $this->assertArrayNotHasKey('answer', $review->content['workbench']['review']['predict']);
        $this->assertCount(4, $review->content['workbench']['fresh']);
        $this->assertArrayNotHasKey('solution', ScenarioContent::localise($review->content, 'en')['workbench']);
        // P2a-3: proven in CI, so it carries the checked stamp; cleaning it again changes nothing (answers come from the steps).
        $this->assertSame(ScenarioStudio::checkHash($review->content), $review->content['checked']);
        $this->assertSame([], ScenarioStudio::problems(ScenarioStudio::draftOf($review)));
        $this->assertArrayNotHasKey('checked', ScenarioContent::localise($review->content, 'en'));

        // A later, proven version of a job refreshes it while nobody in HQ has edited it; an edited job is left alone.
        app(TenantContext::class)->runAs(null, function (): void {
            $a = Activity::query()->where('code', 'JSP-S01')->firstOrFail();
            $content = $a->content;
            unset($content['workbench']['fresh']);
            $old = Activity::query()->where('code', 'JSP-S03')->firstOrFail();
            $old->forceFill(['content' => array_diff_key($old->content, ['checked' => 1])])->save(); // loaded before P2a-3
            $a->forceFill(['content' => $content])->save();
            Activity::query()->where('code', 'JSP-S02')->update(['updated_by' => Activity::query()->value('id')]);
        }, platform: true);
        $again = app(ContentWave::class)->load()['javascript-programmer'];
        $this->assertSame([0, 1, 11], [$again['scenarios'], $again['refreshed'], $again['skipped']]);
        $s01 = app(TenantContext::class)->runAs(null, fn () => Activity::query()->where('code', 'JSP-S01')->firstOrFail(), platform: true);
        $this->assertSame(2, $s01->content_version);
        $this->assertCount(4, $s01->content['workbench']['fresh']);
        $s03 = app(TenantContext::class)->runAs(null, fn () => Activity::query()->where('code', 'JSP-S03')->firstOrFail(), platform: true);
        $this->assertSame([1, ScenarioStudio::checkHash($s03->content)], [$s03->content_version, $s03->content['checked'] ?? null]);
        $job = app(TenantContext::class)->runAs(null, fn () => Activity::query()->where('code', 'JSP-S02')->firstOrFail(), platform: true);
        $this->assertSame(['scene' => 'code-workbench', 'mode' => 'fix'], ['scene' => $job->content['scene'], 'mode' => $job->content['workbench']['mode']]);
        $this->assertStringContainsString('i < taxis.length', (string) $job->content['workbench']['solution']);
    }

    public function test_python_jobs_load_with_the_python_curriculum_and_keep_their_language(): void
    {
        $py = self::JOB;
        $py['workbench']['language'] = 'python';
        unset($py['workbench']['file']);
        [$content, $problems] = ScenarioContent::clean($py);
        $this->assertSame([], $problems);
        $this->assertSame(['python', 'main.py'], [$content['workbench']['language'], $content['workbench']['file']]);
        $py['workbench']['language'] = 'cobol';
        $this->assertSame('javascript', ScenarioContent::clean($py)[0]['workbench']['language']);

        app(GuideImporter::class)->import(publish: true);
        app(TenantContext::class)->runAs(null, function (): void {
            $p = Programme::query()->create(['code' => 'python-programmer', 'prefix' => 'PYP', 'title' => 'Python Programmer', 'family' => 'Services SETA: ICT and business services', 'position' => 22]);
            $versions = app(ProgrammeVersions::class);
            $codes = array_values(array_unique(array_merge(...array_map(fn ($j) => $j['outcomes'], PythonWorkbench::scenarios()))));
            $versions->publish($versions->createDraft($p, ['summary' => 'Python', 'purpose' => '', 'occupations' => [], 'workplace_requirements' => [], 'tools' => [], 'to_confirm' => [], 'qualifications' => [],
                'duty_areas' => [['number' => 1, 'title' => 'PM-02 Python', 'outcomes' => array_map(fn ($c) => ['code' => $c, 'statement' => $c], $codes), 'evidence' => []]]], []));
        }, platform: true);
        $this->assertSame(12, app(ContentWave::class)->load()['python-programmer']['scenarios']);
        $job = app(TenantContext::class)->runAs(null, fn () => Activity::query()->where('code', 'PYP-S05')->firstOrFail(), platform: true);
        $this->assertSame(['python', 'review'], [$job->content['workbench']['language'], $job->content['workbench']['mode']]);
        $this->assertSame([['2'], ['3'], ['request']], array_column(array_slice($job->content['steps'], 0, 3), 'answers'));
        $this->assertSame(ScenarioStudio::checkHash($job->content), $job->content['checked']);
    }
}
