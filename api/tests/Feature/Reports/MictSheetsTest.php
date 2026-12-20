<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use App\Learners\IdNumbers;
use App\Models\Centre;
use App\Models\Cohort;
use App\Models\Enrolment;
use App\Models\Learner;
use App\Models\LicencePool;
use App\Models\Package;
use App\Programmes\GuideImporter;
use App\Programmes\UnitStandards;
use App\Reports\Seta\MictSheets;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Tests\Feature\Access\AccessTestCase;

/** SF-4a-2: HQ keeps a legacy programme's unit standards; a class exports MICT SETA's SoR and transcript sheets. */
final class MictSheetsTest extends AccessTestCase
{
    private const US = [
        ['saqa_id' => '114076', 'title' => 'Interpret and use information from texts', 'nqf_level' => 4, 'credits' => 5, 'kind' => 'fundamental'],
        ['saqa_id' => '14915', 'title' => 'Describe the functions of personal computers', 'nqf_level' => 4, 'credits' => 4, 'kind' => 'core'],
        ['saqa_id' => '114048', 'title' => 'Install and configure a desktop operating system', 'nqf_level' => 4, 'credits' => 6, 'kind' => 'core'],
    ];

    private string $hq;

    private string $admin;

    private string $cohort;

    protected function setUp(): void
    {
        parent::setUp();
        app(GuideImporter::class)->import(publish: true);
        app(TenantContext::class)->clear();
        [, $this->hq] = $this->person(null, 'super_admin');
        [, $this->admin] = $this->person($this->ubuntu, 'tp_admin');
        DB::table('tenants')->where('id', $this->ubuntu->id)->update(['accreditation_number' => 'MICT/ACC/0042', 'legal_name' => 'Ubuntu Skills Academy (Pty) Ltd']);
        $programme = (string) DB::table('programmes')->where('code', 'technical-support')->value('id');
        $package = Package::query()->create(['code' => 'ts', 'name' => 'TS', 'programme_id' => $programme, 'includes_simulators' => true, 'includes_courses' => true, 'billing' => 'term', 'term_months' => 12, 'min_seats' => 1]);
        $this->cohort = app(TenantContext::class)->runAs($this->ubuntu, function () use ($programme, $package): string {
            $version = (string) DB::table('programme_versions')->where('programme_id', $programme)->where('status', 'published')->value('id');
            $pool = LicencePool::query()->forceCreate(['package_id' => $package->id, 'programme_id' => $programme, 'billing' => 'term', 'term_months' => 12, 'unit_price_cents' => 1, 'seats' => 5, 'starts_on' => now()->subMonth()->toDateString(), 'ends_on' => now()->addYear()->toDateString(), 'status' => 'active']);
            $cohort = Cohort::query()->create(['centre_id' => Centre::query()->create(['name' => 'Soweto'])->id, 'programme_id' => $programme, 'programme_version_id' => $version, 'name' => 'TS February', 'starts_on' => now()->toDateString(), 'join_code' => strtoupper(Str::random(8))]);
            foreach ([['Thandiwe', 'Nomsa', 'Mokoena', 'sa_id', '0201015009087', 'MICT-SOR-0001'], ['Sipho', null, 'Ndlovu', 'passport', 'P0098765', null]] as [$first, $middle, $last, $type, $id, $sor]) {
                $l = Learner::query()->create(['first_names' => $first, 'middle_name' => $middle, 'surname' => $last, 'id_type' => $type, 'status' => 'active'] + IdNumbers::protect($type, $id));
                Enrolment::query()->create(['learner_id' => $l->id, 'cohort_id' => $cohort->id, 'programme_id' => $programme, 'programme_version_id' => $version, 'licence_pool_id' => $pool->id,
                    'seat_taken_at' => now(), 'status' => 'active', 'sor_number' => $sor, 'sor_issued_on' => $sor === null ? null : '2027-11-30']);
            }

            return $cohort->id;
        });
    }

    public function test_hq_keeps_the_unit_standards_and_can_paste_them(): void
    {
        $h = $this->bearer($this->hq);
        $parsed = $this->fresh()->postJson($this->url('/platform/unit-standards/parse', self::HQ), ['text' => "SAQA ID\tTitle\tLevel\tCredits\n114076\tInterpret and use information from texts\tFundamental\t4\t5\n14915 | Describe the functions of personal computers | 4 | 4"], $h)
            ->assertOk()->json('data');
        $this->assertSame([['saqa_id' => '114076', 'title' => 'Interpret and use information from texts', 'nqf_level' => 4, 'credits' => 5, 'kind' => 'fundamental'],
            ['saqa_id' => '14915', 'title' => 'Describe the functions of personal computers', 'nqf_level' => 4, 'credits' => 4, 'kind' => 'core']], $parsed['rows']);
        $this->assertSame(["SAQA ID\tTitle\tLevel\tCredits"], $parsed['skipped']);

        $url = $this->url('/platform/programmes/technical-support/unit-standards', self::HQ);
        $this->fresh()->putJson($url, ['rows' => [self::US[0], self::US[0]]], $h)->assertUnprocessable(); // listed twice
        $this->fresh()->putJson($url, ['rows' => [['saqa_id' => 'abc', 'title' => 'X', 'nqf_level' => 0, 'credits' => 0]]], $h)->assertUnprocessable()->assertJsonValidationErrors(['rows.0.saqa_id', 'rows.0.nqf_level', 'rows.0.credits']);
        $this->fresh()->putJson($url, ['rows' => self::US], $h)->assertOk()->assertJsonPath('data.2.saqa_id', '114048');
        $this->assertSame(self::US, $this->fresh()->getJson($url, $h)->assertOk()->json('data'));
        $this->assertAudited('programmes.unit_standards_changed');
        $this->fresh()->putJson($url, ['rows' => self::US], $this->bearer($this->admin))->assertUnauthorized(); // an academy's sign-in does not work at HQ
    }

