<?php

declare(strict_types=1);

namespace Tests\Feature\Projects;

use App\Learners\IdNumbers;
use App\Models\Application;
use App\Models\Centre;
use App\Models\CompanyAccess;
use App\Models\Interview;
use App\Programmes\GuideImporter;
use App\Tenancy\TenantContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Access\AccessTestCase;

/**
 * U7-3b (Srini, 18 Dec 2026): invite-only interviews. A forwarded link shows nothing without the code sent to the
 * applicant's own phone; the applicant books one of the company's slots and answers the screening test; the
 * company records the outcome.
 */
final class InterviewsTest extends AccessTestCase
{
    private const PHONE = '+27825550101';

    private string $tp;

    private string $contact;

    private string $project;

    private string $company;

    private string $application;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2027-03-01 09:00:00');
        Notification::fake();
        Mail::fake();
        app(GuideImporter::class)->import(publish: true);
        app(TenantContext::class)->clear();
        [, $this->tp] = $this->person($this->ubuntu, 'tp_admin');
        $programme = (string) DB::table('programmes')->where('code', 'technical-support')->value('id');
        [$centre, $this->application] = app(TenantContext::class)->runAs($this->ubuntu, fn () => [
            Centre::query()->create(['name' => 'Soweto'])->id,
            Application::query()->create(['programme_id' => $programme, 'first_names' => 'Sipho', 'surname' => 'Ndlovu', 'id_type' => 'sa_id', 'phone' => self::PHONE,
                'email' => 'sipho@example.com', 'locale' => 'en', 'consent_version' => '2026-12', 'status' => 'new'] + IdNumbers::protect('sa_id', '8001015009087'))->id,
        ]);
        app(TenantContext::class)->clear();
        $this->project = $this->fresh()->postJson($this->url('/projects'), ['name' => 'MICT TS 2027', 'funding_seta' => 'MICT SETA', 'type' => 'learnership', 'programme_ids' => [$programme],
            'centre_ids' => [$centre], 'intake_target' => 25, 'starts_on' => '2027-04-01', 'ends_on' => '2028-03-31'], $this->h($this->tp))->assertCreated()->json('data.id');
        $this->company = $this->fresh()->postJson($this->url('/companies'), ['name' => 'Vodacom'], $this->h($this->tp))->json('data.id');
        $this->fresh()->postJson($this->url("/projects/{$this->project}/companies"), ['company_id' => $this->company], $this->h($this->tp))->assertOk();
        [$user, $this->contact] = $this->person($this->ubuntu, 'company_contact', ['email' => 'thabo@vodacom.test']);
        app(TenantContext::class)->runAs($this->ubuntu, fn () => CompanyAccess::query()->create(['company_id' => $this->company, 'project_id' => $this->project, 'user_id' => $user->id, 'name' => 'Thabo', 'ends_on' => '2027-12-31']));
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

