<?php

declare(strict_types=1);

namespace Tests\Feature\Studio;

use App\Content\ContentWave;
use App\Models\Activity;
use App\Models\AssessmentTask;
use App\Models\Programme;
use App\Programmes\GuideImporter;
use App\Tenancy\TenantContext;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Access\AccessTestCase;

/** C6e (13 Dec 2026): the final practical, a real job per skill family plus a workplace observation. */
final class FinalPracticalTest extends AccessTestCase
{
    public function test_one_toughest_real_job_per_family_and_an_ai_checklist_live_in_pilot_and_never_twice(): void
    {
        config(['services.anthropic.key' => 'test-key', 'services.anthropic.model' => 'claude-test']);
        app(GuideImporter::class)->import(publish: true);
        app(ContentWave::class)->load('technical-support');
        app(TenantContext::class)->clear();
        [, $author] = $this->person(null, 'scenario_designer', ['email' => 'designer@mayuraconsultancy.com']);
        [, $sme] = $this->fresh()->person(null, 'sme_reviewer', ['email' => 'nomsa@muzhi.test']);
        $programme = Programme::query()->where('code', 'technical-support')->firstOrFail();
        $programme->forceFill(['pilot_live' => true])->save();
        $version = $programme->published()->firstOrFail();
        Activity::query()->where('programme_version_id', $version->id)->where('kind', Activity::SCENARIO)->update(['status' => Activity::PUBLISHED]);
        $outcome = (string) DB::table('outcomes')->where('programme_version_id', $version->id)->value('code');
        Http::fake(['api.anthropic.com/*' => Http::response(['content' => [['type' => 'text', 'text' => json_encode(['items' => ['Switches off and unplugs before opening a PC', 'Logs the call in the ticket', ''], 'outcomes' => [$outcome, 'XX-9']])]]])]);

        $sims = Activity::query()->where('programme_version_id', $version->id)->where('kind', Activity::SCENARIO)->get();
        $families = $sims->map(fn (Activity $a) => $a->family ?: $programme->family ?: $programme->title)->unique();
        $before = AssessmentTask::query()->where('programme_version_id', $version->id)->where('kind', 'simulator')->pluck('activity_id');
        $coveredBefore = $sims->whereIn('id', $before->all())->map(fn (Activity $a) => $a->family ?: $programme->family ?: $programme->title)->unique();

        $url = $this->url('/platform/programmes/technical-support/final-practical', self::HQ);
        $this->fresh()->postJson($url, [], $this->bearer($sme))->assertForbidden();
        $r = $this->fresh()->postJson($url, [], $this->bearer($author))->assertOk()->json('data');
        $this->assertSame($families->count() - $coveredBefore->count(), count($r['families']));
        $this->assertTrue($r['observation']);

        $final = AssessmentTask::query()->where('programme_version_id', $version->id)->where('title', 'like', 'Final practical:%')->get();
        foreach ($final->where('kind', 'simulator') as $t) {
            $this->assertSame('published', $t->status); // pilot: live at once
            $sim = $sims->firstWhere('id', $t->activity_id);
            $family = $sims->filter(fn (Activity $a) => ($a->family ?: $programme->family ?: $programme->title) === ($sim->family ?: $programme->family ?: $programme->title));
            $rank = ['easy' => 1, 'medium' => 2, 'tough' => 3, 'expert' => 4];
            $this->assertSame($family->max(fn (Activity $a) => $rank[$a->level()]), $rank[$sim->level()]); // the toughest of its family
        }
        $obs = $final->firstWhere('kind', 'observation');
        $this->assertSame(['Switches off and unplugs before opening a PC', 'Logs the call in the ticket'], $obs->settings['items']);
        $this->assertSame([$outcome], $obs->outcomeCodes());
        $this->assertSame('published', $obs->status);
        Http::assertSent(fn (HttpRequest $req) => ! str_contains((string) json_encode($req->data()), '@'));
        $this->assertAudited('assessment_tasks.final_practical');

        // Again: nothing more.
        $this->fresh()->postJson($url, [], $this->bearer($author))->assertOk()->assertJsonPath('data.tasks', 0);
    }
}
