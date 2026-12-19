<?php

declare(strict_types=1);

namespace Tests\Feature\Access;

use App\Learners\IdNumbers;
use App\Models\Application;
use App\Models\Centre;
use App\Models\Cohort;
use App\Models\Enrolment;
use App\Models\Learner;
use App\Models\LicencePool;
use App\Models\Package;
use App\Models\User;
use App\Programmes\GuideImporter;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * CS-2: staff limited to some centres see and open only those centres' classes, learners, enrolments and
 * applications (enforced on the server), and can't widen anyone's centres on the Staff page.
 */
final class CentreLimitTest extends AccessTestCase
{
    private const SOWETO_ID = '8001015009087';

    private const DURBAN_ID = '9202204720082';

    private User $manager;

    private string $managerToken;

    private string $adminToken;

    /** @var array<string, string> */
    private array $ids = [];

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        app(GuideImporter::class)->import(publish: true);
        app(TenantContext::class)->clear();
        [, $this->adminToken] = $this->person($this->ubuntu, 'tp_admin');
        [$this->manager, $this->managerToken] = $this->person($this->ubuntu, 'centre_manager', ['email' => 'cm@ubuntu.test']);

        $programme = (string) DB::table('programmes')->where('code', 'technical-support')->value('id');
        $package = Package::query()->create(['code' => 'ts', 'name' => 'TS', 'programme_id' => $programme, 'includes_simulators' => true, 'includes_courses' => true, 'billing' => 'term', 'term_months' => 12, 'min_seats' => 1]);
        $this->ids = app(TenantContext::class)->runAs($this->ubuntu, function () use ($programme, $package): array {
            $pool = LicencePool::query()->forceCreate(['package_id' => $package->id, 'programme_id' => $programme, 'billing' => 'term', 'term_months' => 12, 'unit_price_cents' => 1, 'seats' => 5, 'starts_on' => now()->subMonth()->toDateString(), 'ends_on' => now()->addYear()->toDateString(), 'status' => 'active']);
            $version = (string) DB::table('programme_versions')->where('programme_id', $programme)->where('status', 'published')->value('id');
            $ids = [];
            foreach (['soweto' => ['Soweto', self::SOWETO_ID, 'Sipho'], 'durban' => ['Durban', self::DURBAN_ID, 'Thandi']] as $key => [$centre, $id, $first]) {
                $c = Centre::query()->create(['name' => $centre]);
                $cohort = Cohort::query()->create(['centre_id' => $c->id, 'programme_id' => $programme, 'programme_version_id' => $version, 'name' => "TS {$centre}", 'starts_on' => '2027-02-01', 'join_code' => strtoupper(Str::random(8))]);
                $learner = Learner::query()->create(['first_names' => $first, 'surname' => 'Ndlovu', 'id_type' => 'sa_id', 'status' => 'active'] + IdNumbers::protect('sa_id', $id));
                $e = Enrolment::query()->create(['learner_id' => $learner->id, 'cohort_id' => $cohort->id, 'programme_id' => $programme, 'programme_version_id' => $version, 'licence_pool_id' => $pool->id, 'seat_taken_at' => now(), 'status' => 'active']);
                $app = Application::query()->create(['programme_id' => $programme, 'centre_id' => $c->id, 'first_names' => "{$first} applicant", 'surname' => 'Dube', 'id_type' => 'sa_id', 'phone' => '+27820000000', 'consent_version' => '1'] + IdNumbers::protect('sa_id', $id));
                $ids += [$key => $c->id, "{$key}.cohort" => $cohort->id, "{$key}.learner" => $learner->id, "{$key}.enrolment" => $e->id, "{$key}.application" => $app->id];
            }
            $ids['unplaced'] = Learner::query()->create(['first_names' => 'Zola', 'surname' => 'Mkhize', 'id_type' => 'sa_id', 'status' => 'active'] + IdNumbers::protect('sa_id', '8501015800084'))->id;
            DB::table('role_user')->where('user_id', $this->manager->id)->update(['centre_id' => $ids['soweto']]);

            return $ids;
        });
    }

    public function test_a_soweto_manager_sees_and_opens_only_soweto(): void
    {
        $cm = $this->bearer($this->managerToken);
        $this->assertSame([$this->ids['soweto.cohort']], array_column($this->fresh()->getJson($this->url('/cohorts'), $cm)->assertOk()->json('data'), 'id'));
        $this->fresh()->getJson($this->url('/cohorts/'.$this->ids['durban.cohort']), $cm)->assertNotFound();
        $this->fresh()->getJson($this->url('/cohorts/'.$this->ids['soweto.cohort']), $cm)->assertOk();

        $learners = array_column($this->fresh()->getJson($this->url('/learners'), $cm)->assertOk()->json('data'), 'id');
        $this->assertEqualsCanonicalizing([$this->ids['soweto.learner'], $this->ids['unplaced']], $learners); // unplaced learners can still be placed
        $this->fresh()->getJson($this->url('/learners/'.$this->ids['durban.learner']), $cm)->assertNotFound();

        $this->fresh()->getJson($this->url('/enrolments/'.$this->ids['durban.enrolment'].'/logbook'), $cm)->assertNotFound();
        $this->fresh()->getJson($this->url('/enrolments/'.$this->ids['soweto.enrolment'].'/logbook'), $cm)->assertOk();

        $this->assertSame([$this->ids['soweto.application']], array_column($this->fresh()->getJson($this->url('/applications'), $cm)->assertOk()->json('data'), 'id'));

        // Duplicates are still found across centres: Durban's learner can't be added again from Soweto.
        $this->fresh()->postJson($this->url('/learners'), ['first_names' => 'Thandi', 'surname' => 'Ndlovu', 'id_type' => 'sa_id', 'id_number' => self::DURBAN_ID, 'email' => 'thandi@example.test'], $cm)
            ->assertUnprocessable();
    }

    public function test_the_admin_sees_every_centre_and_can_pick_one(): void
    {
        $admin = $this->bearer($this->adminToken);
        $this->assertCount(2, $this->fresh()->getJson($this->url('/cohorts'), $admin)->assertOk()->json('data'));
        $this->assertCount(3, $this->fresh()->getJson($this->url('/learners'), $admin)->assertOk()->json('data'));
        $picked = $admin + ['X-Centre' => $this->ids['durban']];
        $this->assertSame([$this->ids['durban.cohort']], array_column($this->fresh()->getJson($this->url('/cohorts'), $picked)->assertOk()->json('data'), 'id'));
        // The picker narrows lists, never the centres themselves (plan, seats and prices count every centre).
        $this->assertCount(2, array_filter($this->fresh()->getJson($this->url('/team'), $picked)->assertOk()->json('data.centres'), fn (array $c) => in_array($c['name'], ['Soweto', 'Durban'], true)));
        // A Soweto manager can't pick Durban.
        $this->assertSame([$this->ids['soweto.cohort']], array_column($this->fresh()->getJson($this->url('/cohorts'), $this->bearer($this->managerToken) + ['X-Centre' => $this->ids['durban']])->json('data'), 'id'));
    }

    public function test_a_soweto_manager_invites_and_changes_only_soweto_staff(): void
    {
        $cm = $this->bearer($this->managerToken);
        $team = $this->fresh()->getJson($this->url('/team'), $cm)->assertOk()->json('data');
        $this->assertSame(['Soweto'], array_column($team['centres'], 'name'));
        $this->assertNotContains('tp_admin', array_merge(...array_map(fn (array $p) => array_column($p['roles'], 'key'), $team['staff']))); // academy-wide people are not theirs

        $base = ['name' => 'Lerato Dube', 'email' => 'lerato@ubuntu.test', 'role' => 'facilitator'];
        $this->fresh()->postJson($this->url('/team'), $base + ['centres' => null], $cm)->assertUnprocessable()->assertJsonValidationErrors('centres');
        $this->fresh()->postJson($this->url('/team'), $base + ['centres' => [$this->ids['durban']]], $cm)->assertUnprocessable()->assertJsonValidationErrors('centres');
        $this->fresh()->postJson($this->url('/team'), $base + ['centres' => [$this->ids['soweto']]], $cm)->assertCreated();

        [$wide] = $this->person($this->ubuntu, 'facilitator', ['email' => 'wide@ubuntu.test']); // every centre
        $this->fresh()->putJson($this->url("/team/{$wide->id}"), ['role' => 'facilitator', 'centres' => [$this->ids['soweto']]], $cm)->assertUnprocessable()->assertJsonValidationErrors('centres');
    }
}
