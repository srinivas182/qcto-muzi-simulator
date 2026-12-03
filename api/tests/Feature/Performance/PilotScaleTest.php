<?php

declare(strict_types=1);

namespace Tests\Feature\Performance;

use App\Learners\IdNumbers;
use App\Models\AssessmentDecision;
use App\Models\AssessmentTask;
use App\Models\Centre;
use App\Models\Cohort;
use App\Models\Enrolment;
use App\Models\Learner;
use App\Models\LicencePool;
use App\Models\LogbookEntry;
use App\Models\Package;
use App\Models\ProgrammeVersion;
use App\Models\TestSitting;
use App\Models\Workplace;
use App\Programmes\GuideImporter;
use App\Tenancy\TenantContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Feature\Access\AccessTestCase;

/** Sprint 5.6: the assessment screens stay fast for a 200-learner pilot (bounded queries, not one set per learner). */
final class PilotScaleTest extends AccessTestCase
{
    private ProgrammeVersion $version;

    private Enrolment $enrolment;

    private string $learner;

    private string $admin;

    private AssessmentTask $test;

    private AssessmentTask $obs;

    /** @var list<string> */
    private array $codes;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2027-03-10 16:00:00');
        Storage::fake('local');
        app(GuideImporter::class)->import(publish: true);
        app(TenantContext::class)->clear();
        $programme = (string) DB::table('programmes')->where('code', 'technical-support')->value('id');
        $this->version = ProgrammeVersion::query()->where('programme_id', $programme)->where('status', 'published')->firstOrFail();
        $this->codes = DB::table('outcomes')->where('programme_version_id', $this->version->id)->orderBy('position')->limit(3)->pluck('code')->all();
        $this->test = AssessmentTask::query()->create(['programme_version_id' => $this->version->id, 'code' => 'TS-K01', 'title' => 'Knowledge test', 'component' => 'knowledge', 'kind' => 'test', 'position' => 1, 'settings' => ['pick' => 1, 'minutes' => 10, 'pass_mark' => 70], 'status' => 'published', 'content' => ['questions' => []]]);
        $this->obs = AssessmentTask::query()->create(['programme_version_id' => $this->version->id, 'code' => 'TS-P01', 'title' => 'Observed repair', 'component' => 'practical', 'kind' => 'observation', 'position' => 2, 'settings' => ['items' => ['Works safely']], 'status' => 'published', 'content' => []]);
        AssessmentTask::query()->create(['programme_version_id' => $this->version->id, 'code' => 'TS-W01', 'title' => 'Workplace logbook', 'component' => 'workplace', 'kind' => 'logbook', 'position' => 3, 'settings' => ['min_days' => 2], 'status' => 'published', 'content' => []]);

    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function pilot(int $n): Cohort
    {
        [, $assessor] = [null, $this->person($this->ubuntu, 'assessor')[0]];
        $package = Package::query()->create(['code' => 'ts'.Str::random(4), 'name' => 'TS', 'programme_id' => $this->version->programme_id, 'includes_simulators' => true, 'includes_courses' => true, 'billing' => 'term', 'term_months' => 12, 'min_seats' => 1]);

        return app(TenantContext::class)->runAs($this->ubuntu, function () use ($n, $package, $assessor): Cohort {
            $pool = LicencePool::query()->forceCreate(['package_id' => $package->id, 'programme_id' => $this->version->programme_id, 'billing' => 'term', 'term_months' => 12, 'unit_price_cents' => 1, 'seats' => $n, 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31', 'status' => 'active']);
            $cohort = Cohort::query()->create(['centre_id' => Centre::query()->create(['name' => 'Main'])->id, 'programme_id' => $this->version->programme_id, 'programme_version_id' => $this->version->id, 'name' => 'Pilot', 'starts_on' => '2027-02-01', 'join_code' => strtoupper(Str::random(8))]);
            for ($i = 0; $i < $n; $i++) {
                $learner = Learner::query()->create(['first_names' => "Learner{$i}", 'surname' => 'Pilot', 'id_type' => 'passport', 'phone' => '+2782'.str_pad((string) $i, 7, '0', STR_PAD_LEFT), 'status' => 'active'] + IdNumbers::protect('passport', 'P'.str_pad((string) $i, 7, '0', STR_PAD_LEFT)));
                $e = Enrolment::query()->create(['learner_id' => $learner->id, 'cohort_id' => $cohort->id, 'programme_id' => $this->version->programme_id, 'programme_version_id' => $this->version->id, 'licence_pool_id' => $pool->id, 'seat_taken_at' => '2027-02-01 08:00:00', 'status' => 'active']);
                TestSitting::query()->create(['enrolment_id' => $e->id, 'assessment_task_id' => $this->test->id, 'content_version' => 1, 'attempt' => 1, 'locale' => 'en', 'status' => $i % 3 === 0 ? 'submitted' : 'marked',
                    'started_at' => now()->subHour(), 'deadline_at' => now(), 'submitted_at' => now()->subMinutes(30), 'paper' => [], 'answers' => [], 'marks' => [], 'score' => 80, 'result' => $i % 3 === 0 ? null : 'competent']);
                if ($i % 2 === 0) {
                    AssessmentDecision::query()->create(['enrolment_id' => $e->id, 'assessment_task_id' => $this->obs->id, 'round' => 1, 'result' => 'competent', 'observation' => [['item' => 'Works safely', 'met' => true, 'note' => null]], 'assessor_id' => $assessor->id, 'declared_at' => now()]);
                }
                $w = Workplace::query()->create(['enrolment_id' => $e->id, 'employer' => 'Khanya IT', 'mentor_name' => 'Thabo', 'mentor_phone' => '+27825550101', 'starts_on' => '2027-03-01']);
                LogbookEntry::query()->create(['enrolment_id' => $e->id, 'workplace_id' => $w->id, 'client_id' => (string) Str::uuid(), 'day' => '2027-03-08', 'hours' => 8, 'outcomes' => [], 'status' => 'confirmed', 'confirmed_at' => now()]);
            }

            return $cohort;
        });
    }

    /** @return array{0: int, 1: float} queries and milliseconds */
    private function measure(callable $call): array
    {
        $queries = 0;
        DB::listen(function () use (&$queries): void {
            $queries++;
        });
        $t = microtime(true);
        $call();

        return [$queries, (microtime(true) - $t) * 1000];
    }

    public function test_the_review_queue_and_eisa_readiness_for_200_learners_use_a_bounded_number_of_queries(): void
    {
        $cohort = $this->pilot(200);
        [, $qa] = $this->person($this->ubuntu, 'moderator');
        [, $assessor] = $this->person($this->ubuntu, 'assessor');

        [$q1, $ms1] = $this->measure(fn () => $this->fresh()->getJson($this->url('/assess/queue'), $this->bearer($assessor))->assertOk()->assertJsonCount(67, 'data.mark'));
        [$q2, $ms2] = $this->measure(fn () => $this->fresh()->getJson($this->url("/cohorts/{$cohort->id}/readiness"), $this->bearer($qa))->assertOk()->assertJsonPath('data.summary.total', 200));
        fwrite(STDERR, sprintf("\n  queue: %d queries, %.0f ms · readiness: %d queries, %.0f ms\n", $q1, $ms1, $q2, $ms2));
        $this->assertLessThan(60, $q1, 'The review queue must not run queries per learner.');
        $this->assertLessThan(60, $q2, 'Cohort readiness must not run queries per learner.');

        // Sprint 9: the class report and the class progress (with attendance) stay bounded too.
        [$q3, $ms3] = $this->measure(fn () => $this->fresh()->getJson($this->url("/cohorts/{$cohort->id}/report"), $this->bearer($qa))->assertOk()->assertJsonCount(200, 'data.learners'));
        [$q4, $ms4] = $this->measure(fn () => $this->fresh()->getJson($this->url("/cohorts/{$cohort->id}/progress"), $this->bearer($qa))->assertOk());
        fwrite(STDERR, sprintf("  class report: %d queries, %.0f ms · progress: %d queries, %.0f ms\n", $q3, $ms3, $q4, $ms4));
        $this->assertLessThan(60, $q3, 'The class report must not run queries per learner.');
        $this->assertLessThan(60, $q4, 'Class progress must not run queries per learner.');
    }

    public function test_a_large_cohorts_portfolio_is_built_in_the_background_for_the_person_who_asked(): void
    {
        Storage::fake('local');
        $cohort = $this->pilot(31);
        [, $qa] = $this->person($this->ubuntu, 'moderator');
        $started = $this->fresh()->get($this->url("/cohorts/{$cohort->id}/portfolio"), $this->bearer($qa))->assertStatus(202);
        $id = (string) $started->json('data.export_id');
        [, $other] = $this->person($this->ubuntu, 'moderator');
        $this->fresh()->getJson($this->url("/exports/{$id}"), $this->bearer($other))->assertNotFound(); // only the person who asked
        $this->fresh()->get($this->url("/exports/{$id}"), $this->bearer($qa))->assertOk()->assertHeader('Content-Type', 'application/zip');
        Storage::disk('local')->assertExists("exports/{$this->ubuntu->id}/{$id}.zip");
        Carbon::setTestNow(now()->addHours(25));
        $this->artisan('learning:daily')->assertSuccessful();
        Storage::disk('local')->assertMissing("exports/{$this->ubuntu->id}/{$id}.zip");
    }
}
