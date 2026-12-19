<?php

declare(strict_types=1);

namespace Tests\Feature\Exit;

use App\Documents\TemplateLibrary;
use App\Learners\IdNumbers;
use App\Models\AssessmentDecision;
use App\Models\AssessmentTask;
use App\Models\Centre;
use App\Models\Cohort;
use App\Models\Enrolment;
use App\Models\GeneratedDocument;
use App\Models\Learner;
use App\Models\LicencePool;
use App\Models\Package;
use App\Models\ProgrammeVersion;
use App\Programmes\GuideImporter;
use App\Tenancy\TenantContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Feature\Access\AccessTestCase;

/** U7-5b: exit blocked until the file is complete, steps by route in order, SETA queries, and exit verification. */
final class ExitTest extends AccessTestCase
{
    private Cohort $cohort;

    private string $programme;

    private string $tp;

    /** @var array<string, string> */
    private array $e = [];

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2027-06-10 09:00:00');
        Storage::fake('local');
        app(GuideImporter::class)->import(publish: true);
        app(TemplateLibrary::class)->ensureStarters();
        app(TenantContext::class)->clear();
        $this->programme = (string) DB::table('programmes')->where('code', 'technical-support')->value('id');
        DB::table('programmes')->where('id', $this->programme)->update(['route' => 'qcto', 'route_confirmed_at' => now()]);
        $version = ProgrammeVersion::query()->where('programme_id', $this->programme)->where('status', 'published')->firstOrFail();
        AssessmentTask::query()->where('programme_version_id', $version->id)->update(['status' => 'retired']);
        $task = AssessmentTask::query()->create(['programme_version_id' => $version->id, 'code' => 'PM-01', 'title' => 'Observed repair', 'component' => 'practical', 'kind' => 'observation', 'position' => 1, 'settings' => ['items' => ['Works safely']], 'status' => 'published', 'content' => [], 'required' => true]);
        [, $this->tp] = $this->person($this->ubuntu, 'tp_admin');
        [$assessor] = $this->person($this->ubuntu, 'assessor');
        $package = Package::query()->create(['code' => 'ts', 'name' => 'TS', 'programme_id' => $this->programme, 'includes_simulators' => true, 'includes_courses' => true, 'billing' => 'term', 'term_months' => 12, 'min_seats' => 1]);
        $this->cohort = app(TenantContext::class)->runAs($this->ubuntu, function () use ($package, $version, $task, $assessor): Cohort {
            $pool = LicencePool::query()->forceCreate(['package_id' => $package->id, 'programme_id' => $this->programme, 'billing' => 'term', 'term_months' => 12, 'unit_price_cents' => 1, 'seats' => 5, 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31', 'status' => 'active']);
            $cohort = Cohort::query()->create(['centre_id' => Centre::query()->create(['name' => 'Soweto'])->id, 'programme_id' => $this->programme, 'programme_version_id' => $version->id, 'name' => 'TS Feb', 'starts_on' => '2027-02-01', 'join_code' => strtoupper(Str::random(8))]);
            foreach (['Sipho' => '8001015009087', 'Lindiwe' => '9001014800089'] as $first => $id) {
                $l = Learner::query()->create(['first_names' => $first, 'surname' => 'Ndlovu', 'id_type' => 'sa_id', 'status' => 'active', 'gender' => 'F', 'date_of_birth' => '1990-01-01'] + IdNumbers::protect('sa_id', $id));
                $l->forceFill(['title' => 'Ms', 'equity_encrypted' => 'BA', 'socioeconomic_code' => '02', 'disability_encrypted' => ['status' => 'N'], 'province_code' => '7', 'stats_area_code' => '79800',
                    'home_address' => ['line1' => '12 Vilakazi Street', 'line3' => 'Soweto', 'postal_code' => '0181'], 'flc_code' => '03', 'popi_agreed_at' => now(),
                    'nationality_code' => 'SA', 'home_language' => 'Zul', 'citizen_status' => 'SA', 'immigrant_status' => '03'])->save();
                $e = Enrolment::query()->create(['learner_id' => $l->id, 'cohort_id' => $cohort->id, 'programme_id' => $this->programme, 'programme_version_id' => $version->id, 'licence_pool_id' => $pool->id, 'seat_taken_at' => '2027-02-01', 'status' => 'active']);
                $this->e[$first] = $e->id;
            }
            AssessmentDecision::query()->create(['enrolment_id' => $this->e['Sipho'], 'assessment_task_id' => $task->id, 'round' => 1, 'result' => 'competent', 'feedback' => 'Worked safely.', 'observation' => [['item' => 'Works safely', 'met' => true, 'note' => null]], 'assessor_id' => $assessor->id, 'declared_at' => now()]);

            return $cohort;
        });
        app(TenantContext::class)->clear();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @return array<string, string> */
    private function h(): array
    {
        return $this->bearer($this->tp) + ['Accept' => 'application/json'];
    }

    public function test_exit_waits_for_a_complete_file_steps_run_in_order_and_an_open_seta_query_blocks(): void
    {
        $exit = $this->fresh()->getJson($this->url("/cohorts/{$this->cohort->id}/exit"), $this->h())->assertOk()->json('data');
        $this->assertSame(['qcto', 1, 1], [$exit['route'], $exit['ready'], $exit['blocked']]);
        $rows = collect($exit['learners'])->keyBy('learner');
        $this->assertSame(['results'], $rows['Lindiwe Ndlovu']['missing']);
        $this->assertSame(['ok', 'na', 'na'], [$rows['Sipho Ndlovu']['items']['results'], $rows['Sipho Ndlovu']['items']['agreement'], $rows['Sipho Ndlovu']['items']['stipends']]);

        $step = fn (string $who, string $key) => $this->fresh()->putJson($this->url("/enrolments/{$this->e[$who]}/exit-steps/{$key}"), ['done_on' => '2027-06-09', 'reference' => 'REF-1'], $this->h());
        $step('Lindiwe', 'sowe')->assertUnprocessable()->assertJsonPath('errors.file', ['results']); // file incomplete
        $step('Sipho', 'sor')->assertUnprocessable()->assertJsonValidationErrors('key'); // issued from Results
        $step('Sipho', 'sowe')->assertUnprocessable()->assertJsonValidationErrors('key'); // the SoR comes first
        $step('Sipho', 'exit_verification')->assertUnprocessable()->assertJsonValidationErrors('key'); // legacy step on a QCTO programme

        app(TenantContext::class)->runAs($this->ubuntu, fn () => Enrolment::query()->whereKey($this->e['Sipho'])->update(['sor_number' => 'SOR-0001', 'sor_issued_on' => '2027-06-01']));
        $step('Sipho', 'sowe')->assertOk()->assertJsonPath('data.steps.1.done', true);

        // The SETA asks for a correction on Sipho's file: exit stops until it is closed with what was done.
        $q = $this->fresh()->postJson($this->url('/seta-queries'), ['enrolment_id' => $this->e['Sipho'], 'summary' => 'ID copy on file is not certified.', 'due_on' => '2027-06-05'], $this->h())->assertCreated()->json('data.id');
        $this->assertTrue($this->fresh()->getJson($this->url('/seta-queries?status=open'), $this->h())->json('data.0.late'));
        $step('Sipho', 'eisa_registration')->assertUnprocessable()->assertJsonPath('errors.file', ['queries']);
        $this->fresh()->post($this->url("/seta-queries/{$q}/close"), ['closing_note' => 'ok'], $this->h())->assertUnprocessable();
        $this->fresh()->post($this->url("/seta-queries/{$q}/close"), ['closing_note' => 'Certified copy uploaded and sent.', 'evidence' => UploadedFile::fake()->createWithContent('c.pdf', '%PDF-1.4 c')], $this->h())->assertOk();
        $this->fresh()->get($this->url("/seta-queries/{$q}/evidence"), $this->h())->assertOk()->assertHeader('Content-Type', 'application/pdf');
        foreach (['eisa_registration', 'eisa_result', 'certificate'] as $key) {
            $step('Sipho', $key)->assertOk();
        }
        $this->assertSame(1, $this->fresh()->getJson($this->url("/cohorts/{$this->cohort->id}/exit"), $this->h())->json('data.exited'));
        $this->assertAudited('exit.step_recorded');
        $this->assertAudited('seta_query.closed');
    }

    public function test_legacy_classes_get_the_exit_verification_application_with_the_achievement_matrix(): void
    {
        $url = $this->url("/cohorts/{$this->cohort->id}/exit/verification");
        $this->fresh()->postJson($url, [], $this->h())->assertUnprocessable()->assertJsonValidationErrors('route'); // QCTO programmes end with the EISA
        DB::table('programmes')->where('id', $this->programme)->update(['route' => 'legacy']);
        $doc = $this->fresh()->postJson($url, [], $this->h())->assertCreated()->json('data');
        $path = app(TenantContext::class)->runAs($this->ubuntu, fn () => (string) GeneratedDocument::query()->findOrFail($doc['id'])->file_path);
        $text = (string) shell_exec('pdftotext '.escapeshellarg(Storage::disk('local')->path($path)).' -');
        $this->assertStringContainsString('Achievement matrix', $text);
        $this->assertStringContainsString('Sipho Ndlovu', $text); // only learners whose file is complete
        $this->assertStringNotContainsString('Lindiwe', $text);
        $this->assertStringContainsString('PM-01', $text);

        [$manager, $cm] = $this->person($this->ubuntu, 'centre_manager', ['email' => 'cm@ubuntu.test']);
        $durban = app(TenantContext::class)->runAs($this->ubuntu, fn () => Centre::query()->create(['name' => 'Durban'])->id);
        app(TenantContext::class)->runAs($this->ubuntu, fn () => DB::table('role_user')->where('user_id', $manager->id)->update(['centre_id' => $durban]));
        $this->fresh()->getJson($this->url("/cohorts/{$this->cohort->id}/exit"), $this->bearer($cm) + ['Accept' => 'application/json'])->assertNotFound(); // another centre (CS-2: hidden, not just refused)
    }
}
