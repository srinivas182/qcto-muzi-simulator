<?php

declare(strict_types=1);

namespace Tests\Feature\Projects;

use App\Documents\TemplateLibrary;
use App\Learners\IdNumbers;
use App\Models\AttendanceMark;
use App\Models\AttendanceSession;
use App\Models\Centre;
use App\Models\Cohort;
use App\Models\DocumentTemplate;
use App\Models\Enrolment;
use App\Models\GeneratedDocument;
use App\Models\Learner;
use App\Models\LicencePool;
use App\Models\LogbookEntry;
use App\Models\Package;
use App\Models\Workplace;
use App\Programmes\GuideImporter;
use App\Tenancy\TenantContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Feature\Access\AccessTestCase;
use ZipArchive;

/** U7-5a: monitoring reports filled from live records, annex tables, and claim packs once evidence is complete. */
final class ProjectReportsTest extends AccessTestCase
{
    private string $tp;

    private string $project;

    private string $enrolment;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2027-04-20 09:00:00');
        Notification::fake();
        Storage::fake('local');
        app(GuideImporter::class)->import(publish: true);
        app(TemplateLibrary::class)->ensureStarters();
        app(TenantContext::class)->clear();
        [, $this->tp] = $this->person($this->ubuntu, 'tp_admin');
        $programme = (string) DB::table('programmes')->where('code', 'technical-support')->value('id');
        $package = Package::query()->create(['code' => 'ts', 'name' => 'TS', 'programme_id' => $programme, 'includes_simulators' => true, 'includes_courses' => true, 'billing' => 'term', 'term_months' => 12, 'min_seats' => 1]);
        [$centre, $cohort] = app(TenantContext::class)->runAs($this->ubuntu, function () use ($package, $programme): array {
            LicencePool::query()->forceCreate(['package_id' => $package->id, 'programme_id' => $programme, 'billing' => 'term', 'term_months' => 12, 'unit_price_cents' => 1, 'seats' => 20, 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31', 'status' => 'active']);
            $c = Centre::query()->create(['name' => 'Soweto']);
            $version = DB::table('programme_versions')->where('programme_id', $programme)->where('status', 'published')->value('id');

            return [$c->id, Cohort::query()->create(['centre_id' => $c->id, 'programme_id' => $programme, 'programme_version_id' => $version, 'name' => 'TS Jan', 'starts_on' => '2027-01-10', 'join_code' => 'CXXXXXXX'])->id];
        });
        app(TenantContext::class)->clear();
        $this->project = $this->fresh()->postJson($this->url('/projects'), ['name' => 'MICT TS 2027', 'funding_seta' => 'MICT SETA', 'contract_number' => 'MICT-041', 'type' => 'internship', 'programme_ids' => [$programme],
            'centre_ids' => [$centre], 'intake_target' => 2, 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31'], $this->h($this->tp))->json('data.id');
        $this->fresh()->putJson($this->url("/cohorts/{$cohort}/project"), ['project_id' => $this->project], $this->h($this->tp))->assertOk();
        $this->enrolment = (string) app(TenantContext::class)->runAs($this->ubuntu, function () use ($cohort, $programme): string {
            $make = function (string $first, string $id, string $status) use ($cohort, $programme): Enrolment {
                $l = Learner::query()->create(['first_names' => $first, 'surname' => 'Ndlovu', 'id_type' => 'sa_id', 'status' => 'active'] + IdNumbers::protect('sa_id', $id));

                return Enrolment::query()->create(['learner_id' => $l->id, 'cohort_id' => $cohort, 'programme_id' => $programme, 'programme_version_id' => DB::table('programme_versions')->where('programme_id', $programme)->where('status', 'published')->value('id'),
                    'licence_pool_id' => LicencePool::query()->value('id'), 'seat_taken_at' => now(), 'status' => $status, 'ended_at' => $status === 'withdrawn' ? '2027-02-15 10:00:00' : null]);
            };
            $e = $make('Sipho', '8001015009087', 'active');
            $make('Lindiwe', '9001014800089', 'withdrawn');
            $w = Workplace::query()->create(['enrolment_id' => $e->id, 'employer' => 'Vodacom', 'mentor_name' => 'Lerato Dube', 'mentor_phone' => '+27820000000', 'confirm_by' => 'link', 'starts_on' => '2027-01-10']);
            LogbookEntry::query()->create(['enrolment_id' => $e->id, 'workplace_id' => $w->id, 'client_id' => (string) Str::uuid(), 'day' => '2027-02-01', 'hours' => 8, 'outcomes' => [], 'status' => 'confirmed', 'confirmed_at' => now()]);
            foreach (['present', 'absent'] as $i => $status) {
                $s = AttendanceSession::query()->create(['cohort_id' => $cohort, 'place' => 'centre', 'starts_at' => '2027-02-0'.($i + 2).' 08:00:00', 'ends_at' => '2027-02-0'.($i + 2).' 12:00:00', 'grace_minutes' => 15, 'secret' => bin2hex(random_bytes(16))]);
                AttendanceMark::query()->create(['session_id' => $s->id, 'enrolment_id' => $e->id, 'status' => $status, 'source' => 'manual', 'flags' => []]);
            }

            return $e->id;
        });
        app(TenantContext::class)->clear();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @return array<string, string> */
    private function h(string $token): array
    {
        return $this->bearer($token) + ['Accept' => 'application/json'];
    }

    public function test_a_monitoring_report_is_filled_from_live_records_with_a_centre_annex_and_a_final_one_ticks_the_date(): void
    {
        $url = $this->url("/projects/{$this->project}/reports");
        $this->fresh()->postJson($url, ['key' => 'exit'], $this->h($this->tp))->assertUnprocessable();
        $draft = $this->fresh()->postJson($url, ['key' => 'report_1'], $this->h($this->tp))->assertCreated()->json('data');
        $this->assertSame(['draft', 'report_1'], [$draft['status'], $draft['subject']]);

        $doc = app(TenantContext::class)->runAs($this->ubuntu, fn () => GeneratedDocument::query()->findOrFail($draft['id']));
        $this->assertSame(['1 Jan 2027 to 31 Mar 2027', '2', '1', '1', '1', '50%', '8', '0 of 3'],
            [$doc->values['report.period'], $doc->values['class.learner_count'], $doc->values['report.active'], $doc->values['report.left'], $doc->values['report.placed'], $doc->values['report.attendance'], $doc->values['report.hours'], $doc->values['report.stipends']]);
        $text = $this->pdfText((string) Storage::disk('local')->path((string) $doc->file_path));
        $this->assertStringContainsString('Annex 1: Learners by training centre', $text);
        $this->assertStringContainsString('Soweto', $text);
        $this->assertStringNotContainsString('Sipho', $text); // counts only
        $this->assertStringContainsString('Developed and Maintained by Mayura Consultancy Services', $text);

        $fieldId = app(TenantContext::class)->runAs(null, fn () => DB::table('document_template_fields')->where('version_id', $doc->version_id)->whereNull('source')->value('id'), platform: true);
        $final = $this->fresh()->postJson($url, ['key' => 'report_1', 'final' => true, 'issues' => 'One learner left for a full-time job.'], $this->h($this->tp))->assertCreated()->json('data');
        $this->assertSame('final', $final['status']);
        $this->assertSame('One learner left for a full-time job.', app(TenantContext::class)->runAs($this->ubuntu, fn () => GeneratedDocument::query()->findOrFail($final['id'])->values['field:'.$fieldId])); // issues and actions, typed by hand
        $sla = collect($this->fresh()->getJson($this->url("/projects/{$this->project}"), $this->h($this->tp))->json('data.sla'))->firstWhere('key', 'report_1');
        $this->assertSame('2027-04-20', $sla['done_on']);
        $this->assertCount(2, $this->fresh()->getJson($url, $this->h($this->tp))->json('data'));
        $this->fresh()->get($this->url("/projects/{$this->project}/reports/{$final['id']}/file"), $this->h($this->tp))->assertOk();
    }

    public function test_a_claim_pack_waits_for_complete_evidence_then_holds_the_cover_agreements_and_stipend_proof(): void
    {
        $p = $this->fresh()->getJson($this->url("/projects/{$this->project}"), $this->h($this->tp))->json('data');
        $tranche = $p['tranches'][0]['id'];
        $this->fresh()->putJson($this->url("/projects/{$this->project}/tranches"), ['tranches' => [['id' => $tranche, 'name' => 'Tranche 1', 'percent' => 30, 'evidence' => ['agreements', 'stipend_proof']]]], $this->h($this->tp))->assertOk();
        $pack = $this->url("/projects/{$this->project}/tranches/{$tranche}/claim-pack");
        $this->fresh()->getJson($pack, $this->h($this->tp))->assertUnprocessable()->assertJsonPath('errors.evidence', ['agreements', 'stipend_proof']);

        app(TenantContext::class)->runAs($this->ubuntu, function (): void {
            $version = DB::table('document_template_versions')->whereIn('template_id', DocumentTemplate::query()->withoutGlobalScopes()->where('kind', 'learnership_agreement')->select('id'))->value('id');
            Storage::disk('local')->put('documents/a.pdf', '%PDF-1.4 agreement');
            GeneratedDocument::query()->create(['version_id' => $version, 'enrolment_id' => $this->enrolment, 'number' => 'DOC-0001', 'status' => 'final', 'file_path' => 'documents/a.pdf', 'values' => [], 'missing' => []]);
        });
        foreach (['2027-01', '2027-02', '2027-03'] as $month) {
            $this->fresh()->post($this->url("/projects/{$this->project}/stipends"), ['month' => $month, 'register' => UploadedFile::fake()->createWithContent('r.pdf', '%PDF-1.4 r'), 'statement' => UploadedFile::fake()->createWithContent('s.pdf', '%PDF-1.4 s')], $this->h($this->tp))->assertCreated();
        }

        $res = $this->fresh()->get($pack, $this->h($this->tp))->assertOk()->assertHeader('Content-Type', 'application/zip');
        $file = $res->baseResponse->getFile()->getPathname(); // @phpstan-ignore method.notFound
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($file));
        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $names[] = (string) $zip->getNameIndex($i);
        }
        $zip->close();
        sort($names);
        $this->assertSame(['00-cover.pdf', 'agreements/DOC-0001.pdf', 'stipends/2027-01-provider-register.pdf', 'stipends/2027-01-provider-statement.pdf',
            'stipends/2027-02-provider-register.pdf', 'stipends/2027-02-provider-statement.pdf', 'stipends/2027-03-provider-register.pdf', 'stipends/2027-03-provider-statement.pdf'], $names);
        $this->assertAudited('projects.claim_pack');
        $this->assertNotNull(collect($this->fresh()->getJson($this->url("/projects/{$this->project}"), $this->h($this->tp))->json('data.tranches'))->first()['pack_downloaded_at']);
    }

    private function pdfText(string $path): string
    {
        return (string) shell_exec('pdftotext '.escapeshellarg($path).' -');
    }
}
