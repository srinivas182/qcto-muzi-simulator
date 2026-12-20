<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use App\Learners\IdNumbers;
use App\Models\AssessmentDecision;
use App\Models\AssessmentTask;
use App\Models\Centre;
use App\Models\Cohort;
use App\Models\Enrolment;
use App\Models\Learner;
use App\Models\LicencePool;
use App\Models\Package;
use App\Models\PractitionerRegistration;
use App\Models\Project;
use App\Programmes\GuideImporter;
use App\Reports\Seta\MictNlrd;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Tests\Feature\Access\AccessTestCase;

/** SF-4a-3: a class exports MICT SETA's NLRD bulk-upload sheet, and names each learner's missing columns. */
final class MictNlrdTest extends AccessTestCase
{
    private string $admin;

    private string $cohort;

    private string $assessor;

    protected function setUp(): void
    {
        parent::setUp();
        app(GuideImporter::class)->import(publish: true);
        app(TenantContext::class)->clear();
        [$assessor, $this->admin] = $this->person($this->ubuntu, 'tp_admin');
        $this->assessor = $assessor->id;
        DB::table('tenants')->where('id', $this->ubuntu->id)->update(['accreditation_number' => 'MICT/ACC/0042', 'legal_name' => 'Ubuntu Skills Academy (Pty) Ltd']);
        $programme = (string) DB::table('programmes')->where('code', 'technical-support')->value('id');
        $package = Package::query()->create(['code' => 'ts', 'name' => 'TS', 'programme_id' => $programme, 'includes_simulators' => true, 'includes_courses' => true, 'billing' => 'term', 'term_months' => 12, 'min_seats' => 1]);
        $this->cohort = app(TenantContext::class)->runAs($this->ubuntu, function () use ($programme, $package, $assessor): string {
            $version = (string) DB::table('programme_versions')->where('programme_id', $programme)->where('status', 'published')->value('id');
            $pool = LicencePool::query()->forceCreate(['package_id' => $package->id, 'programme_id' => $programme, 'billing' => 'term', 'term_months' => 12, 'unit_price_cents' => 1, 'seats' => 5, 'starts_on' => now()->subMonth()->toDateString(), 'ends_on' => now()->addYear()->toDateString(), 'status' => 'active']);
            $cohort = Cohort::query()->create(['centre_id' => Centre::query()->create(['name' => 'Soweto'])->id, 'programme_id' => $programme, 'programme_version_id' => $version, 'name' => 'TS February',
                'starts_on' => '2027-02-01', 'ends_on' => '2027-11-30', 'qcto_qualification_id' => '118707', 'join_code' => strtoupper(Str::random(8))]);
            $full = ['title' => 'Ms', 'date_of_birth' => '2002-01-01', 'gender' => 'female', 'nationality_code' => 'SA', 'home_language' => 'zu', 'citizen_status' => 'SA',
                'socioeconomic_code' => '02', 'disability_encrypted' => ['status' => 'N'], 'phone' => '+27825550101', 'email' => 'thandiwe@example.test', 'province_code' => '7',
                'home_address' => ['line1' => '12 Vilakazi Street', 'line2' => 'Orlando West', 'line3' => 'Soweto', 'postal_code' => '1804']];
            $ids = [];
            foreach ([['Thandiwe', 'Mokoena', 'sa_id', '0201015009087', 'MICT-SOR-0001', $full], ['Sipho', 'Ndlovu', 'passport', 'P0098765', null, []]] as [$first, $last, $type, $id, $sor, $extra]) {
                $l = Learner::query()->create(['first_names' => $first, 'surname' => $last, 'id_type' => $type, 'status' => 'active'] + $extra + IdNumbers::protect($type, $id));
                $ids[] = Enrolment::query()->create(['learner_id' => $l->id, 'cohort_id' => $cohort->id, 'programme_id' => $programme, 'programme_version_id' => $version, 'licence_pool_id' => $pool->id,
                    'seat_taken_at' => '2027-02-01 08:00:00', 'status' => 'active', 'sor_number' => $sor, 'sor_issued_on' => $sor === null ? null : '2027-11-30'])->id;
            }
            $task = AssessmentTask::query()->create(['programme_version_id' => $version, 'code' => 'PM-01', 'title' => 'Observed repair', 'component' => 'practical', 'kind' => 'observation', 'position' => 1, 'settings' => ['items' => ['Works safely']], 'status' => 'published', 'content' => [], 'required' => true])->id;
            AssessmentDecision::query()->forceCreate(['enrolment_id' => $ids[0], 'assessment_task_id' => $task, 'round' => 1, 'result' => 'competent', 'assessor_id' => $assessor->id, 'declared_at' => '2027-11-20 10:00:00']);

            return $cohort->id;
        });
    }

