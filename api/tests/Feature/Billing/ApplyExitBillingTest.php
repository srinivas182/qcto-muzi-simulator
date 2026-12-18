<?php

declare(strict_types=1);

namespace Tests\Feature\Billing;

use App\Billing\UsageMeter;
use App\Learners\IdNumbers;
use App\Models\BillingSetting;
use App\Models\Centre;
use App\Models\Cohort;
use App\Models\Enrolment;
use App\Models\Invoice;
use App\Models\Learner;
use App\Models\LicencePool;
use App\Models\Package;
use App\Models\Project;
use App\Models\UsageEvent;
use App\Programmes\GuideImporter;
use App\Tenancy\TenantContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\Feature\Access\AccessTestCase;

/** U7-6: the apply-to-exit invoice (centres from their first active learner, active learners, metered add-ons) and caps. */
final class ApplyExitBillingTest extends AccessTestCase
{
    private string $super;

    private string $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Carbon::setTestNow('2027-02-10 09:00:00');
        app(GuideImporter::class)->import(publish: true);
        app(TenantContext::class)->clear();
        [, $this->super] = $this->person(null, 'super_admin', ['email' => 'srini@hq.test']);
        [, $this->admin] = $this->person($this->ubuntu, 'tp_admin');
        BillingSetting::current()->update(['seller_name' => 'Mayura', 'vat_number' => '4987654321', 'bank' => ['bank' => 'FNB', 'account_number' => '62812345678', 'branch_code' => '250655']]);

        $programme = (string) DB::table('programmes')->where('code', 'technical-support')->value('id');
        $version = (string) DB::table('programme_versions')->where('programme_id', $programme)->where('status', 'published')->value('id');
        $package = Package::query()->create(['code' => 'ts', 'name' => 'TS', 'programme_id' => $programme, 'includes_simulators' => true, 'includes_courses' => true, 'billing' => 'term', 'term_months' => 12, 'min_seats' => 1]);
        app(TenantContext::class)->runAs($this->ubuntu, function () use ($programme, $version, $package): void {
            $pool = LicencePool::query()->forceCreate(['package_id' => $package->id, 'programme_id' => $programme, 'billing' => 'term', 'term_months' => 12, 'unit_price_cents' => 1, 'seats' => 9, 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31', 'status' => 'active']);
            $project = Project::query()->create(['name' => 'MICT', 'funding_seta' => 'MICT SETA', 'type' => 'internship', 'status' => 'active', 'programme_ids' => [$programme], 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31', 'intake_target' => 5, 'mentor_ratio' => 5, 'sla' => []]);
            $soweto = Centre::query()->create(['name' => 'Soweto']);
            $durban = Centre::query()->create(['name' => 'Durban']); // no learners yet: not billed
            $mk = fn (Centre $c, ?string $projectId) => Cohort::query()->create(['centre_id' => $c->id, 'programme_id' => $programme, 'programme_version_id' => $version, 'name' => 'TS '.$c->name, 'starts_on' => '2027-01-10', 'join_code' => strtoupper(Str::random(8)), 'project_id' => $projectId]);
            $project1 = $mk($soweto, $project->id);
            $mk($durban, $project->id);
            $lms = $mk($soweto, null); // an ordinary LMS class: not part of apply to exit
            $i = 0;
            foreach ([[$project1, 'active', '2027-01-12', null], [$project1, 'withdrawn', '2027-01-12', '2027-01-31'], [$project1, 'active', '2027-02-05', null], [$lms, 'active', '2027-01-12', null]] as [$cohort, $status, $started, $ended]) {
                $l = Learner::query()->create(['first_names' => 'L'.$i, 'surname' => 'N', 'id_type' => 'passport', 'status' => 'active'] + IdNumbers::protect('passport', 'P100000'.$i++));
                Enrolment::query()->create(['learner_id' => $l->id, 'cohort_id' => $cohort->id, 'programme_id' => $programme, 'programme_version_id' => $version, 'licence_pool_id' => $pool->id,
                    'seat_taken_at' => $started, 'started_at' => $started, 'ended_at' => $ended, 'status' => $status]);
            }
        });
        app(TenantContext::class)->clear();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_hq_prices_and_switches_the_package_and_the_month_is_invoiced_once_with_centres_learners_and_add_ons(): void
    {
        $hq = $this->bearer($this->super) + ['Accept' => 'application/json'];
        $this->fresh()->patchJson($this->url('/platform/billing/settings', self::HQ), ['a2e_centre_cents' => 150000, 'a2e_learner_cents' => 5000, 'addon_sms_cents' => 35, 'addon_whatsapp_cents' => null], $hq)->assertOk()
            ->assertJsonPath('data.a2e_centre_cents', 150000);
        $meter = app(UsageMeter::class);
        app(TenantContext::class)->runAs($this->ubuntu, fn () => $meter->record('sms', 'code'));
        $this->assertSame(0, app(TenantContext::class)->runAs($this->ubuntu, fn () => UsageEvent::query()->count())); // not on the package yet: nothing metered

        $this->fresh()->patchJson($this->url("/platform/providers/{$this->ubuntu->id}/apply-exit", self::HQ), ['enabled' => true], $hq)->assertOk()->assertJsonPath('data.apply_exit', true);
        $this->ubuntu->refresh();
        app(TenantContext::class)->runAs($this->ubuntu, function () use ($meter): void {
            foreach (range(1, 3) as $n) {
                $meter->record('sms', 'code');
            }
            $meter->record('whatsapp', 'reminder'); // not priced by HQ: not charged
        });

        // The provider sees this month's use and what it costs so far, and caps SMS reminders at 3.
        $mine = $this->bearer($this->admin) + ['Accept' => 'application/json'];
        $this->fresh()->getJson($this->url('/academy/addons'), $mine)->assertOk()->assertJsonPath('data.usage.sms.used', 3)->assertJsonPath('data.apply_exit', true);
        $this->fresh()->putJson($this->url('/academy/addons'), ['caps' => ['sms' => 3], 'addons' => ['whatsapp' => false]], $mine)->assertOk()->assertJsonPath('data.usage.sms.cap', 3);
        $this->ubuntu->refresh();
        app(TenantContext::class)->runAs($this->ubuntu, function () use ($meter): void {
            $this->assertFalse($meter->allowsReminder('sms')); // cap reached: reminders fall back to email
            $this->assertFalse($meter->allowsReminder('whatsapp')); // switched off
        });

        Carbon::setTestNow('2027-03-01 02:15:00');
        $this->artisan('billing:daily')->assertSuccessful();
        $this->artisan('billing:daily')->assertSuccessful(); // twice: still one invoice
        $invoices = app(TenantContext::class)->runAs($this->ubuntu, fn () => Invoice::query()->where('kind', 'apply_exit')->get());
        $this->assertCount(1, $invoices);
        $lines = collect($invoices[0]->lines)->map(fn (array $l) => [$l['description'], $l['quantity'], $l['amount_cents']])->all();
        $this->assertSame([
            ['Apply to exit: Soweto training centre, February 2027', 1, 150000],
            ['Apply to exit: active learners, February 2027', 2, 10000], // the one who left in January is not counted
            ['SMS messages, February 2027', 3, 105],
        ], $lines);
        $this->assertSame('2027-02-01', $invoices[0]->period_start?->toDateString());
    }
}