    public function test_the_class_exports_the_mict_sor_and_transcript_sheets_in_micts_columns(): void
    {
        $h = $this->bearer($this->admin);
        $summary = $this->fresh()->getJson($this->url("/cohorts/{$this->cohort}/mict"), $h)->assertOk()->json('data');
        $this->assertSame(['no_unit_standards'], $summary['problems']);
        $this->assertSame([['name' => 'Sipho Ndlovu', 'reason' => 'no_sor']], $summary['not_included']);

        $this->fresh()->putJson($this->url('/platform/programmes/technical-support/unit-standards', self::HQ), ['rows' => self::US], $this->bearer($this->hq))->assertOk();
        $summary = $this->fresh()->getJson($this->url("/cohorts/{$this->cohort}/mict"), $h)->json('data');
        $this->assertSame([1, 3, 15, []], [$summary['included'], $summary['unit_standards'], $summary['credits'], $summary['problems']]);

        $sor = $this->sheet($this->fresh()->get($this->url("/cohorts/{$this->cohort}/mict/sor.xlsx"), $h)->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')->getContent());
        $this->assertSame(MictSheets::SOR_COLUMNS, $sor->rangeToArray('A1:Q1')[0]);
        // Three unit standards: two rows for Thandiwe (two unit standards a row); Sipho has no SoR yet.
        $this->assertSame(['Thandiwe', 'Nomsa', 'Mokoena', '0201015009087'], array_slice($sor->rangeToArray('A2:Q2', null, false, false)[0], 0, 4));
        $this->assertSame('=LEN(D2)', $sor->getCell('E2')->getValue());
        $this->assertSame(['Ubuntu Skills Academy (Pty) Ltd', 'MICT/ACC/0042', '114076', 'Interpret and use information from texts', 4, 5, '14915'], array_slice($sor->rangeToArray('A2:Q2', null, false, false)[0], 5, 7));
        $this->assertSame(['114048', null], [$sor->getCell('H3')->getValue(), $sor->getCell('L3')->getValue()]);
        $this->assertSame(['2027-11-30', 'MICT-SOR-0001'], [ExcelDate::excelToDateTimeObject((float) $sor->getCell('P2')->getValue())->format('Y-m-d'), $sor->getCell('Q2')->getValue()]);
        $this->assertSame('0201015009087', $sor->getCell('D2')->getValue()); // the leading zero survives
        $this->assertNull($sor->getCell('A4')->getValue());

        $tr = $this->sheet($this->fresh()->get($this->url("/cohorts/{$this->cohort}/mict/transcript.xlsx"), $h)->assertOk()->getContent());
        $this->assertSame(MictSheets::transcriptColumns(), $tr->rangeToArray('A1:EU1')[0]);
        $this->assertCount(151, MictSheets::transcriptColumns());
        $this->assertSame(['Mokoena', 'Nomsa', '0201015009087', 'Ubuntu Skills Academy', 'MICT/ACC/0042', 'MICT-SOR-0001'], array_slice($tr->rangeToArray('A2:EU2', null, false, false)[0], 0, 6));
        $this->assertSame(['114048', 'Install and configure a desktop operating system', 4, 6], array_slice($tr->rangeToArray('A2:EU2', null, false, false)[0], 15, 4));
        $this->assertNull($tr->getCell('A3')->getValue());
        $this->assertAudited('seta.mict_sor_exported');
        $this->assertAudited('seta.mict_transcript_exported');

        [, $learner] = $this->person($this->ubuntu, 'learner');
        $this->fresh()->get($this->url("/cohorts/{$this->cohort}/mict/sor.xlsx"), $this->bearer($learner))->assertForbidden();
    }

    public function test_more_unit_standards_than_the_transcript_holds_is_flagged(): void
    {
        $rows = array_map(fn (int $i) => ['saqa_id' => (string) (200000 + $i), 'title' => "Unit standard {$i}", 'nqf_level' => 4, 'credits' => 2], range(1, UnitStandards::TRANSCRIPT_MAX + 1));
        $this->fresh()->putJson($this->url('/platform/programmes/technical-support/unit-standards', self::HQ), ['rows' => $rows], $this->bearer($this->hq))->assertOk();
        $this->assertContains('too_many_for_transcript', $this->fresh()->getJson($this->url("/cohorts/{$this->cohort}/mict"), $this->bearer($this->admin))->json('data.problems'));
    }

    private function sheet(string|false $bytes): Worksheet
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'mict').'.xlsx';
        file_put_contents($path, (string) $bytes);

        return IOFactory::load($path)->getActiveSheet();
    }
}
