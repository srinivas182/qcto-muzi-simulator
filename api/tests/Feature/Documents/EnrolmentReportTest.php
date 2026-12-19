<?php

declare(strict_types=1);

namespace Tests\Feature\Documents;

use App\Learners\IdNumbers;
use App\Models\Centre;
use App\Models\Cohort;
use App\Models\Enrolment;
use App\Models\Learner;
use App\Models\LicencePool;
use App\Models\Package;
use App\Programmes\GuideImporter;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Feature\Access\AccessTestCase;

/** SF-4c: a class's SETA enrolment report, as a numbered PDF on the letterhead and a styled Excel sheet. */
final class EnrolmentReportTest extends AccessTestCase
{
    private string $admin;

    private string $cohort;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        app(GuideImporter::class)->import(publish: true);
        app(TenantContext::class)->clear();
        [, $this->admin] = $this->person($this->ubuntu, 'tp_admin');
        $programme = (string) DB::table('programmes')->where('code', 'technical-support')->value('id');
        $package = Package::query()->create(['code' => 'ts', 'name' => 'TS', 'programme_id' => $programme, 'includes_simulators' => true, 'includes_courses' => true, 'billing' => 'term', 'term_months' => 12, 'min_seats' => 1]);
        $this->cohort = app(TenantContext::class)->runAs($this->ubuntu, function () use ($programme, $package): string {
            $version = (string) DB::table('programme_versions')->where('programme_id', $programme)->where('status', 'published')->value('id');
            $pool = LicencePool::query()->forceCreate(['package_id' => $package->id, 'programme_id' => $programme, 'billing' => 'term', 'term_months' => 12, 'unit_price_cents' => 1, 'seats' => 5, 'starts_on' => now()->subMonth()->toDateString(), 'ends_on' => now()->addYear()->toDateString(), 'status' => 'active']);
            $cohort = Cohort::query()->create(['centre_id' => Centre::query()->create(['name' => 'Soweto', 'address' => '12 Vilakazi St'])->id, 'programme_id' => $programme, 'programme_version_id' => $version, 'name' => 'TS February', 'starts_on' => now()->toDateString(), 'join_code' => strtoupper(Str::random(8))]);
            foreach ([['Thandiwe', 'Mokoena', 'P0012345', '0825550101'], ['Sipho', 'Ndlovu', 'P0098765', '0825550102']] as [$first, $last, $passport, $phone]) {
                $l = Learner::query()->create(['first_names' => $first, 'surname' => $last, 'id_type' => 'passport', 'gender' => 'female', 'phone' => $phone, 'status' => 'active'] + IdNumbers::protect('passport', $passport));
                Enrolment::query()->create(['learner_id' => $l->id, 'cohort_id' => $cohort->id, 'programme_id' => $programme, 'programme_version_id' => $version, 'licence_pool_id' => $pool->id, 'seat_taken_at' => now(), 'status' => 'active']);
            }

            return $cohort->id;
        });
    }

    public function test_the_class_report_comes_as_a_numbered_pdf_and_a_styled_excel_sheet(): void
    {
        $h = $this->bearer($this->admin);
        $pdf = (string) $this->fresh()->get($this->url("/cohorts/{$this->cohort}/enrolment-report"), $h)->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent();
        $file = (string) tempnam(sys_get_temp_dir(), 'er');
        file_put_contents($file, $pdf);
        $text = (string) preg_replace('/\s+/', ' ', Process::run(['pdftotext', '-layout', $file, '-'])->output());
        foreach (['SETA enrolment report', 'Mokoena', 'P0012345', 'Ndlovu', 'TS February', 'DOC-'] as $want) {
            $this->assertStringContainsString($want, $text);
        }

        $xlsx = (string) $this->fresh()->get($this->url("/cohorts/{$this->cohort}/enrolment-report?format=xlsx"), $h)->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')->getContent();
        $path = (string) tempnam(sys_get_temp_dir(), 'er').'.xlsx';
        file_put_contents($path, $xlsx);
        $sheet = IOFactory::load($path)->getActiveSheet();
        $this->assertSame('Ubuntu Skills Academy', $sheet->getCell('A1')->getValue());
        $this->assertSame(['No.', 'Surname', 'First names', 'ID number'], array_slice($sheet->rangeToArray('A8:R8')[0], 0, 4));
        $this->assertSame(['1', 'Mokoena', 'Thandiwe', 'P0012345'], array_slice($sheet->rangeToArray('A9:R9')[0], 0, 4));
        $this->assertSame('0825550101', $sheet->getCell('L9')->getValue()); // phones keep their leading zero
        $this->assertSame('A9', $sheet->getFreezePane());
        $this->assertNotSame('', (string) $sheet->getAutoFilter()->getRange());
        $this->assertSame(2, app(TenantContext::class)->runAs($this->ubuntu, fn () => DB::table('issued_documents')->where('kind', 'enrolment_report')->count()));
        $this->assertAudited('reports.enrolment_report');

        [, $learner] = $this->person($this->ubuntu, 'learner');
        $this->fresh()->getJson($this->url("/cohorts/{$this->cohort}/enrolment-report"), $this->bearer($learner))->assertForbidden();
    }
}
