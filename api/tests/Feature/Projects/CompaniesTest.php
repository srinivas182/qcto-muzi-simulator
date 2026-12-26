<?php

declare(strict_types=1);

namespace Tests\Feature\Projects;

use App\Documents\FieldDictionary;
use App\Identity\ConsentService;
use App\Identity\InvitationService;
use App\Learners\IdNumbers;
use App\Models\Centre;
use App\Models\Cohort;
use App\Models\CompanyAccess;
use App\Models\Enrolment;
use App\Models\Invitation;
use App\Models\Learner;
use App\Models\LicencePool;
use App\Models\Package;
use App\Notifications\ProjectDeadlineReminder;
use App\Programmes\GuideImporter;
use App\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Access\AccessTestCase;

/**
 * U7-2b (Srini, 18 Dec 2026): a contracting company on a SETA project. The provider adds it, puts learners with
 * it and invites its contact until an end date; the contact sees only its learners there, places them with a
 * mentor (warned over 1:5), and loses access on the end date.
 */
final class CompaniesTest extends AccessTestCase
{
    private string $tp;

    private string $project;

    /** @var list<string> */
    private array $enrolments = [];

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2027-03-01 09:00:00');
        Notification::fake();
        app(GuideImporter::class)->import(publish: true);
        app(TenantContext::class)->clear();
        [, $this->tp] = $this->person($this->ubuntu, 'tp_admin');
        $programme = (string) DB::table('programmes')->where('code', 'technical-support')->value('id');
        $package = Package::query()->create(['code' => 'ts', 'name' => 'TS', 'programme_id' => $programme, 'includes_simulators' => true, 'includes_courses' => true, 'billing' => 'term', 'term_months' => 12, 'min_seats' => 1]);
        $centre = (string) app(TenantContext::class)->runAs($this->ubuntu, function () use ($package, $programme): string {
            $pool = LicencePool::query()->forceCreate(['package_id' => $package->id, 'programme_id' => $programme, 'billing' => 'term', 'term_months' => 12, 'unit_price_cents' => 1, 'seats' => 20, 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31', 'status' => 'active']);
            $version = DB::table('programme_versions')->where('programme_id', $programme)->where('status', 'published')->value('id');
            $centre = Centre::query()->create(['name' => 'Soweto']);
            $cohort = Cohort::query()->create(['centre_id' => $centre->id, 'programme_id' => $programme, 'programme_version_id' => $version, 'name' => 'TS March', 'starts_on' => '2027-02-01', 'ends_on' => '2028-01-31', 'join_code' => 'CXXXXXXX']);
            for ($i = 0; $i < 7; $i++) {
                $l = Learner::query()->create(['first_names' => "Learner{$i}", 'surname' => 'Test', 'id_type' => 'sa_id', 'status' => 'active'] + IdNumbers::protect('sa_id', '80010150090'.sprintf('%02d', $i)));
                $this->enrolments[] = Enrolment::query()->create(['learner_id' => $l->id, 'cohort_id' => $cohort->id, 'programme_id' => $programme, 'programme_version_id' => $version, 'licence_pool_id' => $pool->id, 'seat_taken_at' => now(), 'started_at' => now(), 'status' => 'active'])->id;
            }

            return $centre->id;
        });
        app(TenantContext::class)->clear();
        $this->project = $this->fresh()->postJson($this->url('/projects'), ['name' => 'MICT TS 2027', 'funding_seta' => 'MICT SETA', 'type' => 'learnership', 'programme_ids' => [$programme],
            'centre_ids' => [$centre], 'intake_target' => 7, 'starts_on' => '2027-02-01', 'ends_on' => '2028-01-31'], $this->h($this->tp))->assertCreated()->json('data.id');
        $cohort = app(TenantContext::class)->runAs($this->ubuntu, fn () => Cohort::query()->value('id'));
        $this->fresh()->putJson($this->url("/cohorts/{$cohort}/project"), ['project_id' => $this->project], $this->h($this->tp))->assertOk();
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

    public function test_a_company_contact_sees_only_its_learners_places_them_and_loses_access_on_the_end_date(): void
    {
        $vodacom = $this->fresh()->postJson($this->url('/companies'), ['name' => 'Vodacom (Pty) Ltd', 'registration_number' => '1993/003367/07', 'sdl_number' => 'L123456789'], $this->h($this->tp))->assertCreated()->json('data.id');
        $mtn = $this->fresh()->postJson($this->url('/companies'), ['name' => 'MTN'], $this->h($this->tp))->assertCreated()->json('data.id');
        $this->fresh()->putJson($this->url("/enrolments/{$this->enrolments[0]}/company"), ['company_id' => $vodacom], $this->h($this->tp))->assertUnprocessable(); // not on the project yet
        foreach ([$vodacom, $mtn] as $c) {
            $this->fresh()->postJson($this->url("/projects/{$this->project}/companies"), ['company_id' => $c], $this->h($this->tp))->assertOk();
        }
        foreach ($this->enrolments as $i => $e) {
            $this->fresh()->putJson($this->url("/enrolments/{$e}/company"), ['company_id' => $i < 6 ? $vodacom : $mtn], $this->h($this->tp))->assertOk();
        }

        // Invite Vodacom's contact until 31 May; accepting the invitation gives the account that access.
        $invite = $this->fresh()->postJson($this->url("/projects/{$this->project}/companies/{$vodacom}/access"), ['name' => 'Thabo Nkosi', 'email' => 'thabo@vodacom.test', 'ends_on' => '2027-05-31'], $this->h($this->tp))
            ->assertCreated()->assertJsonPath('data.ends_on', '2027-05-31')->json('data');
        $this->assertAudited('company.access_invited');
        $user = app(TenantContext::class)->runAs($this->ubuntu, function () {
            $inv = Invitation::query()->where('role', 'company_contact')->firstOrFail();

            return app(InvitationService::class)->accept($inv, ['password' => 'a-strong-password', 'consents' => array_fill_keys(array_keys(app(ConsentService::class)->current()), true)], Request::create('/'));
        });
        $token = tap($user->createToken('t'), fn ($t) => $t->accessToken->forceFill(['confirmed_at' => now()])->save())->plainTextToken;
        $list = $this->fresh()->getJson($this->url('/company'), $this->h($token))->assertOk()->json('data');
        $this->assertSame([['MICT TS 2027', 'Vodacom (Pty) Ltd', 6]], array_map(fn ($p) => [$p['project'], $p['company'], $p['learners']], $list));
        $portal = $this->fresh()->getJson($this->url("/company/projects/{$this->project}"), $this->h($token))->assertOk()->json('data');
        $this->assertCount(6, $portal['learners']);
        $this->assertAudited('company.viewed');
        $this->fresh()->getJson($this->url('/projects'), $this->h($token))->assertForbidden(); // the provider's board is not theirs

        // Placing six learners with one mentor warns at the sixth; MTN's learner cannot be placed by Vodacom.
        $warning = null;
        foreach (array_slice($this->enrolments, 0, 6) as $e) {
            $warning = $this->fresh()->putJson($this->url("/company/projects/{$this->project}/learners/{$e}/placement"), ['site' => 'Midrand', 'mentor_name' => 'Lerato Dube', 'mentor_phone' => '0820000000', 'starts_on' => '2027-03-01'], $this->h($token))
                ->assertOk()->json('data.warning');
        }
        $this->assertStringContainsString('Lerato Dube now mentors 6 learners on this project; the limit is 5.', (string) $warning);
        $this->fresh()->putJson($this->url("/company/projects/{$this->project}/learners/{$this->enrolments[6]}/placement"), ['mentor_name' => 'X', 'mentor_phone' => '0820000001', 'starts_on' => '2027-03-01'], $this->h($token))->assertForbidden();

        // Templates now fill the employer from the company record.
        $values = app(TenantContext::class)->runAs($this->ubuntu, fn () => FieldDictionary::values($this->ubuntu, Enrolment::query()->findOrFail($this->enrolments[0])));
        $this->assertSame(['Vodacom (Pty) Ltd', '1993/003367/07', 'L123456789', 'Lerato Dube'], [$values['employer.name'], $values['employer.registration_number'], $values['employer.sdl_number'], $values['mentor.name']]);

        // 14 days before the end the provider is told; after the end, the contact is refused with the date.
        Carbon::setTestNow('2027-05-17 07:00:00');
        $this->artisan('projects:remind')->assertSuccessful();
        Notification::assertSentTimes(ProjectDeadlineReminder::class, 1);
        $this->artisan('projects:remind')->assertSuccessful();
        Notification::assertSentTimes(ProjectDeadlineReminder::class, 1); // once
        Carbon::setTestNow('2027-06-01 09:00:00');
        $this->fresh()->getJson($this->url('/company'), $this->h($token))->assertForbidden()->assertJsonPath('message', 'Your access ended on 2027-05-31. Ask the training provider to extend it.');

        // Extended: back in. Ended: out at once.
        $this->fresh()->patchJson($this->url("/company-access/{$invite['id']}"), ['ends_on' => '2027-12-31'], $this->h($this->tp))->assertOk()->assertJsonPath('data.open', true);
        $this->fresh()->getJson($this->url('/company'), $this->h($token))->assertOk();
        $this->fresh()->deleteJson($this->url("/company-access/{$invite['id']}"), [], $this->h($this->tp))->assertOk()->assertJsonPath('data.open', false);
        $this->fresh()->getJson($this->url("/company/projects/{$this->project}"), $this->h($token))->assertForbidden();
        $this->assertSame(1, app(TenantContext::class)->runAs($this->ubuntu, fn () => CompanyAccess::query()->whereNotNull('user_id')->count()));

        // The provider's view of the project's companies.
        $view = $this->fresh()->getJson($this->url("/projects/{$this->project}/companies"), $this->h($this->tp))->assertOk()->json('data');
        $this->assertSame(['MTN', 'Vodacom (Pty) Ltd'], array_column($view['companies'], 'name'));
        $this->assertSame([false, true, true], [$view['companies'][1]['access'][0]['open'], $view['companies'][1]['access'][0]['joined'], $view['companies'][1]['access'][0]['ended']]);
    }
}
