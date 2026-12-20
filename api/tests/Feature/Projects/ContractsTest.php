<?php

declare(strict_types=1);

namespace Tests\Feature\Projects;

use App\Documents\TemplateLibrary;
use App\Learners\IdNumbers;
use App\Models\Application;
use App\Models\Centre;
use App\Models\Cohort;
use App\Models\DocumentTemplateField;
use App\Models\Enrolment;
use App\Models\GeneratedDocument;
use App\Models\Interview;
use App\Models\Invitation;
use App\Models\LicencePool;
use App\Models\Package;
use App\Notifications\ProjectDeadlineReminder;
use App\Programmes\GuideImporter;
use App\Tenancy\TenantContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Access\AccessTestCase;

/**
 * U7-3c (Srini, 18 Dec 2026): accepting an appointed applicant into a SETA project's class starts the contract: the
 * learner, the employer and the provider each sign with a code to their own phone, their typed name and their
 * location (mandatory; far away still signs and alerts the provider; no location on the device: in person with a
 * centre manager). The learner is invited only when all three have signed.
 */
final class ContractsTest extends AccessTestCase
{
    private const LEARNER_PHONE = '+27825550101';

    private const EMPLOYER_PHONE = '+27825550202';

    private const PROVIDER_PHONE = '+27825550303';

    private string $tp;

    private string $project;

    private string $cohort;

