<?php

declare(strict_types=1);

namespace Tests\Feature\Content;

use App\Learning\ScenarioContent;
use App\Models\Activity;
use App\Models\AssessmentTask;
use App\Models\Programme;
use App\Models\User;
use App\Programmes\CoverageMap;
use App\Programmes\ProductionBoard;
use App\Tenancy\TenantContext;
use Database\Seeders\Content\TechnicalSupport;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** CW1: content wave 1 brings two programmes to full coverage, and records no expert review it didn't get. */
final class ContentWaveTest extends TestCase
{
    use RefreshDatabase;

    public function test_wave1_covers_every_outcome_of_two_programmes_without_claiming_an_expert_review(): void
    {
        $this->seed(DemoSeeder::class); // the demo runs the wave after its own simulators

        app(TenantContext::class)->runAs(null, function (): void {
            $coverage = app(CoverageMap::class)->overview();
            foreach (['technical-support' => 24, 'cellphone-repair' => 27] as $code => $n) {
                $board = app(ProductionBoard::class)->forProgramme(Programme::query()->where('code', $code)->firstOrFail());
                $this->assertSame(['outcomes' => $n, 'with_lesson' => $n, 'with_simulator' => $n, 'with_questions' => $n, 'ready' => 0],
                    array_intersect_key($board['summary'], array_flip(['outcomes', 'with_lesson', 'with_simulator', 'with_questions', 'ready'])), $code);
                $this->assertSame(100, $coverage[$code]['readiness'], $code);
            }
            // Published for the pilot, but nobody's name is on a review that didn't happen.
            $added = Activity::query()->whereIn('code', ['TS-L04', 'TS-S04', 'TS-S07', 'CPR-L04', 'CPR-S06'])->get();
            $this->assertCount(5, $added);
            foreach ($added as $a) {
                $this->assertSame(Activity::PUBLISHED, $a->status);
                $this->assertSame([], $a->content['review']);
            }
            $this->assertSame(['Hardware', 'tough'], [$added->firstWhere('code', 'TS-S07')?->family, $added->firstWhere('code', 'TS-S07')?->difficulty]);
            // CW2: Technical Support has 25 simulators, five families of five, so the rotation always has three different jobs.
            $ts = Activity::query()->where('kind', 'scenario')->whereHas('version.programme', fn ($q) => $q->where('code', 'technical-support'))->get();
            // R1: plus the showcase 3D jobs in their own family; C3b adds the power supply and upgrade jobs to it.
            $this->assertCount(65, $ts); // 13 Dec 2026: + TS-S34 to TS-S38; U2-4a: + TSN-01 to TSN-06; U2-4b: + TSB-01 to TSB-06; U2-4c: + TSW-01 to TSW-07; U2-4d: + TSH-01 to TSH-04; U2-4e: + TSF-01 to TSF-04
            $this->assertSame(['TS-S26', 'TS-S27', 'TS-S28', 'TS-S29', 'TS-S30', 'TS-S31', 'TS-S34'], $ts->where('family', 'Real 3D repairs')->pluck('code')->sort()->values()->all());
            // C5b: the multi-factor and knowledge-article jobs join their families (six there, five in the rest).
            $this->assertSame(['Accounts and access' => 7, 'Hardware' => 6, 'Help-desk shift' => 4, 'Network building' => 6, 'Network troubleshooting (command prompt)' => 6, 'Networks and connectivity' => 6, 'Security and data' => 5, 'Service desk tickets' => 7, 'Windows fix-it' => 7, 'Workshop safety and maintenance' => 4], $ts->where('family', '!=', 'Real 3D repairs')->groupBy('family')->map->count()->sortKeys()->all());
            // CW3: Cellphone Repair too.
            $cpr = Activity::query()->where('kind', 'scenario')->whereHas('version.programme', fn ($q) => $q->where('code', 'cellphone-repair'))->get();
            $this->assertCount(26, $cpr);
            $this->assertSame([5, 5, 5, 5, 5], $cpr->where('family', '!=', 'Real 3D repairs')->groupBy('family')->map->count()->values()->all());
            // Every job can be finished: playing each step's right move (for every cause) completes it with full marks.
            foreach ($ts->merge($cpr) as $a) {
                $content = (array) $a->content;
                foreach (array_column((array) ($content['variants'] ?? []), 'id') ?: [null] as $variant) {
                    $events = array_map(fn (array $st) => ['step' => $st['id'], 't' => 1] + match ($st['type']) {
                        'tap' => ['action' => 'tap', 'value' => $st['target']],
                        'choose' => ['action' => 'choose', 'value' => (string) $st['answer']],
                        'place' => ['action' => 'place', 'value' => $st['target'].'>'.$st['slot']],
                        // "*" is the learner's own words (U2-4a's ticket note): any sentence long enough.
                        'type' => ['action' => 'type', 'value' => $st['target'].'='.($st['answers'][0] === '*' ? 'Fixed it and checked it with the user.' : $st['answers'][0])],
                    }, ScenarioContent::stepsFor($content, $variant));
                    $score = ScenarioContent::score($content, $events, 'job', $variant);
                    $this->assertTrue($score['completed'] && $score['score'] === 100, "{$a->code} ({$variant}) can't be completed");
                }
            }
            $this->assertSame('Module repairs', Activity::query()->where('code', 'CPR-S03')->value('family')); // earlier simulators get a family too
            // Question banks wait as drafts: a test is published only after an SME review.
            $tests = AssessmentTask::query()->where('kind', 'test')->get();
            $this->assertCount(13, $tests);
            $this->assertTrue($tests->every(fn (AssessmentTask $t) => $t->status !== 'published' && count($t->draft['questions']) >= 9 && $t->draft['review'] === []));
        }, platform: true);

        // Running it again changes nothing: every live simulator already matches its file.
        $this->artisan('content:wave1')->expectsOutputToContain('technical-support: 0 lessons, 0 simulators, 0 question banks (drafts) added; 75 already there')->doesntExpectOutputToContain('brought up to date with their files')->assertSuccessful();

        // SC-1: a live copy older than its file (a fix made after it was loaded) is brought up to date on the next
        // deploy, with a new content version; translations stay only on steps whose English did not change. A
        // simulator a person saved in HQ is left as they made it.
        $ids = app(TenantContext::class)->runAs(null, function (): array {
            $a = Activity::query()->where('code', 'TS-S05')->firstOrFail();
            $c = (array) $a->content;
            $first = $c['steps'][0]['id'];
            $last = $c['steps'][count($c['steps']) - 1]['id'];
            $c['steps'][0]['prompt'] = 'An old wording of the first step.';
            $c['i18n'] = ['zu' => ['steps' => [$first => ['prompt' => 'Igama elidala.'], $last => ['prompt' => 'Isinyathelo sokugcina.']]]];
            $a->forceFill(['content' => $c])->save();
            $b = Activity::query()->where('code', 'TS-S08')->firstOrFail();
            $cb = (array) $b->content;
            $cb['steps'][0]['prompt'] = 'HQ wrote this.';
            $b->forceFill(['content' => $cb, 'updated_by' => User::query()->value('id')])->save();

            return [$first, $last, $a->content_version];
        }, platform: true);
        $lesson = app(TenantContext::class)->runAs(null, function (): array {
            // SC-2: lessons too. An older wording of the first block, with a translation of the first and the last block.
            $code = TechnicalSupport::LESSONS[0]['code']; // a lesson that came from a wave file
            $l = Activity::query()->where('kind', Activity::LESSON)->where('code', $code)->firstOrFail();
            $c = (array) $l->content;
            $first = $c['blocks'][0]['id'];
            $last = $c['blocks'][count($c['blocks']) - 1]['id'];
            $field = array_key_first(array_diff_key($c['blocks'][0], ['id' => 1, 'type' => 1]));
            $c['blocks'][0][$field] = 'An old wording.';
            foreach ($c['blocks'] as $k => $blk) { // a presenter video made for the live lesson
                if (array_key_exists('video_asset_id', $blk)) {
                    $c['blocks'][$k]['video_asset_id'] = 'made-in-hq';
                }
            }
            $c['i18n'] = ['zu' => [$first => [$field => 'Igama elidala.'], $last => $c['i18n']['zu'][$last] ?? []]];
            $l->forceFill(['content' => $c])->save();

            return [$l->id, $first, $field, $l->content_version];
        }, platform: true);
        $this->artisan('content:wave1')->expectsOutputToContain('2 simulators and lessons brought up to date with their files')->assertSuccessful();
        app(TenantContext::class)->runAs(null, function () use ($lesson): void {
            [$id, $first, $field, $version] = $lesson;
            $l = Activity::query()->findOrFail($id);
            $this->assertNotSame('An old wording.', $l->content['blocks'][0][$field]);
            $this->assertSame($version + 1, $l->content_version);
            $this->assertArrayNotHasKey($first, $l->content['i18n']['zu'] ?? [], 'A changed block loses its old translation');
            foreach ($l->content['blocks'] as $blk) {
                array_key_exists('video_asset_id', $blk) && $this->assertSame('made-in-hq', $blk['video_asset_id'], 'Media made for the live lesson stays');
            }
        }, platform: true);
        app(TenantContext::class)->runAs(null, function () use ($ids): void {
            $a = Activity::query()->where('code', 'TS-S05')->firstOrFail();
            $this->assertNotSame('An old wording of the first step.', $a->content['steps'][0]['prompt']);
            $this->assertSame([$ids[0], $ids[1]], [$a->content['steps'][0]['id'], $a->content['steps'][count($a->content['steps']) - 1]['id']]);
            $this->assertSame($ids[2] + 1, $a->content_version);
            $this->assertSame([$ids[1] => ['prompt' => 'Isinyathelo sokugcina.']], $a->content['i18n']['zu']['steps']);
            $this->assertSame('HQ wrote this.', Activity::query()->where('code', 'TS-S08')->firstOrFail()->content['steps'][0]['prompt']);
        }, platform: true);
    }
}
