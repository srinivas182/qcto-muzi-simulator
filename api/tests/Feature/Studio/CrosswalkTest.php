<?php

declare(strict_types=1);

namespace Tests\Feature\Studio;

use App\Content\ContentWave;
use App\Learning\ActivityCatalogue;
use App\Models\Activity;
use App\Models\OutcomeCrosswalk;
use App\Models\Programme;
use App\Models\ProgrammeVersion;
use App\Models\User;
use App\Programmes\CurriculumImport;
use App\Programmes\GuideImporter;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Access\AccessTestCase;

/**
 * Sprint C6c: moving a programme onto an imported curriculum. Content always comes across with its earlier outcome
 * codes kept; the AI proposes crosswalk links, an expert confirms them, and only confirmed links reach the content and
 * the coverage map. Plus the production repair and content waves on a curriculum version.
 */
final class CrosswalkTest extends AccessTestCase
{
    private User $adminUser;

    private string $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.anthropic.key' => 'test-key', 'services.anthropic.model' => 'claude-test']);
        app(GuideImporter::class)->import(publish: true);
        // These tests build their own assessment plan: set aside the checklists copied from the guide on publish (PE-2a).
        DB::table('assessment_tasks')->where('settings->source->from', 'curriculum')->delete();
        app(TenantContext::class)->clear();
        [$this->adminUser, $this->admin] = $this->person(null, 'super_admin');
    }

    public function test_content_comes_across_and_only_an_experts_confirmed_links_reach_the_content_and_coverage(): void
    {
        $old = $this->ts()->published()->firstOrFail();
        $this->content($old, [['TS-S01', Activity::SCENARIO, ['TS-1.1']], ['TS-S02', Activity::SCENARIO, ['TS-1.1', 'TS-4.1']], ['TS-L01', Activity::LESSON, ['TS-4.1']]]);
        $new = $this->importCurriculum();

        // Everything came across, unlinked, with its earlier codes kept.
        $this->assertSame(3, Activity::query()->where('programme_version_id', $new->id)->count());
        $s02 = $this->item($new, 'TS-S02');
        $this->assertSame(['TS-1.1', 'TS-4.1'], $s02->source_outcomes);
        $this->assertSame([], $s02->outcomeCodes());
        $view = $this->hq('GET', '/programmes/technical-support/crosswalk')->assertOk()->json('data');
        $this->assertSame([['TS-1.1', 2], ['TS-4.1', 2]], array_map(fn ($s) => [$s['code'], $s['items']], $view['sources']));
        $this->assertNotNull($view['sources'][0]['statement']); // from the version it came from
        $this->assertSame(2, $view['unconfirmed']);
        $this->assertSame(['TS-M1.1', 'TS-M2.1', 'TS-M2.2'], array_column($view['outcomes'], 'code'));

        // The AI proposes; codes it invents are dropped; nothing is linked yet.
        $this->ai(['links' => [['from' => 'TS-1.1', 'to' => ['TS-M1.1', 'TS-M9.9'], 'why' => 'Both are about receiving the user\'s problem.'], ['from' => 'TS-4.1', 'to' => ['TS-M2.2'], 'why' => 'Printer faults.']]]);
        [, $designer] = $this->fresh()->person(null, 'scenario_designer', ['email' => 'designer@mayuraconsultancy.com']);
        $this->hq('POST', '/programmes/technical-support/crosswalk/propose', [], $designer)->assertForbidden();
        $this->hq('POST', '/programmes/technical-support/crosswalk/propose')->assertOk()->assertJsonPath('proposed', 2);
        Http::assertSent(fn ($r) => str_contains((string) json_encode($r->data()), 'TS-M2.2') && ! str_contains((string) json_encode($r->data()), '@'));
        $this->assertSame(2, OutcomeCrosswalk::query()->where('status', 'proposed')->count());
        $this->assertSame([], $this->item($new, 'TS-S01')->outcomeCodes());

        // Confirm all at once: only for reviewers (tested on a copy of the state, then undone below by rejecting).
        $this->hq('POST', '/programmes/technical-support/crosswalk/confirm-all', [], $designer)->assertForbidden();

        // Only an expert confirms: S01 and S02 (both carry TS-1.1) link to TS-M1.1, and the coverage map shows it.
        [$expertUser, $sme] = $this->fresh()->person(null, 'sme_reviewer', ['email' => 'nomsa@muzhi.test']);
        $this->hq('PUT', '/programmes/technical-support/crosswalk', ['from' => 'TS-1.1', 'to' => 'TS-M1.1'], $designer)->assertForbidden();
        $this->hq('PUT', '/programmes/technical-support/crosswalk', ['from' => 'TS-1.1', 'to' => 'TS-M1.1'], $sme)->assertOk()->assertJsonPath('data.unconfirmed', 1);
        $this->assertSame(['TS-M1.1'], $this->item($new, 'TS-S01')->outcomeCodes());
        $this->assertSame(['TS-M1.1'], $this->item($new, 'TS-S02')->outcomeCodes());
        $this->assertSame($expertUser->id, OutcomeCrosswalk::query()->where('to_code', 'TS-M1.1')->value('confirmed_by'));
        $coverage = $this->hq('GET', '/programmes/technical-support/coverage')->assertOk()->json('data');
        $this->assertSame('linked', $coverage['outcomes']['TS-M1.1']['simulator']['status']);
        $this->assertSame(1, $coverage['summary']['ready']);

        // An expert adds one by hand (confirmed by their own click), and an unknown pair is refused.
        $this->hq('PUT', '/programmes/technical-support/crosswalk', ['from' => 'TS-4.1', 'to' => 'TS-M1.1'], $sme)->assertOk();
        $this->hq('PUT', '/programmes/technical-support/crosswalk', ['from' => 'TS-9.9', 'to' => 'TS-M1.1'], $sme)->assertUnprocessable();
        $this->hq('PUT', '/programmes/technical-support/crosswalk', ['from' => 'TS-1.1', 'to' => 'TS-M7.7'], $sme)->assertUnprocessable();
        $this->assertSame(['TS-M1.1'], $this->item($new, 'TS-L01')->outcomeCodes());

        // Rejecting TS-1.1 → TS-M1.1 unlinks S01 only: S02 and L01 still reach TS-M1.1 through TS-4.1.
        $this->hq('DELETE', '/programmes/technical-support/crosswalk', ['from' => 'TS-1.1', 'to' => 'TS-M1.1'], $sme)->assertOk();
        $this->assertSame([], $this->item($new, 'TS-S01')->outcomeCodes());
        $this->assertSame(['TS-M1.1'], $this->item($new, 'TS-S02')->outcomeCodes());
        $this->assertSame(['TS-M1.1'], $this->item($new, 'TS-L01')->outcomeCodes());
        $this->assertAudited('programmes.crosswalk_rejected');

        // A later version of the same curriculum keeps the confirmed links by code, and the sources still travel.
        $this->assertSame(['TS-1.1', 'TS-4.1'], $this->item($new, 'TS-S02')->source_outcomes);

        // "Confirm all proposed" confirms what is left proposed, under the clicker's name.
        $this->assertSame(1, OutcomeCrosswalk::query()->where('status', 'proposed')->count()); // TS-4.1 → TS-M2.2
        $this->hq('POST', '/programmes/technical-support/crosswalk/confirm-all', [], $sme)->assertOk()->assertJsonPath('confirmed', 1);
        $this->assertSame(0, OutcomeCrosswalk::query()->where('status', 'proposed')->count());
        $this->assertContains('TS-M2.2', $this->item($new, 'TS-L01')->outcomeCodes());
        $this->assertSame($expertUser->id, OutcomeCrosswalk::query()->where('to_code', 'TS-M2.2')->value('confirmed_by'));
    }

    public function test_the_repair_renumbers_an_empty_fresh_curriculum_brings_the_content_across_and_content_waves_follow_the_crosswalk(): void
    {
        $old = $this->ts()->published()->firstOrFail();
        $this->content($old, [['TS-S01', Activity::SCENARIO, ['TS-1.1']], ['TS-L01', Activity::LESSON, ['TS-4.1']]]);
        $new = $this->importCurriculum();
        // What production looks like after B2's "start fresh": a published curriculum numbered like the guide, no content.
        // (Built directly: the frozen-version trigger is lifted for the set-up only.)
        app(TenantContext::class)->runAs(null, function () use ($new): void {
            DB::statement('ALTER TABLE outcomes DISABLE TRIGGER outcomes_locked');
            DB::table('activity_outcomes')->whereIn('activity_id', Activity::query()->where('programme_version_id', $new->id)->select('id'))->delete();
            Activity::query()->where('programme_version_id', $new->id)->delete();
            foreach (DB::table('outcomes')->where('programme_version_id', $new->id)->get(['id', 'code']) as $o) {
                DB::table('outcomes')->where('id', $o->id)->update(['code' => str_replace('TS-M', 'TS-', (string) $o->code)]);
            }
            DB::statement('ALTER TABLE outcomes ENABLE TRIGGER outcomes_locked');
        }, platform: true);
        app(TenantContext::class)->clear();

        // The repair publishes the same curriculum again, numbered by module (the frozen version is never edited),
        // and brings the content across from the guide version.
        $this->artisan('programmes:carry-across', ['programme' => 'technical-support'])->assertSuccessful()
            ->expectsOutputToContain('3 outcomes numbered by module')->expectsOutputToContain('2 simulators and lessons');
        $fixed = $this->ts()->published()->firstOrFail();
        $this->assertSame($new->number + 1, $fixed->number);
        $this->assertSame(['TS-1.1', 'TS-2.1', 'TS-2.2'], DB::table('outcomes')->where('programme_version_id', $new->id)->orderBy('code')->pluck('code')->all()); // untouched
        $this->assertSame(['TS-M1.1', 'TS-M2.1', 'TS-M2.2'], DB::table('outcomes')->where('programme_version_id', $fixed->id)->orderBy('code')->pluck('code')->all());
        $this->assertSame(['TS-1.1'], $this->item($fixed, 'TS-S01')->source_outcomes);
        // The earlier outcome's wording comes from the guide (version 1) the content was tagged under, not from the
        // curriculum import that reused the code with another meaning (version 2).
        $guide = (string) DB::table('outcomes')->where('programme_version_id', $old->id)->where('code', 'TS-1.1')->value('statement');
        $this->assertNotSame('Receive and log a user\'s problem', $guide);
        $this->assertSame($guide, collect($this->hq('GET', '/programmes/technical-support/crosswalk')->json('data.sources'))->firstWhere('code', 'TS-1.1')['statement']);
        // Idempotent: a second run changes nothing.
        $this->artisan('programmes:carry-across', ['programme' => 'technical-support'])->assertSuccessful()->expectsOutputToContain('0 simulators and lessons');
        $this->assertSame($fixed->id, $this->ts()->published()->firstOrFail()->id);
        $this->assertSame(2, Activity::query()->where('programme_version_id', $fixed->id)->count());
        $new = $fixed;

        // The content wave now loads into the curriculum version (it stopped with "Link only outcomes…" before):
        // with TS-4.1 → TS-M2.2 confirmed, new jobs tagged TS-4.1 link straight away; the rest wait as sources.
        app(TenantContext::class)->runAs(null, fn () => OutcomeCrosswalk::query()->create(['programme_id' => $this->ts()->id, 'from_code' => 'TS-4.1', 'to_code' => 'TS-M2.2', 'status' => 'confirmed', 'confirmed_by' => $this->adminUser->id, 'confirmed_at' => now()]), platform: true);
        app(TenantContext::class)->clear();
        $loaded = app(ContentWave::class)->load('technical-support');
        $this->assertGreaterThan(20, $loaded['technical-support']['scenarios']);
        $linkedToPrinter = DB::table('activity_outcomes')->join('activities', 'activities.id', '=', 'activity_outcomes.activity_id')
            ->where('activities.programme_version_id', $new->id)->where('outcome_code', 'TS-M2.2')->count();
        $this->assertGreaterThan(0, $linkedToPrinter);
        $this->assertSame(0, DB::table('activity_outcomes')->join('activities', 'activities.id', '=', 'activity_outcomes.activity_id')
            ->where('activities.programme_version_id', $new->id)->where('outcome_code', 'like', 'TS-_.%')->count()); // never an old-framework code
    }

    public function test_the_repair_puts_back_untouched_originals_and_missing_items_from_a_chosen_version(): void
    {
        $old = $this->ts()->published()->firstOrFail();
        $this->content($old, [['TS-S01', Activity::SCENARIO, ['TS-1.1']], ['TS-S02', Activity::SCENARIO, ['TS-1.1']], ['TS-L01', Activity::LESSON, ['TS-4.1']]]);
        $new = $this->importCurriculum();
        // What production had on 13 Dec: fresh copies from a half-finished content load, one edited since, one missing.
        app(TenantContext::class)->runAs(null, function () use ($new): void {
            Activity::query()->where('programme_version_id', $new->id)->where('code', 'TS-S01')->update(['title' => 'Fresh copy']);
            Activity::query()->where('programme_version_id', $new->id)->where('code', 'TS-S02')->update(['title' => 'Edited by HQ', 'content_version' => 2]);
            $l01 = Activity::query()->where('programme_version_id', $new->id)->where('code', 'TS-L01')->firstOrFail();
            DB::table('activity_outcomes')->where('activity_id', $l01->id)->delete();
            $l01->delete();
        }, platform: true);
        app(TenantContext::class)->clear();

        $this->assertSame(0, Artisan::call('programmes:carry-across', ['programme' => 'technical-support', '--from' => $old->number]));
        $out = Artisan::output();
        $this->assertStringContainsString('Put back 1 originals from version 1', $out);
        $this->assertStringContainsString('Kept (edited or in use): TS-S02.', $out);
        $this->assertStringContainsString('Brought across from version 1: 2 simulators and lessons', $out);
        $this->assertSame('Job TS-S01', $this->item($new, 'TS-S01')->title); // the original is back
        $this->assertSame('Edited by HQ', $this->item($new, 'TS-S02')->title); // HQ's edit stays
        $this->assertSame(['TS-4.1'], $this->item($new, 'TS-L01')->source_outcomes); // the missing one came across
        $this->assertSame(3, Activity::query()->where('programme_version_id', $new->id)->count());
    }

    private function ts(): Programme
    {
        return Programme::query()->where('code', 'technical-support')->firstOrFail();
    }

    /** @param list<array{0: string, 1: string, 2: list<string>}> $items */
    private function content(ProgrammeVersion $version, array $items): void
    {
        app(TenantContext::class)->runAs(null, function () use ($version, $items): void {
            foreach ($items as [$code, $kind, $outcomes]) {
                $a = app(ActivityCatalogue::class)->create($version, ['kind' => $kind, 'code' => $code, 'title' => "Job {$code}", 'summary' => null, 'weight' => 1], $outcomes, $this->adminUser);
                app(ActivityCatalogue::class)->publish($a, $this->adminUser);
            }
        }, platform: true);
        app(TenantContext::class)->clear();
    }

    /** An 18-module style curriculum, here three outcomes in two modules, published straight away by an HQ admin. */
    private function importCurriculum(): ProgrammeVersion
    {
        $structure = ['summary' => 'Technical support.', 'purpose' => 'Support users.', 'qualifications' => [], 'to_confirm' => [], 'file' => 'ts-curriculum.pdf', 'duty_areas' => [
            ['title' => 'KM-01: Computer hardware', 'credits' => 8, 'outcomes' => [['statement' => 'Receive and log a user\'s problem', 'plain_words' => null]]],
            ['title' => 'PM-01: Practical support', 'credits' => 12, 'outcomes' => [['statement' => 'Install a workstation', 'plain_words' => null], ['statement' => 'Fix a printer fault', 'plain_words' => null]]],
        ]];
        $version = app(CurriculumImport::class)->apply($this->ts(), $structure, true, $this->adminUser, fresh: true);
        app(TenantContext::class)->clear();
        $this->assertSame('published', $version->status);

        return $version;
    }

    private function item(ProgrammeVersion $version, string $code): Activity
    {
        return Activity::query()->where('programme_version_id', $version->id)->where('code', $code)->firstOrFail();
    }

    /** @param array<string, mixed> ...$json */
    private function ai(array ...$json): void
    {
        $seq = Http::sequence();
        foreach ($json as $j) {
            $seq->push(['content' => [['type' => 'text', 'text' => json_encode($j)]]]);
        }
        Http::fake(['api.anthropic.com/*' => $seq]);
    }

    /** @param array<string, mixed> $body */
    private function hq(string $method, string $path, array $body = [], ?string $token = null): TestResponse
    {
        return $this->fresh()->json($method, $this->url('/platform'.$path, self::HQ), $body, $this->bearer($token ?? $this->admin));
    }
}
