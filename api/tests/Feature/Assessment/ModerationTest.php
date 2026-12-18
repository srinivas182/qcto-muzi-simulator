<?php

declare(strict_types=1);

namespace Tests\Feature\Assessment;

use App\Documents\TemplateLibrary;
use App\Learners\IdNumbers;
use App\Learning\ScenarioContent;
use App\Models\Activity;
use App\Models\AssessmentDecision;
use App\Models\AssessmentTask;
use App\Models\Attempt;
use App\Models\Centre;
use App\Models\Cohort;
use App\Models\Enrolment;
use App\Models\Learner;
use App\Models\LicencePool;
use App\Models\Package;
use App\Models\ProgrammeVersion;
use App\Models\Role;
use App\Programmes\GuideImporter;
use App\Tenancy\TenantContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Access\AccessTestCase;

/** Sprint 5.4: internal moderation: automatic sampling, agree / send back, appeals and the report. */
final class ModerationTest extends AccessTestCase
{
    private const SCENARIO = ['scene' => 'pc-bench', 'pass_mark' => 70, 'job' => ['minutes' => 10, 'customer' => 'Thandi'], 'steps' => [
        ['id' => 'unplug', 'type' => 'tap', 'target' => 'wall-switch', 'critical' => true, 'prompt' => 'Make it safe.', 'lesson' => ['code' => 'TS-L1']],
        ['id' => 'cause', 'type' => 'choose', 'prompt' => 'Cause?', 'options' => ['PSU', 'RAM'], 'answer' => 1],
    ]];

    private ProgrammeVersion $version;

    private AssessmentTask $sim;

    private AssessmentTask $obs;

    private Activity $scenario;

    private Enrolment $enrolment;

    private string $assessor;

