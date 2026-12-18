<?php

declare(strict_types=1);

namespace Tests\Feature\Projects;

use App\Learners\IdNumbers;
use App\Models\Centre;
use App\Models\Cohort;
use App\Models\CompanyAccess;
use App\Models\Enrolment;
use App\Models\Learner;
use App\Models\LicencePool;
use App\Models\LogbookEntry;
use App\Models\MentorLink;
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

/**
 * U7-4b (Srini, 18 Dec 2026): monthly stipend proof (signed register + bank statement) from whoever pays; finance
 * only; tranches count the months covered. Mentors get a fresh link when days wait more than a week.
 */
final class StipendsTest extends AccessTestCase
{
    private string $tp;

    private string $project;

    private string $contact;

    private string $enrolment;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2027-03-10 09:00:00');
        Notification::fake();
        Storage::fake('local');
        app(GuideImporter::class)->import(publish: true);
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
        $this->project = $this->fresh()->postJson($this->url('/projects'), ['name' => 'MICT TS 2027', 'funding_seta' => 'MICT SETA', 'type' => 'internship', 'programme_ids' => [$programme],
            'centre_ids' => [$centre], 'intake_target' => 1, 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31', 'allowance' => 4500], $this->h($this->tp))->json('data.id');
        $this->fresh()->putJson($this->url("/cohorts/{$cohort}/project"), ['project_id' => $this->project], $this->h($this->tp))->assertOk();
        $company = $this->fresh()->postJson($this->url('/companies'), ['name' => 'Vodacom'], $this->h($this->tp))->json('data.id');
        $this->fresh()->postJson($this->url("/projects/{$this->project}/companies"), ['company_id' => $company], $this->h($this->tp))->assertOk();
        [$user, $this->contact] = $this->person($this->ubuntu, 'company_contact', ['email' => 'thabo@vodacom.test']);
        $this->enrolment = (string) app(TenantContext::class)->runAs($this->ubuntu, function () use ($cohort, $company, $user, $programme): string {
            CompanyAccess::query()->create(['company_id' => $company, 'project_id' => $this->project, 'user_id' => $user->id, 'name' => 'Thabo', 'ends_on' => '2027-12-31']);
            $l = Learner::query()->create(['first_names' => 'Sipho', 'surname' => 'Ndlovu', 'id_type' => 'sa_id', 'status' => 'active'] + IdNumbers::protect('sa_id', '8001015009087'));
            $e = Enrolment::query()->create(['learner_id' => $l->id, 'cohort_id' => $cohort, 'programme_id' => $programme, 'programme_version_id' => DB::table('programme_versions')->where('programme_id', $programme)->where('status', 'published')->value('id'),
                'licence_pool_id' => LicencePool::query()->value('id'), 'seat_taken_at' => now(), 'status' => 'active', 'company_id' => $company]);
            $w = Workplace::query()->create(['enrolment_id' => $e->id, 'employer' => 'Vodacom', 'mentor_name' => 'Lerato Dube', 'mentor_phone' => '+27820000000', 'confirm_by' => 'link', 'starts_on' => '2027-01-10']);
            $entry = LogbookEntry::query()->create(['enrolment_id' => $e->id, 'workplace_id' => $w->id, 'client_id' => (string) Str::uuid(), 'day' => '2027-03-01', 'hours' => 8, 'outcomes' => [], 'status' => 'submitted']);
            $entry->forceFill(['created_at' => now()->subDays(9)])->save();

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

    private function pdf(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('x.pdf', "%PDF-1.4\n%register\n%%EOF");
    }

    public function test_months_of_proof_are_uploaded_counted_for_tranches_and_seen_only_by_finance(): void
    {
        // Vodacom pays its learner: it uploads January in full and February's register only.
        $this->fresh()->post($this->url("/company/projects/{$this->project}/stipends"), ['month' => '2027-01', 'register' => $this->pdf(), 'statement' => $this->pdf(), 'learners_paid' => 1, 'amount' => 4500], $this->h($this->contact))->assertCreated();
        $this->fresh()->post($this->url("/company/projects/{$this->project}/stipends"), ['month' => '2027-02', 'register' => $this->pdf()], $this->h($this->contact))->assertCreated();
        $this->fresh()->post($this->url("/company/projects/{$this->project}/stipends"), ['month' => '2027-05'], $this->h($this->contact))->assertUnprocessable(); // a future month
        $this->assertAudited('stipends.uploaded');

        $months = $this->fresh()->getJson($this->url("/projects/{$this->project}/stipends"), $this->h($this->tp))->assertOk()->json('data');
        $this->assertSame(['2027-03', '2027-02', '2027-01'], array_column($months, 'month'));
        $this->assertSame([['Vodacom', true, false]], array_map(fn ($p) => [$p['name'], $p['register'], $p['statement']], $months[1]['payers']));

        // Tranche evidence: two completed months (January and February) for one payer.
        $p = $this->fresh()->getJson($this->url("/projects/{$this->project}"), $this->h($this->tp))->json('data');
        $ev = collect($p['tranches'][1]['evidence'])->keyBy('key');
        $this->assertSame([2, 2, true], [$ev['registers']['count'], $ev['registers']['of'], $ev['registers']['done']]);
        $this->assertSame([1, 2, false], [$ev['stipend_proof']['count'], $ev['stipend_proof']['of'], $ev['stipend_proof']['done']]);

        // Finance opens the statement (recorded); a centre manager cannot.
        $this->fresh()->get($this->url("/stipend-proofs/{$months[2]['payers'][0]['id']}/statement"), $this->h($this->tp))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertAudited('stipends.viewed');
        [, $cm] = $this->person($this->ubuntu, 'centre_manager', ['email' => 'cm@ubuntu.test']);
        $this->fresh()->getJson($this->url("/projects/{$this->project}/stipends"), $this->h($cm))->assertForbidden();
    }

    public function test_a_mentor_gets_a_fresh_link_when_days_wait_more_than_a_week(): void
    {
        $flags = array_column($this->fresh()->getJson($this->url("/projects/{$this->project}"), $this->h($this->tp))->json('data.flags'), 'key');
        $this->assertContains('mentor_overdue', $flags);
        $this->artisan('projects:remind')->assertSuccessful();
        $this->assertSame(1, app(TenantContext::class)->runAs($this->ubuntu, fn () => MentorLink::query()->count()));
        $this->artisan('projects:remind')->assertSuccessful();
        $this->assertSame(1, app(TenantContext::class)->runAs($this->ubuntu, fn () => MentorLink::query()->count())); // once a week
    }
}
