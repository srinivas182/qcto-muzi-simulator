<?php

declare(strict_types=1);

namespace Tests\Feature\Projects;

use App\Documents\FieldDictionary;
use App\Learners\IdNumbers;
use App\Models\Centre;
use App\Models\Cohort;
use App\Models\Enrolment;
use App\Models\Learner;
use App\Models\LicencePool;
use App\Models\Package;
use App\Models\Workplace;
use App\Notifications\ProjectDeadlineReminder;
use App\Programmes\GuideImporter;
use App\Tenancy\TenantContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Access\AccessTestCase;

/**
 * U7-2a (Srini, 18 Dec 2026): a SETA contract with its centres, dates and tranches; classes belong to it; the board
 * flags what needs attention; reminders go out 14 and 3 days ahead; a centre manager sees only their centre.
 */
final class ProjectsTest extends AccessTestCase
{
    private string $tp;

    private string $programme;

    private string $soweto;

    private string $durban;

    /** @var list<string> */
    private array $cohorts = [];

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2027-03-01 09:00:00');
        Notification::fake();
        app(GuideImporter::class)->import(publish: true);
        app(TenantContext::class)->clear();
        [, $this->tp] = $this->person($this->ubuntu, 'tp_admin');
        $this->programme = (string) DB::table('programmes')->where('code', 'technical-support')->value('id');
        $package = Package::query()->create(['code' => 'ts', 'name' => 'TS', 'programme_id' => $this->programme, 'includes_simulators' => true, 'includes_courses' => true, 'billing' => 'term', 'term_months' => 12, 'min_seats' => 1]);
        app(TenantContext::class)->runAs($this->ubuntu, function () use ($package): void {
            $pool = LicencePool::query()->forceCreate(['package_id' => $package->id, 'programme_id' => $this->programme, 'billing' => 'term', 'term_months' => 12, 'unit_price_cents' => 1, 'seats' => 20, 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31', 'status' => 'active']);
            $version = DB::table('programme_versions')->where('programme_id', $this->programme)->where('status', 'published')->value('id');
            $this->soweto = Centre::query()->create(['name' => 'Soweto'])->id;
            $this->durban = Centre::query()->create(['name' => 'Durban'])->id;
            foreach ([$this->soweto => 7, $this->durban => 2] as $centre => $n) {
                $cohort = Cohort::query()->create(['centre_id' => $centre, 'programme_id' => $this->programme, 'programme_version_id' => $version, 'name' => "TS {$n}", 'starts_on' => '2027-02-01', 'ends_on' => '2028-01-31', 'join_code' => 'C'.$n.'XXXXXX']);
                $this->cohorts[] = $cohort->id;
                for ($i = 0; $i < $n; $i++) {
                    $l = Learner::query()->create(['first_names' => "L{$i}", 'surname' => 'Test', 'id_type' => 'sa_id', 'status' => 'active'] + IdNumbers::protect('sa_id', '80010150090'.sprintf('%02d', $i + ($n * 10))));
                    $e = Enrolment::query()->create(['learner_id' => $l->id, 'cohort_id' => $cohort->id, 'programme_id' => $this->programme, 'programme_version_id' => $version, 'licence_pool_id' => $pool->id, 'seat_taken_at' => now(), 'started_at' => now(), 'status' => 'active']);
                    if ($centre === $this->soweto) { // one mentor for all seven learners: over 1:5
                        Workplace::query()->create(['enrolment_id' => $e->id, 'employer' => 'Vodacom', 'mentor_name' => 'Lerato Dube', 'mentor_phone' => '+27820000000', 'confirm_by' => 'link', 'starts_on' => '2027-02-01']);
                    }
                }
            }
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

    /** @return array<string, mixed> */
    private function project(): array
    {
        return $this->fresh()->postJson($this->url('/projects'), [
            'name' => 'MICT Technical Support 2027', 'funding_seta' => 'MICT SETA', 'contract_number' => 'MICT-LP-2027-041', 'type' => 'learnership',
            'programme_ids' => [$this->programme], 'centre_ids' => [$this->soweto, $this->durban], 'intake_target' => 25,
            'starts_on' => '2027-02-01', 'ends_on' => '2028-01-31', 'allowance' => 4500,
        ], $this->h($this->tp))->assertCreated()->json('data');
    }

    public function test_a_project_starts_with_mict_tranches_and_seta_dates_and_its_board_flags_what_needs_attention(): void
    {
        $p = $this->project();
        $this->assertCount(5, $p['tranches']);
        $this->assertSame(['agreements', 'registration'], array_column($p['tranches'][0]['evidence'], 'key'));
        $this->assertSame(['registration', 'report_1', 'report_2', 'report_3', 'exit'], array_column($p['sla'], 'key'));
        $this->assertSame('2027-03-03', $p['sla'][0]['due_on']); // 30 days after the start
        $this->assertAudited('project.created');

        // Classes join the project; a class at a centre outside the project is refused.
        foreach ($this->cohorts as $c) {
            $this->fresh()->putJson($this->url("/cohorts/{$c}/project"), ['project_id' => $p['id']], $this->h($this->tp))->assertOk();
        }
        $p = $this->fresh()->getJson($this->url("/projects/{$p['id']}"), $this->h($this->tp))->assertOk()->json('data');
        $this->assertSame(9, $p['enrolled']);
        $this->assertSame([['Soweto', 7], ['Durban', 2]], array_map(fn ($c) => [$c['name'], $c['enrolled']], $p['centres']));
        $flags = array_column($p['flags'], 'key');
        foreach (['sla_soon', 'intake_short', 'mentor_ratio', 'tranche_evidence'] as $f) {
            $this->assertContains($f, $flags);
        }
        $this->assertSame(['Lerato Dube', 7], [collect($p['flags'])->firstWhere('key', 'mentor_ratio')['label'], collect($p['flags'])->firstWhere('key', 'mentor_ratio')['count']]);
        $this->assertSame(['count' => 0, 'of' => 9], array_intersect_key($p['tranches'][0]['evidence'][0], ['count' => 1, 'of' => 1]));

        // The provider edits its contract's tranches: three, with amounts; one evidence item ticked by hand.
        $t = $p['tranches'];
        $rows = [
            ['id' => $t[0]['id'], 'name' => 'Registration', 'amount' => 250000, 'due_on' => '2027-03-01', 'evidence' => ['agreements', 'registration'], 'status' => 'open'],
            ['id' => $t[1]['id'], 'name' => 'Mid-term', 'amount' => 200000, 'due_on' => '2027-08-01', 'evidence' => ['registers', 'stipend_proof'], 'evidence_done' => ['registers'], 'status' => 'open'],
            ['name' => 'Completion', 'amount' => 150000, 'due_on' => '2028-01-31', 'evidence' => ['results', 'exit_verification', 'not-a-key']],
        ];
        $this->fresh()->putJson($this->url("/projects/{$p['id']}/tranches"), ['tranches' => $rows], $this->h($this->tp))->assertUnprocessable(); // unknown evidence key
        $rows[2]['evidence'] = ['results', 'exit_verification'];
        $p = $this->fresh()->putJson($this->url("/projects/{$p['id']}/tranches"), ['tranches' => $rows], $this->h($this->tp))->assertOk()->json('data');
        $this->assertSame(['Registration', 'Mid-term', 'Completion'], array_column($p['tranches'], 'name'));
        $this->assertSame([true, true], array_column($p['tranches'][1]['evidence'], 'counted')); // U7-4b: registers and stipend proof are counted by month now
        $rows[0] += ['status' => 'paid'];
        $rows[0]['status'] = 'paid';
        $p = $this->fresh()->putJson($this->url("/projects/{$p['id']}/tranches"), ['tranches' => $rows], $this->h($this->tp))->assertOk()->json('data');
        $this->assertSame('2027-03-01', $p['tranches'][0]['paid_on']);
        $this->fresh()->putJson($this->url("/projects/{$p['id']}/tranches"), ['tranches' => array_slice($rows, 1)], $this->h($this->tp))->assertUnprocessable(); // a paid tranche stays

        // Ticking the registration date done clears that flag.
        $sla = $p['sla'];
        $sla[0]['done_on'] = '2027-02-27';
        $p = $this->fresh()->patchJson($this->url("/projects/{$p['id']}"), ['sla' => $sla], $this->h($this->tp))->assertOk()->json('data');
        $this->assertNotContains('sla_soon', array_column($p['flags'], 'key'));
    }

    public function test_templates_fill_from_the_project_and_reminders_go_out_14_and_3_days_ahead(): void
    {
        $p = $this->project();
        $this->fresh()->putJson($this->url("/cohorts/{$this->cohorts[0]}/project"), ['project_id' => $p['id']], $this->h($this->tp))->assertOk();
        $values = app(TenantContext::class)->runAs($this->ubuntu, fn () => FieldDictionary::values($this->ubuntu, Enrolment::query()->where('cohort_id', $this->cohorts[0])->firstOrFail()));
        $this->assertSame(['MICT SETA', 'MICT-LP-2027-041', 'R 4 500.00'], [$values['project.funding_seta'], $values['project.contract_number'], $values['project.allowance']]);

        Carbon::setTestNow('2027-02-17 07:00:00'); // registration due 3 March: 14 days ahead
        $this->artisan('projects:remind')->assertSuccessful();
        Notification::assertSentTimes(ProjectDeadlineReminder::class, 1);
        Carbon::setTestNow('2027-02-18 07:00:00');
        $this->artisan('projects:remind')->assertSuccessful();
        Notification::assertSentTimes(ProjectDeadlineReminder::class, 1); // nothing new that day
    }

    public function test_a_centre_manager_sees_only_their_centre_and_cannot_change_projects(): void
    {
        $p = $this->project();
        foreach ($this->cohorts as $c) {
            $this->fresh()->putJson($this->url("/cohorts/{$c}/project"), ['project_id' => $p['id']], $this->h($this->tp))->assertOk();
        }
        [$manager, $token] = $this->person($this->ubuntu, 'centre_manager', ['email' => 'durban@ubuntu.test']);
        app(TenantContext::class)->runAs($this->ubuntu, fn () => DB::table('role_user')->where('user_id', $manager->id)->update(['centre_id' => $this->durban]));
        $board = $this->fresh()->getJson($this->url('/projects'), $this->h($token))->assertOk()->json('data');
        $this->assertFalse($board['can_manage']);
        $this->assertSame(2, $board['projects'][0]['enrolled']);
        $this->assertSame(['Durban'], array_column($board['projects'][0]['centres'], 'name'));
        $this->fresh()->patchJson($this->url("/projects/{$p['id']}"), ['name' => 'x'], $this->h($token))->assertForbidden();

        [, $lebone] = $this->person($this->lebone, 'tp_admin');
        $this->fresh()->getJson($this->url("/projects/{$p['id']}", 'lebone.simuwork.test'), $this->h($lebone))->assertNotFound();
        $this->assertSame([], $this->fresh()->getJson($this->url('/projects', 'lebone.simuwork.test'), $this->h($lebone))->json('data.projects'));
    }
}