    private string $learnerToken;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2027-02-10 09:00:00');
        app(GuideImporter::class)->import(publish: true);
        app(TenantContext::class)->clear();
        $programme = (string) DB::table('programmes')->where('code', 'technical-support')->value('id');
        $this->version = ProgrammeVersion::query()->where('programme_id', $programme)->where('status', 'published')->firstOrFail();
        Activity::query()->create(['programme_version_id' => $this->version->id, 'kind' => 'lesson', 'code' => 'TS-L1', 'title' => 'Working safely', 'position' => 1, 'status' => 'published', 'content' => [], 'content_version' => 1]);
        $this->scenario = Activity::query()->create(['programme_version_id' => $this->version->id, 'kind' => 'scenario', 'code' => 'TS-S1', 'title' => 'Slow PC', 'position' => 2, 'status' => 'published', 'content' => ScenarioContent::clean(self::SCENARIO)[0], 'content_version' => 1]);
        $this->sim = AssessmentTask::query()->create(['programme_version_id' => $this->version->id, 'code' => 'TS-P01', 'title' => 'Fix the slow PC', 'component' => 'practical', 'kind' => 'simulator', 'activity_id' => $this->scenario->id, 'position' => 1, 'settings' => ['mode' => 'job', 'attempts' => 2], 'status' => 'published', 'content' => []]);
        $this->obs = AssessmentTask::query()->create(['programme_version_id' => $this->version->id, 'code' => 'TS-P02', 'title' => 'Observed repair', 'component' => 'practical', 'kind' => 'observation', 'position' => 2, 'settings' => ['items' => ['Works safely', 'Explains the fix to the user']], 'status' => 'published', 'content' => []]);
        $this->enrolment = $this->enrolled();
        [, $this->assessor] = $this->person($this->ubuntu, 'assessor');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function enrolled(): Enrolment
    {
        [$user, $this->learnerToken] = $this->person($this->ubuntu, 'learner');
        $package = Package::query()->create(['code' => 'ts'.Str::random(4), 'name' => 'TS', 'programme_id' => $this->version->programme_id, 'includes_simulators' => true, 'includes_courses' => true, 'billing' => 'term', 'term_months' => 12, 'min_seats' => 1]);

        return app(TenantContext::class)->runAs($this->ubuntu, function () use ($user, $package): Enrolment {
            $pool = LicencePool::query()->forceCreate(['package_id' => $package->id, 'programme_id' => $this->version->programme_id, 'billing' => 'term', 'term_months' => 12, 'unit_price_cents' => 1, 'seats' => 5, 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31', 'status' => 'active']);
            $cohort = Cohort::query()->create(['centre_id' => Centre::query()->create(['name' => 'Main'])->id, 'programme_id' => $this->version->programme_id, 'programme_version_id' => $this->version->id, 'name' => 'TS Feb', 'starts_on' => '2027-02-01', 'join_code' => strtoupper(Str::random(8))]);
            $learner = Learner::query()->create(['user_id' => $user->id, 'first_names' => 'Sipho', 'surname' => 'Ndlovu', 'id_type' => 'passport', 'phone' => '+2782'.random_int(1000000, 9999999), 'status' => 'active'] + IdNumbers::protect('passport', 'P'.random_int(1000000, 9999999)));

            return Enrolment::query()->create(['learner_id' => $learner->id, 'cohort_id' => $cohort->id, 'programme_id' => $this->version->programme_id, 'programme_version_id' => $this->version->id, 'licence_pool_id' => $pool->id, 'seat_taken_at' => '2027-02-01 08:00:00', 'status' => 'active']);
        });
    }

    /** @param list<array<string, mixed>> $events */
    private function jobRun(array $events): Attempt
    {
        $scored = ScenarioContent::score($this->scenario->content, $events, 'job');

        return app(TenantContext::class)->runAs($this->ubuntu, fn () => Attempt::query()->create([
            'client_id' => (string) Str::uuid(), 'enrolment_id' => $this->enrolment->id, 'activity_id' => $this->scenario->id, 'mode' => 'job', 'content_version' => 1,
            'started_at' => now()->subMinutes(8), 'finished_at' => now(), 'completed' => $scored['completed'], 'score' => $scored['score'], 'duration_seconds' => 480,
            'result' => ['events' => $events, 'variant' => null, 'passed' => $scored['passed'], 'critical' => $scored['critical'], 'steps' => $scored['steps']], 'device' => 'mobile',
        ]));
    }

    private function decide(array $body, ?AssessmentTask $task = null, ?string $token = null): TestResponse
    {
        $task ??= $this->sim;

        return $this->fresh()->postJson($this->url("/assess/enrolments/{$this->enrolment->id}/tasks/{$task->id}/decisions"), $body + ['declaration' => true] + (($body['result'] ?? null) === 'competent' && ! array_key_exists('feedback', $body) ? ['feedback' => 'Worked safely and fixed the fault.'] : []), $this->bearer($token ?? $this->assessor));
    }

    private function moderator(): string
    {
        return $this->person($this->ubuntu, 'moderator')[1];
    }

    private function bad(): Attempt
    {
        return $this->jobRun([['step' => 'unplug', 'action' => 'tap', 'value' => 'case-lid', 't' => 4000], ['step' => 'unplug', 'action' => 'tap', 'value' => 'wall-switch', 't' => 9000], ['step' => 'cause', 'action' => 'choose', 'value' => '1', 't' => 20000]]);
    }

    public function test_not_yet_results_are_moderated_and_a_sent_back_decision_no_longer_counts(): void
    {
        $run = $this->bad();
        $decision = (string) $this->decide(['result' => 'not_yet', 'attempt_id' => $run->id, 'feedback' => 'Switch off first.'])->assertCreated()->json('data.id');
        $mod = $this->moderator();
        $queue = $this->fresh()->getJson($this->url('/moderation'), $this->bearer($mod))->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.reason', 'not_yet')->assertJsonPath('data.0.learner', 'Sipho Ndlovu')->assertJsonPath('data.0.task.code', 'TS-P01');
        $id = (string) $queue->json('data.0.id');
        $this->fresh()->getJson($this->url("/moderation/{$id}"), $this->bearer($mod))->assertOk()->assertJsonPath('data.evidence.attempt_id', $run->id);
        $this->fresh()->getJson($this->url('/moderation'), $this->bearer($this->assessor))->assertForbidden(); // assessors do not moderate

        $this->fresh()->postJson($this->url("/moderation/{$id}"), ['verdict' => 'sent_back'], $this->bearer($mod))->assertUnprocessable()->assertJsonValidationErrors('note');
        $this->fresh()->postJson($this->url("/moderation/{$id}"), ['verdict' => 'sent_back', 'note' => 'The learner did switch off at the wall in the end. Judge the whole run.'], $this->bearer($mod))
            ->assertOk()->assertJsonPath('data.status', 'sent_back');
        $this->assertAudited('moderation.sent_back');
        $this->fresh()->postJson($this->url("/moderation/{$id}"), ['verdict' => 'agreed'], $this->bearer($mod))->assertUnprocessable(); // already moderated

        // The decision is withdrawn: the run is back in the assessor's queue, and the opportunity is not used up.
        $this->fresh()->getJson($this->url('/assess/queue'), $this->bearer($this->assessor))->assertJsonPath('data.runs.0.id', $run->id)->assertJsonPath('data.runs.0.round', 1);
        $mine = collect($this->fresh()->getJson($this->url("/learn/enrolments/{$this->enrolment->id}/assessments"), $this->bearer($this->learnerToken))->json('data'))->firstWhere('code', 'TS-P01');
        $this->assertNull($mine['result']);
        $this->assertSame(0, $mine['attempts_used']);
        $this->assertNotNull(app(TenantContext::class)->runAs($this->ubuntu, fn () => AssessmentDecision::query()->withoutGlobalScope('active')->find($decision)?->withdrawn_at));
        $this->decide(['result' => 'competent', 'attempt_id' => $run->id])->assertCreated()->assertJsonPath('data.round', 1);
    }

    public function test_a_new_assessors_first_decisions_are_sampled_and_nobody_moderates_their_own(): void
    {
        [$both, $bothToken] = $this->person($this->ubuntu, 'assessor');
        app(TenantContext::class)->runAs($this->ubuntu, fn () => $both->roles()->attach(Role::query()->where('key', 'moderator')->firstOrFail()->id, ['tenant_id' => $this->ubuntu->id]));
        $good = $this->jobRun([['step' => 'unplug', 'action' => 'tap', 'value' => 'wall-switch', 't' => 3000], ['step' => 'cause', 'action' => 'choose', 'value' => '1', 't' => 9000]]);
        $this->decide(['result' => 'competent', 'attempt_id' => $good->id], token: $bothToken)->assertCreated();
        $item = $this->fresh()->getJson($this->url('/moderation'), $this->bearer($this->moderator()))->assertJsonPath('data.0.reason', 'new_assessor')->json('data.0.id');
        $this->fresh()->postJson($this->url("/moderation/{$item}"), ['verdict' => 'agreed'], $this->bearer($bothToken))->assertUnprocessable()->assertJsonValidationErrors('verdict');
        $this->fresh()->postJson($this->url("/moderation/{$item}"), ['verdict' => 'agreed', 'note' => 'Sound.'], $this->bearer($this->moderator()))->assertOk()->assertJsonPath('data.status', 'agreed');

        $report = $this->fresh()->getJson($this->url('/moderation/report'), $this->bearer($this->moderator()))->assertOk();
        $row = collect($report->json('data.assessors'))->firstWhere('judgements', 1);
        $this->assertSame(['sampled' => 1, 'agreed' => 1, 'agreement' => 100], array_intersect_key($row, ['sampled' => 0, 'agreed' => 0, 'agreement' => 0]));
        $csv = $this->fresh()->get($this->url('/moderation/report?format=csv'), $this->bearer($this->moderator()))->assertOk();
        $this->assertStringContainsString('Agreement %', (string) $csv->streamedContent());
    }

    public function test_a_learner_appeals_once_within_14_days_and_sees_the_outcome(): void
    {
        $run = $this->bad();
        $decision = (string) $this->decide(['result' => 'not_yet', 'attempt_id' => $run->id, 'feedback' => 'Switch off first.'])->assertCreated()->json('data.id');
        $item = fn () => collect($this->fresh()->getJson($this->url("/learn/enrolments/{$this->enrolment->id}/assessments"), $this->bearer($this->learnerToken))->json('data'))->firstWhere('code', 'TS-P01');
        $this->assertTrue($item()['appeal']['can']);
        $appeal = fn (string $text) => $this->fresh()->postJson($this->url('/learn/appeals'), ['subject_type' => 'decision', 'subject_id' => $decision, 'text' => $text], $this->bearer($this->learnerToken));
        $appeal('I switched off at the wall before opening anything.')->assertCreated();
        $this->assertAudited('moderation.appealed');
        $appeal('Again, please look at it.')->assertUnprocessable()->assertJsonValidationErrors('appeal');
        $this->assertFalse($item()['appeal']['can']);
        $this->assertSame('open', $item()['appeal']['status']);
        [$other] = [$this->person($this->ubuntu, 'learner')[1]];
        $this->fresh()->postJson($this->url('/learn/appeals'), ['subject_type' => 'decision', 'subject_id' => $decision, 'text' => 'Not mine at all.'], $this->bearer($other))->assertNotFound();

        // Appeals come first in the moderator's queue; an upheld appeal keeps the result and tells the learner why.
        $queue = $this->fresh()->getJson($this->url('/moderation'), $this->bearer($this->moderator()))->assertJsonPath('data.0.reason', 'appeal')->assertJsonPath('data.0.appeal_text', 'I switched off at the wall before opening anything.');
        $this->fresh()->postJson($this->url('/moderation/'.$queue->json('data.0.id')), ['verdict' => 'agreed', 'note' => 'The case was opened before switching off. The result stands.'], $this->bearer($this->moderator()))->assertOk();
        $this->assertSame('agreed', $item()['appeal']['status']);
        $this->assertSame('The case was opened before switching off. The result stands.', $item()['appeal']['note']);

        Carbon::setTestNow('2027-03-01 09:00:00'); // too late for a new appeal
        $late = $this->jobRun([['step' => 'unplug', 'action' => 'tap', 'value' => 'case-lid', 't' => 1]]);
        Carbon::setTestNow('2027-02-10 10:00:00');
        $d2 = (string) $this->decide(['result' => 'not_yet', 'attempt_id' => $late->id, 'feedback' => 'Again.'])->assertCreated()->json('data.id');
        Carbon::setTestNow('2027-03-01 09:00:00');
        $this->fresh()->postJson($this->url('/learn/appeals'), ['subject_type' => 'decision', 'subject_id' => $d2, 'text' => 'Please look at this again.'], $this->bearer($this->learnerToken))->assertUnprocessable();
    }

    public function test_the_provider_sets_the_sampling_rate(): void
    {
        [, $admin] = $this->person($this->ubuntu, 'tp_admin');
        $this->fresh()->putJson($this->url('/academy/moderation'), ['rate' => 2], $this->bearer($admin))->assertUnprocessable();
        $this->fresh()->putJson($this->url('/academy/moderation'), ['rate' => 25], $this->bearer($admin))->assertOk()->assertJsonPath('data.rate', 25);
        $this->fresh()->getJson($this->url('/academy/assessment'), $this->bearer($admin))->assertJsonPath('data.moderation_rate', 25);
        $this->assertAudited('moderation.rate_changed');
    }

    /** U7-4a: the sample is checked across every stratum and topped up; interim per module; the report on the SETA template. */
    public function test_the_sample_covers_every_stratum_after_a_top_up_and_the_report_is_made_on_the_template(): void
    {
        Storage::fake('local');
        [$a1] = $this->person($this->ubuntu, 'assessor', ['email' => 'a1@ubuntu.test']);
        [$a2] = $this->person($this->ubuntu, 'assessor', ['email' => 'a2@ubuntu.test']);
        $cohort = app(TenantContext::class)->runAs($this->ubuntu, function () use ($a1, $a2): Cohort {
            $cohort = Cohort::query()->findOrFail($this->enrolment->cohort_id);
            LicencePool::query()->whereKey($this->enrolment->licence_pool_id)->update(['seats' => 20]);
            foreach ([['female', 'BA'], ['male', 'BA'], ['female', 'WH'], ['male', 'CA'], ['female', 'BA'], ['male', 'BI'], ['female', 'BA'], ['male', 'BA']] as $n => [$gender, $equity]) {
                $l = Learner::query()->create(['first_names' => "L{$n}", 'surname' => 'Test', 'gender' => $gender, 'equity_encrypted' => $equity, 'id_type' => 'passport', 'status' => 'active'] + IdNumbers::protect('passport', 'Q'.(1000000 + $n)));
                $e = Enrolment::query()->create(['learner_id' => $l->id, 'cohort_id' => $cohort->id, 'programme_id' => $this->version->programme_id, 'programme_version_id' => $this->version->id, 'licence_pool_id' => $this->enrolment->licence_pool_id, 'seat_taken_at' => now(), 'status' => 'active']);
                AssessmentDecision::query()->create(['enrolment_id' => $e->id, 'assessment_task_id' => $this->obs->id, 'round' => 1, 'result' => $n === 3 ? 'not_yet' : 'competent', 'links' => [],
                    'observation' => [], 'assessor_id' => $n % 2 === 0 ? $a1->id : $a2->id, 'declared_at' => now()]);
            }

            return $cohort;
        });
        $mod = $this->moderator();
        $before = $this->fresh()->getJson($this->url("/cohorts/{$cohort->id}/moderation/coverage"), $this->bearer($mod))->assertOk()->json('data');
        $this->assertSame([8, 0, 25], [$before['judgements'], $before['moderated'], $before['rate_target']]);
        $this->assertGreaterThan(0, $before['short']);
        $this->assertSame(['female', 'male'], array_column($before['dimensions']['gender'], 'value'));

        $after = $this->fresh()->postJson($this->url("/cohorts/{$cohort->id}/moderation/top-up"), [], $this->bearer($mod))->assertOk()->json('data');
        $this->assertSame(0, $after['short']);
        $this->assertGreaterThanOrEqual(25, $after['rate']);
        foreach (['assessor', 'gender', 'equity', 'result'] as $dim) {
            foreach ($after['dimensions'][$dim] as $row) {
                $this->assertGreaterThan(0, $row['moderated'], "{$dim} {$row['value']} has a moderated judgement");
            }
        }
        $this->assertAudited('moderation.topped_up');
        $this->assertSame(['practical'], $after['modules']);
        $interim = $this->fresh()->postJson($this->url("/cohorts/{$cohort->id}/moderation/top-up"), ['module' => 'practical'], $this->bearer($mod))->assertOk()->json('data');
        $this->assertSame(0, $interim['added']); // already covered

        app(TemplateLibrary::class)->ensureStarters();
        $this->fresh()->postJson($this->url("/cohorts/{$cohort->id}/moderation/report-document"), [], $this->bearer($mod))->assertCreated()->assertJsonStructure(['data' => ['id', 'number', 'missing']]);
        $this->fresh()->getJson($this->url("/cohorts/{$cohort->id}/moderation/coverage"), $this->bearer($this->assessor))->assertForbidden();
    }
}
