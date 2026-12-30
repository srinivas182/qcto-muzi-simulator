<?php

declare(strict_types=1);

namespace Tests\Feature\Learning;

use App\Content\ContentWave;
use App\Learners\IdNumbers;
use App\Learning\CourseAssessments;
use App\Learning\LearningPath;
use App\Models\Attempt;
use App\Models\Centre;
use App\Models\Cohort;
use App\Models\Enrolment;
use App\Models\Learner;
use App\Models\LicencePool;
use App\Models\Package;
use App\Models\ProgrammeVersion;
use App\Programmes\GuideImporter;
use App\Tenancy\TenantContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Access\AccessTestCase;

/** U2-2: the mid-course and final assessments (blueprint, fresh paper, Part A and B, pass rules, retake wait, plan). */
final class CourseAssessmentTest extends AccessTestCase
{
    private string $token;

    private Enrolment $enrolment;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2027-02-10 09:00:00');
        app(GuideImporter::class)->import(publish: true);
        app(ContentWave::class)->load('technical-support');
        app(TenantContext::class)->clear();
        $programme = (string) DB::table('programmes')->where('code', 'technical-support')->value('id');
        $version = ProgrammeVersion::query()->where('programme_id', $programme)->where('status', 'published')->firstOrFail();
        $package = Package::query()->create(['code' => 'ts', 'name' => 'TS', 'programme_id' => $programme, 'includes_simulators' => true, 'includes_courses' => true, 'billing' => 'term', 'term_months' => 12, 'min_seats' => 1]);
        [$user, $this->token] = $this->person($this->ubuntu, 'learner');
        $this->enrolment = app(TenantContext::class)->runAs($this->ubuntu, function () use ($user, $package, $version): Enrolment {
            $pool = LicencePool::query()->forceCreate(['package_id' => $package->id, 'programme_id' => $version->programme_id, 'billing' => 'term', 'term_months' => 12, 'unit_price_cents' => 1, 'seats' => 5, 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31', 'status' => 'active']);
            $cohort = Cohort::query()->create(['centre_id' => Centre::query()->create(['name' => 'Main'])->id, 'programme_id' => $version->programme_id, 'programme_version_id' => $version->id,
                'name' => 'TS', 'starts_on' => '2027-02-01', 'join_code' => strtoupper(Str::random(8))]);
            $learner = Learner::query()->create(['user_id' => $user->id, 'first_names' => 'Sipho', 'surname' => 'Ndlovu', 'id_type' => 'passport', 'phone' => '+2782'.random_int(1000000, 9999999), 'status' => 'active'] + IdNumbers::protect('passport', 'P'.random_int(1000000, 9999999)));

            return Enrolment::query()->create(['learner_id' => $learner->id, 'cohort_id' => $cohort->id, 'programme_id' => $version->programme_id, 'programme_version_id' => $version->id, 'licence_pool_id' => $pool->id, 'seat_taken_at' => '2027-02-01 08:00:00']);
        });
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_a_fresh_blueprinted_paper_part_a_and_b_the_pass_rules_the_retake_wait_and_the_plan(): void
    {
        $eid = $this->enrolment->id;
        $list = $this->learn('GET', "/learn/enrolments/{$eid}/course-assessments")->assertOk()->json('data');
        $this->assertSame(['mid', 'final'], array_column($list, 'stage'));
        $mid = $list[0];
        $this->assertTrue($mid['available']);
        $this->assertSame(1, $mid['jobs']);

        // Start: the paper has questions from every unit it covers, and no answers; one unseen real job.
        $paper = $this->learn('POST', "/learn/enrolments/{$eid}/course-assessments/mid")->assertCreated()->json('data');
        $this->assertSame($paper['id'], $this->learn('POST', "/learn/enrolments/{$eid}/course-assessments/mid")->json('data.id')); // resumes the open one
        $this->assertSame([], array_values(array_diff(array_column($paper['questions'], 'unit'), $mid['units']))); // only the units it covers
        $this->assertGreaterThan(1, count(array_unique(array_column($paper['questions'], 'unit'))));
        $this->assertArrayNotHasKey('answer', $paper['questions'][0]);
        $this->assertCount(1, $paper['part_b']['jobs']);

        // Part A all wrong but one unit, then the job passed: fails on the per-unit rule; a plan names the weak units.
        $key = $this->answerKey();
        $firstUnit = $paper['questions'][0]['unit'];
        $answers = array_map(fn (array $q) => ['key' => $q['key'], 'choice' => $q['unit'] === $firstUnit ? $key[$q['key']] : ($key[$q['key']] + 1) % count($q['options'])], $paper['questions']);
        $after = $this->learn('POST', "/learn/enrolments/{$eid}/course-assessments/attempts/{$paper['id']}/part-a", ['answers' => $answers])->assertOk()->json('data');
        $this->assertTrue($after['a_submitted']);
        $this->assertFalse($after['finished']); // waits for Part B
        $this->assertSame([], $after['questions']);
        $this->passJob($paper['part_b']['jobs'][0]['id'], 95);
        $done = $this->learn('GET', "/learn/enrolments/{$eid}/course-assessments/attempts/{$paper['id']}")->assertOk()->json('data');
        $this->assertTrue($done['finished']);
        $this->assertFalse($done['passed']);
        $this->assertSame(95, $done['part_b']['score']);
        $this->assertNotEmpty($done['weak_units']);
        $this->assertNotContains($firstUnit, $done['weak_units']);
        $this->assertNotNull($done['next_try_at']);
        // U5-4a (preview T3): the provider sees this paper: its reference, every question with the answer and whether it was right.
        [, $admin] = $this->person($this->ubuntu, 'tp_admin');
        $staff = $this->fresh()->getJson($this->url("/enrolments/{$eid}/course-assessments/{$paper['id']}"), $this->bearer($admin))->assertOk()->json('data');
        $this->assertMatchesRegularExpression('/^MID-[0-9A-F]{4}$/', $staff['paper']);
        $this->assertCount(count($paper['questions']), $staff['items']);
        $this->assertTrue($staff['answers_kept']);
        $first = collect($staff['items'])->firstWhere('unit', $firstUnit);
        $this->assertTrue($first['right']);
        $this->assertSame($first['right_answer'], $first['answer']);
        $this->assertFalse(collect($staff['items'])->firstWhere(fn ($q) => $q['unit'] !== $firstUnit)['right']);
        $this->assertNotSame('', $staff['unit_titles'][(string) $firstUnit]);
        $this->assertNotSame('', $staff['items'][0]['prompt']);
        // The learner can't open the staff view.
        $this->fresh()->getJson($this->url("/enrolments/{$eid}/course-assessments/{$paper['id']}"), $this->bearer($this->token))->assertForbidden();

        // A retake waits three days; then it is a fresh paper (other questions first) and another unseen job.
        $this->learn('POST', "/learn/enrolments/{$eid}/course-assessments/mid")->assertUnprocessable();
        Carbon::setTestNow('2027-02-13 10:00:00');
        $second = $this->learn('POST', "/learn/enrolments/{$eid}/course-assessments/mid")->assertCreated()->json('data');
        $this->assertSame(2, $second['attempt']);
        $this->assertNotSame(array_column($paper['questions'], 'key'), array_column($second['questions'], 'key'));
        $this->assertNotSame($paper['part_b']['jobs'][0]['id'], $second['part_b']['jobs'][0]['id']);
        $all = array_map(fn (array $q) => ['key' => $q['key'], 'choice' => $key[$q['key']]], $second['questions']);
        $this->learn('POST', "/learn/enrolments/{$eid}/course-assessments/attempts/{$second['id']}/part-a", ['answers' => $all])->assertOk();
        $this->passJob($second['part_b']['jobs'][0]['id'], 80);
        $best = $this->learn('GET', "/learn/enrolments/{$eid}/course-assessments")->json('data.0');
        $this->assertTrue($best['passed']);
        $this->assertSame(90, $best['best']); // (100 + 80) / 2
        $this->assertCount(2, $best['attempts']);
        $this->learn('POST', "/learn/enrolments/{$eid}/course-assessments/mid")->assertUnprocessable(); // passed: done

        // Time up: an unfinished attempt concludes with what it has (here nothing: 0).
        $final = $this->learn('POST', "/learn/enrolments/{$eid}/course-assessments/final")->assertCreated()->json('data');
        Carbon::setTestNow('2027-02-13 12:30:00');
        $late = $this->learn('GET', "/learn/enrolments/{$eid}/course-assessments/attempts/{$final['id']}")->json('data');
        $this->assertTrue($late['finished']);
        $this->assertSame(0, $late['score']);

        // Another learner can't see it.
        [, $other] = $this->person($this->ubuntu, 'learner');
        $this->fresh()->getJson($this->url("/learn/enrolments/{$eid}/course-assessments/attempts/{$final['id']}"), $this->bearer($other))->assertNotFound();
    }

    public function test_story_3_extra_time_and_read_aloud_hold_on_the_mid_and_final_assessments(): void
    {
        $eid = $this->enrolment->id;
        $this->assertSame(30, $this->learn('GET', "/learn/enrolments/{$eid}/course-assessments")->json('data.0.minutes'));
        app(TenantContext::class)->runAs($this->ubuntu, fn () => Enrolment::query()->whereKey($eid)->update(['accommodations' => ['extra_time' => 50, 'read_aloud' => true]]));
        $mid = $this->learn('GET', "/learn/enrolments/{$eid}/course-assessments")->json('data.0');
        $this->assertSame([45, 50, true], [$mid['minutes'], $mid['extra_time'], $mid['read_aloud']]); // 30 minutes + 50%
        $paper = $this->learn('POST', "/learn/enrolments/{$eid}/course-assessments/mid")->assertCreated()->json('data');
        $this->assertSame([50, true], [$paper['extra_time'], $paper['read_aloud']]);
        $this->assertSame((45 + CourseAssessments::JOB_MINUTES * count($paper['part_b']['jobs'])) * 60, $paper['seconds_left']); // Part A with extra time, plus each job's own time
    }

    public function test_u3_2_the_provider_reports_every_try_every_assessment_attempt_the_consolidated_mark_and_the_marks_book(): void
    {
        $eid = $this->enrolment->id;
        $pools = app(TenantContext::class)->runAs($this->ubuntu, fn () => LearningPath::unitPools($this->enrolment, 'en'));
        $withSims = array_values(array_filter(array_column($pools['units'], 'number'), fn (int $n) => $pools['sims'][$n] !== []));
        $first = $pools['sims'][$withSims[0]][0];
        $second = $pools['sims'][$withSims[1]][0];
        $this->passJob($first->id, 60, 'practice');
        $this->passJob($first->id, 90);
        $this->passJob($first->id, 70);
        $this->passJob($second->id, 50);
        $paper = $this->learn('POST', "/learn/enrolments/{$eid}/course-assessments/mid")->assertCreated()->json('data');

        [, $admin] = $this->person($this->ubuntu, 'tp_admin');
        $r = $this->fresh()->getJson($this->url("/enrolments/{$eid}/attempts"), $this->bearer($admin))->assertOk()->json('data');
        $this->assertCount(4, $r['simulators']);
        $this->assertSame(['practice', 'job', 'job', 'job'], array_reverse(array_column($r['simulators'], 'mode'))); // newest first
        $topic = collect($r['topics'])->firstWhere('unit', $withSims[0]);
        $this->assertSame(['practice' => 1, 'jobs' => 2, 'best_job' => 90], array_intersect_key($topic, ['practice' => 1, 'jobs' => 1, 'best_job' => 1]));
        // U5-4a (preview T2): the average real job, the first (for the trend), and the weakest criteria across tries.
        $this->assertSame(['avg_job' => 80, 'first_job' => 90], array_intersect_key($topic, ['avg_job' => 1, 'first_job' => 1]));
        $this->assertArrayHasKey('weak', $r);
        $this->assertArrayHasKey('critical', $r['simulators'][0]);
        // Best real job per topic, averaged over the topics with simulators (untried topics count 0).
        $this->assertSame((int) round((90 + 50) / count($r['topics'])), $r['consolidated']['mark']);
        $this->assertSame(2, $r['consolidated']['with_job']);
        $this->assertSame(['best' => null, 'tries' => 1, 'passed' => false], $r['mid']);
        $this->assertSame($paper['id'], $r['assessments'][0]['id']);

        // U5-4b (preview T4): the class consolidated over a date range, with the class row and the hardest real jobs.
        $cid = $this->enrolment->cohort_id;
        $cons = $this->fresh()->getJson($this->url("/cohorts/{$cid}/consolidated"), $this->bearer($admin))->assertOk()->json('data');
        $this->assertSame(['sim_tries' => 4, 'job_tries' => 3, 'jobs_passed' => 2, 'best_job' => 90, 'avg_job' => 70], array_intersect_key($cons['rows'][0], ['sim_tries' => 1, 'job_tries' => 1, 'jobs_passed' => 1, 'best_job' => 1, 'avg_job' => 1]));
        $this->assertContains($cons['rows'][0]['status'], ['on_track', 'at_risk']);
        $this->assertSame(3, $cons['totals']['job_tries']);
        $this->assertSame($first->title, $cons['hardest'][0]['title']); // tried twice as a real job
        $empty = $this->fresh()->getJson($this->url("/cohorts/{$cid}/consolidated?from=2030-01-01&to=2030-02-01"), $this->bearer($admin))->assertOk()->json('data');
        $this->assertSame(0, $empty['rows'][0]['sim_tries']);
        $this->fresh()->getJson($this->url("/cohorts/{$cid}/consolidated?from=2030-02-01&to=2030-01-01"), $this->bearer($admin))->assertUnprocessable();

        $book = $this->fresh()->getJson($this->url("/cohorts/{$this->enrolment->cohort_id}/marks"), $this->bearer($admin))->assertOk()->json('data.0');
        $this->assertSame(['name' => 'Sipho Ndlovu', 'consolidated' => $r['consolidated']['mark'], 'job_tries' => 3, 'jobs_passed' => 2], array_intersect_key($book, ['name' => 1, 'consolidated' => 1, 'job_tries' => 1, 'jobs_passed' => 1]));
        $csv = (string) $this->fresh()->get($this->url("/cohorts/{$this->enrolment->cohort_id}/marks.csv"), $this->bearer($admin))->assertOk()->getContent();
        $this->assertStringStartsWith('learner,consolidated_mark,topics_passed', $csv);
        $this->assertStringContainsString('"Sipho Ndlovu"', $csv);
        $tries = (string) $this->fresh()->get($this->url("/enrolments/{$eid}/attempts.csv"), $this->bearer($admin))->assertOk()->getContent();
        $this->assertStringContainsString('Mid-course assessment attempt 1', $tries);
        $this->assertAudited('reports.exported');
        // A learner can't read the provider's report.
        $this->learn('GET', "/enrolments/{$eid}/attempts")->assertForbidden();
    }

    /** @return array<string, int> */
    private function answerKey(): array
    {
        $pools = app(TenantContext::class)->runAs($this->ubuntu, fn () => LearningPath::unitPools($this->enrolment, 'en')['pools']);

        return collect($pools)->flatten(1)->pluck('answer', 'key')->all();
    }

    private function passJob(string $activityId, int $score, string $mode = 'job'): void
    {
        Carbon::setTestNow(now()->addSecond()); // in order
        app(TenantContext::class)->runAs($this->ubuntu, fn () => Attempt::query()->create([
            'client_id' => (string) Str::uuid(), 'enrolment_id' => $this->enrolment->id, 'activity_id' => $activityId, 'mode' => $mode, 'content_version' => 1,
            'started_at' => now()->subMinutes(5), 'finished_at' => now(), 'completed' => true, 'score' => $score, 'duration_seconds' => 300, 'result' => ['passed' => $score >= 70],
        ]));
    }

    /** @param array<string, mixed> $body */
    private function learn(string $method, string $path, array $body = []): TestResponse
    {
        return $this->fresh()->json($method, $this->url($path), $body, $this->bearer($this->token));
    }
}
