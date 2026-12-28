<?php

declare(strict_types=1);

namespace Tests\Feature\Assessment;

use App\Learners\IdNumbers;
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
use Illuminate\Testing\TestResponse;
use Tests\Feature\Access\AccessTestCase;

/** Sprint 5.5: EISA readiness per learner and cohort, and the Statement of Results. */
final class ResultsTest extends AccessTestCase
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
        // These tests build their own assessment plan: set aside the checklists copied from the guide on publish (PE-2a).
        DB::table('assessment_tasks')->where('settings->source->from', 'curriculum')->delete();
        app(TenantContext::class)->clear();
        $programme = (string) DB::table('programmes')->where('code', 'technical-support')->value('id');
        $this->version = ProgrammeVersion::query()->where('programme_id', $programme)->where('status', 'published')->firstOrFail();
        $this->codes = DB::table('outcomes')->where('programme_version_id', $this->version->id)->orderBy('position')->limit(3)->pluck('code')->all();
        $this->test = AssessmentTask::query()->create(['programme_version_id' => $this->version->id, 'code' => 'TS-K01', 'title' => 'Knowledge test', 'component' => 'knowledge', 'kind' => 'test', 'position' => 1, 'settings' => ['pick' => 1, 'minutes' => 10, 'pass_mark' => 70], 'status' => 'published', 'content' => ['questions' => []]]);
        $this->obs = AssessmentTask::query()->create(['programme_version_id' => $this->version->id, 'code' => 'TS-P01', 'title' => 'Observed repair', 'component' => 'practical', 'kind' => 'observation', 'position' => 2, 'settings' => ['items' => ['Works safely']], 'status' => 'published', 'content' => []]);
        AssessmentTask::query()->create(['programme_version_id' => $this->version->id, 'code' => 'TS-W01', 'title' => 'Workplace logbook', 'component' => 'workplace', 'kind' => 'logbook', 'position' => 3, 'settings' => ['min_days' => 2], 'status' => 'published', 'content' => []]);
        [$this->learner, $this->enrolment] = $this->enrolled();
        [, $this->admin] = $this->person($this->ubuntu, 'tp_admin');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @return array{0: string, 1: Enrolment} */
    private function enrolled(): array
    {
        [$user, $token] = $this->person($this->ubuntu, 'learner');
        $package = Package::query()->create(['code' => 'ts'.Str::random(4), 'name' => 'TS', 'programme_id' => $this->version->programme_id, 'includes_simulators' => true, 'includes_courses' => true, 'billing' => 'term', 'term_months' => 12, 'min_seats' => 1]);

        return [$token, app(TenantContext::class)->runAs($this->ubuntu, function () use ($user, $package): Enrolment {
            $pool = LicencePool::query()->forceCreate(['package_id' => $package->id, 'programme_id' => $this->version->programme_id, 'billing' => 'term', 'term_months' => 12, 'unit_price_cents' => 1, 'seats' => 5, 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31', 'status' => 'active']);
            $cohort = Cohort::query()->create(['centre_id' => Centre::query()->create(['name' => 'Main'])->id, 'programme_id' => $this->version->programme_id, 'programme_version_id' => $this->version->id, 'name' => 'TS', 'starts_on' => '2027-02-01', 'join_code' => strtoupper(Str::random(8))]);
            $learner = Learner::query()->create(['user_id' => $user->id, 'first_names' => 'Sipho', 'surname' => 'Ndlovu', 'id_type' => 'passport', 'phone' => '+2782'.random_int(1000000, 9999999), 'status' => 'active'] + IdNumbers::protect('passport', 'P'.random_int(1000000, 9999999)));

            return Enrolment::query()->create(['learner_id' => $learner->id, 'cohort_id' => $cohort->id, 'programme_id' => $this->version->programme_id, 'programme_version_id' => $this->version->id, 'licence_pool_id' => $pool->id, 'seat_taken_at' => '2027-02-01 08:00:00', 'status' => 'active']);
        })];
    }

    private function readiness(?string $token = null): TestResponse
    {
        return $this->fresh()->getJson($this->url("/enrolments/{$this->enrolment->id}/readiness"), $this->bearer($token ?? $this->qa));
    }

    private string $qa = '';

    public function test_the_statement_of_results_needs_every_component_and_no_open_moderation(): void
    {
        [, $this->qa] = $this->person($this->ubuntu, 'moderator'); // moderators manage EISA readiness
        [$assessor, $assessorToken] = $this->person($this->ubuntu, 'assessor');
        $this->readiness()->assertOk()->assertJsonPath('data.sor_ready', false)->assertJsonPath('data.components.knowledge.done', false)
            ->assertJsonPath('data.blockers', ['component:knowledge', 'component:practical', 'component:workplace', 'qcto_details']);
        $this->fresh()->postJson($this->url("/enrolments/{$this->enrolment->id}/statement-of-results"), [], $this->bearer($this->qa))->assertUnprocessable()->assertJsonValidationErrors('sor');

        // Knowledge: a competent test. Practical: an observation signed off. Workplace: two confirmed days.
        app(TenantContext::class)->runAs($this->ubuntu, function (): void {
            TestSitting::query()->create(['enrolment_id' => $this->enrolment->id, 'assessment_task_id' => $this->test->id, 'content_version' => 1, 'attempt' => 1, 'locale' => 'en', 'status' => 'marked',
                'started_at' => now()->subHour(), 'deadline_at' => now(), 'submitted_at' => now()->subMinutes(30), 'paper' => [], 'answers' => [], 'marks' => [], 'score' => 90, 'result' => 'competent']);
            $w = Workplace::query()->create(['enrolment_id' => $this->enrolment->id, 'employer' => 'Khanya IT', 'mentor_name' => 'Thabo', 'mentor_phone' => '+27825550101', 'starts_on' => '2027-03-01']);
            foreach (['2027-03-08', '2027-03-09'] as $day) {
                LogbookEntry::query()->create(['enrolment_id' => $this->enrolment->id, 'workplace_id' => $w->id, 'client_id' => (string) Str::uuid(), 'day' => $day, 'hours' => 8, 'outcomes' => [], 'status' => 'confirmed', 'confirmed_at' => now(), 'confirmed_via' => 'link', 'confirmed_name' => 'Thabo']);
            }
        });
        $this->fresh()->postJson($this->url("/assess/enrolments/{$this->enrolment->id}/tasks/{$this->obs->id}/decisions"), ['result' => 'competent', 'observation' => [['met' => true]], 'feedback' => 'Worked safely throughout.', 'declaration' => true], $this->bearer($assessorToken))->assertCreated();

        // A new assessor's first decision is in the moderation sample, which blocks the statement until moderated.
        $this->readiness()->assertJsonPath('data.components.practical.done', false)->assertJsonPath('data.tasks.1.status', 'moderation')->assertJsonPath('data.sor_ready', false);
        $item = (string) $this->fresh()->getJson($this->url('/moderation'), $this->bearer($this->qa))->json('data.0.id');
        $this->fresh()->postJson($this->url("/moderation/{$item}"), ['verdict' => 'agreed'], $this->bearer($this->qa))->assertOk();

        $this->readiness()->assertJsonPath('data.sor_ready', true)->assertJsonPath('data.eisa_ready', false)->assertJsonPath('data.components.workplace.done', true);
        $issued = $this->fresh()->postJson($this->url("/enrolments/{$this->enrolment->id}/statement-of-results"), [], $this->bearer($this->qa))->assertCreated();
        $number = (string) $issued->json('data.sor.number');
        $this->assertMatchesRegularExpression('/^UBUNTU-SOR-2027-00001$/', $number);
        $this->assertAudited('results.sor_issued');
        $this->fresh()->postJson($this->url("/enrolments/{$this->enrolment->id}/statement-of-results"), [], $this->bearer($this->qa))->assertCreated()->assertJsonPath('data.sor.number', $number); // issued once

        $pdf = $this->fresh()->get($this->url("/enrolments/{$this->enrolment->id}/statement-of-results"), $this->bearer($this->learner))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', (string) $pdf->getContent());
        $this->assertAudited('results.sor_downloaded', ['action' => 'results.sor_downloaded']);
        $this->fresh()->get($this->url("/enrolments/{$this->enrolment->id}/statement-of-results"), $this->bearer($assessorToken) + ['Accept' => 'application/json'])->assertNotFound(); // assessors have no eisa.manage

        $cohort = $this->fresh()->getJson($this->url("/cohorts/{$this->enrolment->cohort_id}/readiness"), $this->bearer($this->qa))->assertOk();
        $cohort->assertJsonPath('data.summary.sor_issued', 1)->assertJsonPath('data.learners.0.sor.number', $number);
        $this->fresh()->getJson($this->url("/cohorts/{$this->enrolment->cohort_id}/readiness"), $this->bearer($assessorToken))->assertForbidden();
    }

    public function test_the_statement_template_carries_the_qcto_wording(): void
    {
        $view = (string) file_get_contents(resource_path('views/assessment/sor.blade.php'));
        $this->assertStringContainsString('This Statement of Results is not an Occupational Certificate.', $view);
        $this->assertStringContainsString('Developed and Maintained by Mayura Consultancy Services', $view);
    }

    public function test_the_portfolio_of_evidence_exports_the_record_but_never_camera_photos(): void
    {
        [, $this->qa] = $this->person($this->ubuntu, 'moderator');
        [, $assessorToken] = $this->person($this->ubuntu, 'assessor');
        app(TenantContext::class)->runAs($this->ubuntu, function (): void {
            $w = Workplace::query()->create(['enrolment_id' => $this->enrolment->id, 'employer' => 'Khanya IT', 'mentor_name' => 'Thabo', 'mentor_phone' => '+27825550101', 'starts_on' => '2027-03-01']);
            Storage::disk('local')->put('logbook/x/day.jpg', 'JPEGDATA');
            LogbookEntry::query()->create(['enrolment_id' => $this->enrolment->id, 'workplace_id' => $w->id, 'client_id' => (string) Str::uuid(), 'day' => '2027-03-08', 'hours' => 8, 'outcomes' => [], 'status' => 'confirmed',
                'confirmed_at' => now(), 'confirmed_via' => 'link', 'confirmed_name' => 'Thabo', 'photo_path' => 'logbook/x/day.jpg', 'photo_bytes' => 8]);
        });
        $this->fresh()->postJson($this->url("/assess/enrolments/{$this->enrolment->id}/tasks/{$this->obs->id}/decisions"), ['result' => 'not_yet', 'feedback' => 'Explain the fix.', 'observation' => [['met' => false]], 'declaration' => true], $this->bearer($assessorToken))->assertCreated();

        $this->fresh()->get($this->url("/enrolments/{$this->enrolment->id}/portfolio"), $this->bearer($assessorToken) + ['Accept' => 'application/json'])->assertForbidden();
        $res = $this->fresh()->get($this->url("/enrolments/{$this->enrolment->id}/portfolio"), $this->bearer($this->qa))->assertOk()->assertHeader('Content-Type', 'application/zip');
        $file = $res->baseResponse->getFile()->getPathname();
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($file));
        $names = array_map(fn (int $i) => (string) $zip->getNameIndex($i), range(0, $zip->numFiles - 1));
        sort($names);
        $this->assertSame(['logbook/2027-03-08.jpg', 'portfolio.pdf', 'statement-of-work-experience.pdf'], $names);
        $this->assertStringStartsWith('%PDF', (string) $zip->getFromName('portfolio.pdf'));
        $this->assertSame('JPEGDATA', $zip->getFromName('logbook/2027-03-08.jpg'));
        $zip->close();
        $this->assertAudited('results.poe_exported');

        $cohort = $this->fresh()->get($this->url("/cohorts/{$this->enrolment->cohort_id}/portfolio"), $this->bearer($this->qa))->assertOk();
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($cohort->baseResponse->getFile()->getPathname()));
        $this->assertMatchesRegularExpression('#^ndlovu-sipho-[0-9a-f]{6}/portfolio\.pdf$#', (string) collect(range(0, $zip->numFiles - 1))->map(fn ($i) => $zip->getNameIndex($i))->first(fn ($n) => str_ends_with((string) $n, 'portfolio.pdf')));
        $zip->close();
    }
}