    private string $application;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2027-03-01 09:00:00');
        Notification::fake();
        Mail::fake();
        Storage::fake('local');
        app(GuideImporter::class)->import(publish: true);
        app(TenantContext::class)->clear();
        [, $this->tp] = $this->person($this->ubuntu, 'tp_admin', ['name' => 'Muzi Ndlovu', 'phone' => self::PROVIDER_PHONE]);
        $programme = (string) DB::table('programmes')->where('code', 'technical-support')->value('id');
        $package = Package::query()->create(['code' => 'ts', 'name' => 'TS', 'programme_id' => $programme, 'includes_simulators' => true, 'includes_courses' => true, 'billing' => 'term', 'term_months' => 12, 'min_seats' => 1]);
        $centre = (string) app(TenantContext::class)->runAs($this->ubuntu, function () use ($package, $programme): string {
            LicencePool::query()->forceCreate(['package_id' => $package->id, 'programme_id' => $programme, 'billing' => 'term', 'term_months' => 12, 'unit_price_cents' => 1, 'seats' => 20, 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31', 'status' => 'active']);
            $c = Centre::query()->create(['name' => 'Soweto', 'latitude' => -26.2485, 'longitude' => 27.8540]);
            $version = DB::table('programme_versions')->where('programme_id', $programme)->where('status', 'published')->value('id');
            $this->cohort = Cohort::query()->create(['centre_id' => $c->id, 'programme_id' => $programme, 'programme_version_id' => $version, 'name' => 'TS March', 'starts_on' => '2027-03-15', 'ends_on' => '2028-02-28', 'join_code' => 'CXXXXXXX'])->id;
            $this->application = Application::query()->create(['programme_id' => $programme, 'first_names' => 'Sipho', 'surname' => 'Ndlovu', 'id_type' => 'sa_id', 'phone' => self::LEARNER_PHONE,
                'email' => 'sipho@example.com', 'locale' => 'en', 'consent_version' => '2026-12', 'status' => 'contacted'] + IdNumbers::protect('sa_id', '8001015009087'))->id;

            return $c->id;
        });
        app(TenantContext::class)->clear();
        $this->project = $this->fresh()->postJson($this->url('/projects'), ['name' => 'MICT TS 2027', 'funding_seta' => 'MICT SETA', 'contract_number' => 'MICT-041', 'type' => 'learnership',
            'programme_ids' => [$programme], 'centre_ids' => [$centre], 'intake_target' => 25, 'starts_on' => '2027-03-01', 'ends_on' => '2028-02-28', 'allowance' => 4500], $this->h($this->tp))->json('data.id');
        $this->fresh()->putJson($this->url("/cohorts/{$this->cohort}/project"), ['project_id' => $this->project], $this->h($this->tp))->assertOk();
        $company = $this->fresh()->postJson($this->url('/companies'), ['name' => 'Vodacom (Pty) Ltd', 'contact_name' => 'Thabo Nkosi', 'contact_phone' => '082 555 0202', 'sdl_number' => 'L123'], $this->h($this->tp))->json('data.id');
        $this->fresh()->postJson($this->url("/projects/{$this->project}/companies"), ['company_id' => $company], $this->h($this->tp))->assertOk();
        // Appointed by Vodacom at the interview (U7-3b).
        app(TenantContext::class)->runAs($this->ubuntu, fn () => Interview::query()->create(['application_id' => $this->application, 'project_id' => $this->project, 'company_id' => $company,
            'token_hash' => str_repeat('a', 64), 'status' => 'done', 'outcome' => 'appointed', 'expires_at' => now()->addDays(5)]));
        // The starter forms' fields are made optional here so the test controls exactly what is missing.
        app(TemplateLibrary::class)->ensureStarters();
        app(TenantContext::class)->runAs(null, fn () => DocumentTemplateField::query()->whereNotIn('source', ['learner.surname', 'project.contract_number'])->update(['required' => false]), platform: true);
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

    /** @return array<string, string> role => token from the signing links */
    private function links(): array
    {
        $learners = $this->fresh()->getJson($this->url("/projects/{$this->project}/contracts"), $this->h($this->tp))->assertOk()->json('data.learners');
        $out = [];
        foreach ($learners[0]['contract']['signers'] as $s) {
            $out[$s['role']] = $s['link'] !== null ? (string) substr($s['link'], strrpos($s['link'], '/') + 1) : null;
        }

        return $out;
    }

    private function signSession(string $token, string $phone): string
    {
        $this->fresh()->postJson($this->url("/sign/{$token}/code"))->assertOk();

        return (string) $this->fresh()->postJson($this->url("/sign/{$token}/verify"), ['code' => $this->lastCode($phone)])->assertOk()->json('data.session');
    }

    public function test_three_parties_sign_with_code_name_and_location_and_only_then_is_the_learner_invited(): void
    {
        $accept = $this->fresh()->postJson($this->url("/applications/{$this->application}/accept"), ['cohort_id' => $this->cohort], $this->h($this->tp))->assertOk()->json();
        $this->assertNull($accept['invite_url']); // not yet: the contract comes first
        $this->assertNotNull($accept['contract_id']);
        $enrolment = app(TenantContext::class)->runAs($this->ubuntu, fn () => Enrolment::query()->firstOrFail());
        $this->assertSame('pending', $enrolment->contract_status);
        $this->assertNotNull($enrolment->company_id); // the company that appointed them
        $links = $this->links();

        // The learner: a forwarded link shows nothing; the code opens it; location and the bank account are needed.
        $this->fresh()->getJson($this->url("/sign/{$links['learner']}"))->assertOk()->assertJsonPath('data.phone_hint', '••• 101');
        $this->fresh()->getJson($this->url("/sign/{$links['learner']}/view"))->assertUnauthorized();
        $s = ['X-Sign-Session' => $this->signSession($links['learner'], self::LEARNER_PHONE), 'Accept' => 'application/json'];
        $view = $this->fresh()->getJson($this->url("/sign/{$links['learner']}/view"), $s)->assertOk()->json('data');
        $this->assertSame(['Learnership agreement', 'Fixed-term employment contract (learner)'], array_column($view['documents'], 'title'));
        $this->assertTrue($view['bank_needed']);
        $this->fresh()->get($this->url("/sign/{$links['learner']}/documents/{$view['documents'][0]['id']}"), $s)->assertOk();
        $soweto = ['latitude' => -26.25, 'longitude' => 27.86, 'accuracy' => 20, 'consent' => true];
        $bank = ['holder' => 'S Ndlovu', 'bank' => 'Capitec', 'account' => '1234 5678 90', 'branch' => '470010', 'type' => 'savings'];
        $this->fresh()->postJson($this->url("/sign/{$links['learner']}/sign"), ['name' => 'Sipho Ndlovu', 'consent' => true, 'bank' => $bank], $s)->assertUnprocessable()->assertJsonValidationErrors('latitude');
        $this->fresh()->postJson($this->url("/sign/{$links['learner']}/sign"), ['name' => 'Sipho Ndlovu'] + $soweto, $s)->assertUnprocessable()->assertJsonValidationErrors('bank');
        $this->fresh()->postJson($this->url("/sign/{$links['learner']}/sign"), ['name' => 'Thabo Mokoena', 'bank' => $bank] + $soweto, $s)->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->fresh()->postJson($this->url("/sign/{$links['learner']}/sign"), ['name' => 'sipho ndlovu', 'bank' => $bank] + $soweto, $s)->assertOk()->assertJsonPath('data.flag', null);

        // The employer signs from Cape Town: it goes through, and the provider is alerted at once.
        $e = ['X-Sign-Session' => $this->signSession($links['employer'], self::EMPLOYER_PHONE), 'Accept' => 'application/json'];
        $this->fresh()->postJson($this->url("/sign/{$links['employer']}/sign"), ['name' => 'Thabo Nkosi', 'latitude' => -33.92, 'longitude' => 18.42, 'consent' => true], $e)
            ->assertOk()->assertJsonPath('data.flag', 'far');
        Notification::assertSentTimes(ProjectDeadlineReminder::class, 1);
        $this->assertSame(0, app(TenantContext::class)->runAs($this->ubuntu, fn () => Invitation::query()->where('role', 'learner')->count())); // still not invited

        // The provider's device gives no location: a centre manager confirms in person with their own location and the signer's code.
        $signer = collect($this->fresh()->getJson($this->url("/projects/{$this->project}/contracts"), $this->h($this->tp))->json('data.learners.0.contract.signers'))->firstWhere('role', 'provider');
        $this->fresh()->postJson($this->url("/signature-requests/{$signer['id']}/in-person/code"), [], $this->h($this->tp))->assertOk();
        $this->fresh()->postJson($this->url("/signature-requests/{$signer['id']}/in-person"), ['name' => 'Muzi Ndlovu', 'code' => $this->lastCode(self::PROVIDER_PHONE), 'latitude' => -26.2486, 'longitude' => 27.8541], $this->h($this->tp))->assertOk();

        // All three: final documents with every signature; the learner is invited now.
        $done = $this->fresh()->getJson($this->url("/projects/{$this->project}/contracts"), $this->h($this->tp))->json('data.learners.0');
        $this->assertSame('signed', $done['contract_status']);
        $this->assertSame([null, 'far', 'in_person'], array_column($done['contract']['signers'], 'flag'));
        $this->assertCount(2, $done['contract']['final_ids']);
        $this->assertSame(1, app(TenantContext::class)->runAs($this->ubuntu, fn () => Invitation::query()->where('role', 'learner')->count()));
        $final = app(TenantContext::class)->runAs($this->ubuntu, fn () => GeneratedDocument::query()->findOrFail($done['contract']['final_ids'][0]));
        $file = (string) tempnam(sys_get_temp_dir(), 'pdf');
        file_put_contents($file, (string) Storage::disk('local')->get((string) $final->file_path));
        $text = (string) preg_replace('/\s+/', ' ', Process::run(['pdftotext', $file, '-'])->output());
        $this->assertStringContainsString('sipho ndlovu: Signed electronically 1 Mar 2027, 11:00:00 SAST · IP 127.xx.xx.1 · Location -26.25000, 27.86000 (±20 m)', $text); // 5c-S: the signing record
        $this->assertStringContainsString('in person with Muzi Ndlovu', $text);
        $this->assertStringContainsString('in person', $text);
        $this->assertAudited('contract.completed');

        // Finance opens the bank account (recorded); a centre manager cannot.
        $learner = app(TenantContext::class)->runAs($this->ubuntu, fn () => Enrolment::query()->value('learner_id'));
        $this->fresh()->getJson($this->url("/learners/{$learner}/bank"), $this->h($this->tp))->assertOk()->assertJsonPath('data.account', '1234567890');
        $this->assertAudited('learner.bank_viewed');
        [, $cm] = $this->person($this->ubuntu, 'centre_manager', ['email' => 'cm@ubuntu.test']);
        $this->fresh()->getJson($this->url("/learners/{$learner}/bank"), $this->h($cm))->assertForbidden();
    }

    public function test_contracting_waits_for_missing_details_and_replacement_closes_after_three_months(): void
    {
        // No contract number on the project yet: the learner is in the class but contracting lists what is missing.
        $this->fresh()->patchJson($this->url("/projects/{$this->project}"), ['contract_number' => null], $this->h($this->tp))->assertOk();
        $accept = $this->fresh()->postJson($this->url("/applications/{$this->application}/accept"), ['cohort_id' => $this->cohort], $this->h($this->tp))->assertOk()->json();
        $this->assertNull($accept['contract_id']);
        $this->assertContains('SETA contract number', $accept['contract_missing']);
        $enrolment = app(TenantContext::class)->runAs($this->ubuntu, fn () => Enrolment::query()->value('id'));
        $this->fresh()->patchJson($this->url("/projects/{$this->project}"), ['contract_number' => 'MICT-041'], $this->h($this->tp))->assertOk();
        $this->fresh()->postJson($this->url("/enrolments/{$enrolment}/contract"), [], $this->h($this->tp))->assertCreated()->assertJsonPath('data.status', 'signing');

        // Replacing: allowed within 3 months of the class start (15 March), refused after.
        $other = app(TenantContext::class)->runAs($this->ubuntu, fn () => Application::query()->create(['programme_id' => DB::table('programmes')->where('code', 'technical-support')->value('id'),
            'first_names' => 'Lerato', 'surname' => 'Dube', 'id_type' => 'sa_id', 'phone' => '+27825550404', 'locale' => 'en', 'consent_version' => '2026-12', 'status' => 'contacted'] + IdNumbers::protect('sa_id', '9001014800089'))->id);
        Carbon::setTestNow('2027-06-16 09:00:00');
        $this->fresh()->postJson($this->url("/enrolments/{$enrolment}/replace"), ['application_id' => $other], $this->h($this->tp))->assertUnprocessable()
            ->assertJsonPath('errors.enrolment.0', 'Learners can be replaced only in the first 3 months of the class (until 2027-06-15).');
        Carbon::setTestNow('2027-06-10 09:00:00');
        $this->fresh()->postJson($this->url("/enrolments/{$enrolment}/replace"), ['application_id' => $other], $this->h($this->tp))->assertOk();
        $this->assertSame('withdrawn', app(TenantContext::class)->runAs($this->ubuntu, fn () => Enrolment::query()->whereKey($enrolment)->value('status')));
        $this->assertAudited('enrolment.replaced');
    }

    public function test_the_home_affairs_add_on_waits_for_hq_and_the_alert_distance_is_the_providers(): void
    {
        $this->fresh()->getJson($this->url('/academy/addons'), $this->h($this->tp))->assertOk()->assertJsonPath('data.home_affairs', ['available' => false, 'on' => false]);
        $this->fresh()->putJson($this->url('/academy/addons'), ['home_affairs' => true], $this->h($this->tp))->assertUnprocessable();
        $this->fresh()->putJson($this->url('/academy/addons'), ['sign_distance_km' => 100], $this->h($this->tp))->assertOk()->assertJsonPath('data.sign_distance_km', 100);
        config(['services.home_affairs.provider' => 'test', 'services.home_affairs.key' => 'k']);
        $this->fresh()->putJson($this->url('/academy/addons'), ['home_affairs' => true], $this->h($this->tp))->assertOk()->assertJsonPath('data.home_affairs.on', true);
        $this->assertAudited('academy.addons_changed');
    }
}