    public function test_the_class_exports_micts_nlrd_sheet_and_lists_what_is_missing(): void
    {
        $h = $this->bearer($this->admin);
        $nlrd = $this->fresh()->getJson($this->url("/cohorts/{$this->cohort}/mict"), $h)->assertOk()->json('data.nlrd');
        $this->assertSame([2, 0], [$nlrd['learners'], $nlrd['complete']]);
        // Thandiwe is competent: her details are complete, but registration numbers (SF-4a-1) and the moderation date are not there yet.
        $this->assertSame(['name' => 'Thandiwe Mokoena', 'columns' => ['ASSESSOR REGISTRATION NUMBER', 'MODERATOR REGISTRATION NUMBER', 'MODERATION DATE']], $nlrd['missing'][0]);
        $this->assertSame('Sipho Ndlovu', $nlrd['missing'][1]['name']);
        $this->assertContains('DATE OF BIRTH', $nlrd['missing'][1]['columns']);
        $this->assertNotContains('ACHIEVEMENT DATE', $nlrd['missing'][1]['columns']); // still enrolled: no achievement columns needed

        $s = $this->sheet($this->fresh()->get($this->url("/cohorts/{$this->cohort}/mict/nlrd.xlsx"), $h)->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')->getContent());
        $this->assertSame(MictNlrd::COLUMNS, $s->rangeToArray('A1:AL1')[0]);
        $this->assertCount(38, MictNlrd::COLUMNS);
        $row = array_combine(MictNlrd::COLUMNS, $s->rangeToArray('A2:AL2', null, false, false)[0]);
        $this->assertSame([1, 'Mokoena', 'Thandiwe', '0201015009087', '533', 'Ms', 'F', 'SA', 'Zul', 'SA', '02', 'N', '0825550101'],
            [$row['NO'], $row['SURNAME'], $row['NAME'], $row['ID NO'], $row['ID TYPE'], $row['TITTLE'], $row['GENDER'], $row['NATIONALITY'], $row['HOME LANGUAGE'],
                $row['CITIZIENSHIP'], $row['SOCIO-ECONOMIC STATUS'], $row['DISABILITY STATUS'], $row['CELLPHONE NUMBER']]);
        $this->assertSame(['118707', 'Competent', 'Ubuntu Skills Academy (Pty) Ltd', '12 Vilakazi Street', '7', '1804', '12 Vilakazi Street'],
            [$row['QUALIFICATION ID'], $row['ACHIEVEMENT STATUS'], $row['TRAINING PROVIDER'], $row['HOME ADDRESS LINE 1'], $row['PROVINCE'], $row['HOME ADDRESS POSTAL CODE'], $row['POSTAL ADDRESS LINE 1']]);
        $d = fn (mixed $v) => ExcelDate::excelToDateTimeObject((float) $v)->format('Y-m-d');
        $this->assertSame(['2002-01-01', '2027-02-01', '2027-11-30', '2027-11-20', '2027-11-30'],
            [$d($row['DATE OF BIRTH']), $d($row['DATE OF ENROLLMENT']), $d($row['END DATE OF PROGRAM']), $d($row['ASSESSMENTS DATE']), $d($row['ACHIEVEMENT DATE'])]);
        $this->assertSame(['Ndlovu', 'P0098765', '527', 'Enrolled'], [$s->getCell('B3')->getValue(), $s->getCell('E3')->getValue(), $s->getCell('G3')->getValue(), $s->getCell('W3')->getValue()]);
        $this->assertNull($s->getCell('A4')->getValue());
        $this->assertAudited('seta.mict_nlrd_exported');

        [, $learner] = $this->person($this->ubuntu, 'learner');
        $this->fresh()->get($this->url("/cohorts/{$this->cohort}/mict/nlrd.xlsx"), $this->bearer($learner))->assertForbidden();

        // SF-4a-1: once the assessor's MICT registration is on Verification documents, it fills the column.
        app(TenantContext::class)->runAs($this->ubuntu, fn () => PractitionerRegistration::query()->create(['user_id' => $this->assessor, 'role' => 'assessor', 'registration_number' => 'MICT-ASS-1234']));
        $this->assertSame(['MODERATOR REGISTRATION NUMBER', 'MODERATION DATE'], $this->fresh()->getJson($this->url("/cohorts/{$this->cohort}/mict"), $h)->json('data.nlrd.missing.0.columns'));
        $s = $this->sheet($this->fresh()->get($this->url("/cohorts/{$this->cohort}/mict/nlrd.xlsx"), $h)->getContent());
        $this->assertSame('MICT-ASS-1234', $s->getCell('Y2')->getValue());
    }

    public function test_a_learnership_class_needs_its_registration_number(): void
    {
        app(TenantContext::class)->runAs($this->ubuntu, function (): void {
            $project = Project::query()->forceCreate(['name' => 'MICT learnership 2027', 'funding_seta' => 'MICT', 'type' => 'learnership', 'programme_ids' => [],
                'intake_target' => 10, 'starts_on' => '2027-02-01', 'ends_on' => '2027-11-30', 'sla' => []])->id;
            DB::table('cohorts')->where('id', $this->cohort)->update(['project_id' => $project]);
        });
        $missing = $this->fresh()->getJson($this->url("/cohorts/{$this->cohort}/mict"), $this->bearer($this->admin))->json('data.nlrd.missing.0.columns');
        $this->assertContains('LEARNERSHIP REGISTRATIOJN NUMBER', $missing);
    }

    private function sheet(string|false $bytes): Worksheet
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'nlrd').'.xlsx';
        file_put_contents($path, (string) $bytes);

        return IOFactory::load($path)->getActiveSheet();
    }
}
