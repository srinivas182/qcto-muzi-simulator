<?php

declare(strict_types=1);

namespace Tests\Feature\Learning;

use App\Learners\IdNumbers;
use App\Models\Centre;
use App\Models\Cohort;
use App\Models\Enrolment;
use App\Models\Learner;
use App\Models\LicencePool;
use App\Models\Package;
use App\Models\ProgrammeVersion;
use App\Programmes\GuideImporter;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Access\AccessTestCase;

/** U5-1b: a facilitator messages one learner; the learner sees it under the bell, reads it; other academies never see it. */
final class LearnerMessagesTest extends AccessTestCase
{
    public function test_a_facilitator_messages_a_learner_who_sees_and_reads_it_and_no_other_academy_can(): void
    {
        app(GuideImporter::class)->import(publish: true);
        app(TenantContext::class)->clear();
        $programme = (string) DB::table('programmes')->where('code', 'technical-support')->value('id');
        $version = ProgrammeVersion::query()->where('programme_id', $programme)->where('status', 'published')->firstOrFail();
        $package = Package::query()->create(['code' => 'ts', 'name' => 'TS', 'programme_id' => $programme, 'includes_simulators' => true, 'includes_courses' => true, 'billing' => 'term', 'term_months' => 12, 'min_seats' => 1]);
        [$user, $learnerToken] = $this->person($this->ubuntu, 'learner');
        $eid = app(TenantContext::class)->runAs($this->ubuntu, function () use ($user, $version, $package): string {
            $pool = LicencePool::query()->forceCreate(['package_id' => $package->id, 'programme_id' => $version->programme_id, 'billing' => 'term', 'term_months' => 12, 'unit_price_cents' => 1, 'seats' => 5, 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31', 'status' => 'active']);
            $cohort = Cohort::query()->create(['centre_id' => Centre::query()->create(['name' => 'Main'])->id, 'programme_id' => $version->programme_id, 'programme_version_id' => $version->id,
                'name' => 'TS', 'starts_on' => '2027-02-01', 'join_code' => strtoupper(Str::random(8))]);
            $learner = Learner::query()->create(['user_id' => $user->id, 'first_names' => 'Sipho', 'surname' => 'Ndlovu', 'id_type' => 'passport', 'phone' => '+2782'.random_int(1000000, 9999999), 'status' => 'active'] + IdNumbers::protect('passport', 'P'.random_int(1000000, 9999999)));

            return Enrolment::query()->create(['learner_id' => $learner->id, 'cohort_id' => $cohort->id, 'programme_id' => $version->programme_id, 'programme_version_id' => $version->id, 'licence_pool_id' => $pool->id, 'seat_taken_at' => '2027-02-01 08:00:00'])->id;
        });
        app(TenantContext::class)->clear();
        [, $facilitator] = $this->person($this->ubuntu, 'facilitator', ['name' => 'Mr Moyo']);
        [, $other] = $this->person($this->lebone, 'tp_admin');

        $this->fresh()->postJson($this->url("/enrolments/{$eid}/messages"), ['body' => 'Watch the ESD strap step again'], $this->bearer($facilitator))->assertCreated();
        $this->fresh()->postJson($this->url("/enrolments/{$eid}/messages"), ['body' => ''], $this->bearer($facilitator))->assertUnprocessable();
        $this->assertAudited('learning.message_sent');
        // Another academy cannot reach this learner.
        $this->fresh()->postJson($this->url("/enrolments/{$eid}/messages", 'lebone.simuwork.test'), ['body' => 'Hello'], $this->bearer($other))->assertNotFound();
        // The learner cannot message.
        $this->fresh()->postJson($this->url("/enrolments/{$eid}/messages"), ['body' => 'Hello'], $this->bearer($learnerToken))->assertForbidden();

        $box = $this->fresh()->getJson($this->url('/learn/messages'), $this->bearer($learnerToken))->assertOk()->json('data');
        $this->assertSame(1, $box['unread']);
        $this->assertSame('Watch the ESD strap step again', $box['items'][0]['body']);
        $this->assertSame('Mr Moyo', $box['items'][0]['from']);
        $this->assertSame('Technical Support', $box['items'][0]['programme']);
        $this->assertFalse($box['items'][0]['read']);

        $this->fresh()->postJson($this->url('/learn/messages/read'), [], $this->bearer($learnerToken))->assertOk()->assertJsonPath('data.read', 1);
        $this->assertSame(0, $this->fresh()->getJson($this->url('/learn/messages'), $this->bearer($learnerToken))->json('data.unread'));
    }
}