    public function test_only_the_applicant_can_open_the_link_book_a_slot_and_the_company_records_the_outcome(): void
    {
        // The project has a two-question screening test; the company and the provider each offer times.
        $this->fresh()->patchJson($this->url("/projects/{$this->project}"), ['screening' => [
            ['question' => 'What does a network switch do?', 'options' => ['Connects devices on a network', 'Prints documents'], 'answer' => 0],
            ['question' => 'Which port does HTTPS use?', 'options' => ['21', '443', '25'], 'answer' => 1],
        ]], $this->h($this->tp))->assertOk();
        $slot = $this->fresh()->postJson($this->url("/company/projects/{$this->project}/slots"), ['starts_at' => '2027-03-10 10:00', 'place' => 'Vodacom World, Midrand', 'capacity' => 1], $this->h($this->contact))
            ->assertCreated()->json('data.id');
        $this->fresh()->postJson($this->url('/interview-slots'), ['project_id' => $this->project, 'starts_at' => '2027-03-11 10:00', 'place' => 'Soweto campus'], $this->h($this->tp))->assertCreated();

        $first = $this->fresh()->postJson($this->url("/applications/{$this->application}/interview"), ['project_id' => $this->project, 'company_id' => $this->company], $this->h($this->tp))->assertCreated()->json('data.url');
        $url = $this->fresh()->postJson($this->url("/applications/{$this->application}/interview"), ['project_id' => $this->project, 'company_id' => $this->company], $this->h($this->tp))->assertCreated()->json('data.url');
        $this->assertAudited('interview.invited');
        $old = (string) substr($first, strrpos($first, '/') + 1);
        $token = (string) substr($url, strrpos($url, '/') + 1);
        $this->fresh()->getJson($this->url("/interview/{$old}"))->assertNotFound(); // a new invitation replaces the old link

        // Someone with the link sees only the provider and the last digits of the phone.
        $this->fresh()->getJson($this->url("/interview/{$token}"))->assertOk()->assertJsonPath('data.phone_hint', '••• 101')->assertJsonMissingPath('data.slots');
        $this->fresh()->getJson($this->url("/interview/{$token}/view"))->assertUnauthorized();
        $this->fresh()->postJson($this->url("/interview/{$token}/code"))->assertOk();
        $this->fresh()->postJson($this->url("/interview/{$token}/verify"), ['code' => '000000'])->assertUnprocessable();
        $session = $this->fresh()->postJson($this->url("/interview/{$token}/verify"), ['code' => $this->lastCode(self::PHONE)])->assertOk()->json('data.session');
        $h = ['X-Interview-Session' => $session, 'Accept' => 'application/json'];

        $view = $this->fresh()->getJson($this->url("/interview/{$token}/view"), $h)->assertOk()->json('data');
        $this->assertSame([$slot], array_column($view['slots'], 'id')); // only the company's own times
        $this->assertSame(['question', 'options'], array_keys($view['screening'][0])); // the answers never leave the server
        $this->fresh()->postJson($this->url("/interview/{$token}/book"), ['slot_id' => $slot, 'answers' => [0]], $h)->assertUnprocessable(); // answer every question
        $this->fresh()->postJson($this->url("/interview/{$token}/book"), ['slot_id' => $slot, 'answers' => [0, 2]], $h)->assertOk()->assertJsonPath('data.status', 'booked');
        $this->fresh()->postJson($this->url("/interview/{$token}/book"), ['slot_id' => $slot, 'answers' => [0, 1]], $h)->assertUnprocessable(); // once

        // The day before, a reminder goes out.
        Carbon::setTestNow('2027-03-09 07:00:00');
        $this->artisan('projects:remind')->assertSuccessful();
        $this->assertNotNull(app(TenantContext::class)->runAs($this->ubuntu, fn () => Interview::query()->where('status', 'booked')->value('reminded_at')));

        // The company sees its interview (screening 1 of 2) and appoints.
        $board = $this->fresh()->getJson($this->url("/company/projects/{$this->project}/interviews"), $this->h($this->contact))->assertOk()->json('data');
        $this->assertSame([['Sipho Ndlovu', 'booked', ['score' => 1, 'of' => 2]]], array_map(fn ($i) => [$i['name'], $i['status'], $i['screening']], $board['interviews']));
        $this->assertCount(1, $board['slots']); // not the provider's own time
        $this->fresh()->postJson($this->url("/company/projects/{$this->project}/interviews/{$board['interviews'][0]['id']}/outcome"), ['outcome' => 'appointed'], $this->h($this->contact))->assertOk();
        $this->assertAudited('interview.outcome', ['action' => 'interview.outcome']);
        $app = collect($this->fresh()->getJson($this->url('/applications'), $this->h($this->tp))->json('data'))->firstWhere('id', $this->application);
        $this->assertSame(['done', 'appointed', 'Vodacom', '1/2'], [$app['interview']['status'], $app['interview']['outcome'], $app['interview']['company'], $app['interview']['screening']]);
        $this->assertSame('contacted', $app['status']);

        // A booked time cannot be removed; another provider's people cannot reach any of it.
        $this->fresh()->deleteJson($this->url("/company/projects/{$this->project}/slots/{$slot}"), [], $this->h($this->contact))->assertOk(); // done, no longer booked
        [, $lebone] = $this->person($this->lebone, 'tp_admin');
        $this->fresh()->getJson($this->url("/interview/{$token}", 'lebone.simuwork.test'))->assertNotFound();
        $this->fresh()->getJson($this->url("/projects/{$this->project}/interviews", 'lebone.simuwork.test'), $this->h($lebone))->assertNotFound();
    }
}
