<?php

declare(strict_types=1);

namespace Tests\Feature\Documents;

use App\Learners\IdNumbers;
use App\Models\Centre;
use App\Models\Cohort;
use App\Models\Enrolment;
use App\Models\Learner;
use App\Models\LicencePool;
use App\Models\Package;
use App\Programmes\GuideImporter;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Feature\Access\AccessTestCase;

/** SF-4e-2: the learner's document wallet, and the app's one-time link to open a document. */
final class LearnerWalletTest extends AccessTestCase
{
    private string $admin;

    private string $learnerToken;

    private string $enrolment;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        app(GuideImporter::class)->import(publish: true);
        app(TenantContext::class)->clear();
        [, $this->admin] = $this->person($this->ubuntu, 'tp_admin');
        [$user, $this->learnerToken] = $this->person($this->ubuntu, 'learner', ['email' => 'thandi@example.test']);
        $programme = (string) DB::table('programmes')->where('code', 'technical-support')->value('id');
        $package = Package::query()->create(['code' => 'ts', 'name' => 'TS', 'programme_id' => $programme, 'includes_simulators' => true, 'includes_courses' => true, 'billing' => 'term', 'term_months' => 12, 'min_seats' => 1]);
        $this->enrolment = app(TenantContext::class)->runAs($this->ubuntu, function () use ($programme, $package, $user): string {
            $version = (string) DB::table('programme_versions')->where('programme_id', $programme)->where('status', 'published')->value('id');
            $pool = LicencePool::query()->forceCreate(['package_id' => $package->id, 'programme_id' => $programme, 'billing' => 'term', 'term_months' => 12, 'unit_price_cents' => 1, 'seats' => 5, 'starts_on' => now()->subMonth()->toDateString(), 'ends_on' => now()->addYear()->toDateString(), 'status' => 'active']);
            $cohort = Cohort::query()->create(['centre_id' => Centre::query()->create(['name' => 'Soweto'])->id, 'programme_id' => $programme, 'programme_version_id' => $version, 'name' => 'TS Feb', 'starts_on' => now()->toDateString(), 'join_code' => strtoupper(Str::random(8))]);
            $learner = Learner::query()->create(['first_names' => 'Thandiwe', 'surname' => 'Mokoena', 'id_type' => 'sa_id', 'status' => 'active', 'user_id' => $user->id] + IdNumbers::protect('sa_id', '8001015009087'));

            return Enrolment::query()->create(['learner_id' => $learner->id, 'cohort_id' => $cohort->id, 'programme_id' => $programme, 'programme_version_id' => $version, 'licence_pool_id' => $pool->id, 'seat_taken_at' => now(), 'status' => 'active'])->id;
        });
    }

    public function test_the_learner_sees_their_documents_and_opens_them_through_a_one_time_link(): void
    {
        $me = $this->bearer($this->learnerToken);
        $docs = fn () => collect($this->fresh()->getJson($this->url('/learn/documents'), $me)->assertOk()->json('data.0.documents'))->keyBy('key');
        $d = $docs();
        $this->assertSame(['waiting', 'to_sign'], [$d['letter']['state'], $d['induction']['state']]);
        $this->assertSame("/learn/enrolments/{$this->enrolment}/induction", $d['induction']['sign']);
        $this->assertFalse($d->has('work_experience'));
        $this->fresh()->postJson($this->url('/learn/documents/link'), ['enrolment_id' => $this->enrolment, 'key' => 'letter'], $me)->assertNotFound(); // not issued yet

        $this->fresh()->postJson($this->url("/enrolments/{$this->enrolment}/acceptance-letter"), [], $this->bearer($this->admin))->assertOk();
        $d = $docs();
        $this->assertSame('ready', $d['letter']['state']);
        $this->assertMatchesRegularExpression('/^DOC-\\d{4}-\\d{6}$/', $d['letter']['number']);
        $this->fresh()->get($this->url("/enrolments/{$this->enrolment}/acceptance-letter"), $me)->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $url = (string) $this->fresh()->postJson($this->url('/learn/documents/link'), ['enrolment_id' => $this->enrolment, 'key' => 'letter'], $me)->assertOk()->json('data.url');
        $this->assertMatchesRegularExpression('#^https://[^/]+/api/v1/learn/documents/file/[A-Za-z0-9]{48}$#', $url);
        $path = '/learn/documents/file/'.substr($url, -48);
        $this->fresh()->get($this->url($path))->assertOk()->assertHeader('Content-Type', 'application/pdf'); // no sign-in needed
        $this->fresh()->get($this->url($path))->assertNotFound(); // one time only
        $this->assertAudited('wallet.document_opened');
    }

    public function test_a_learner_never_sees_or_opens_someone_elses_documents(): void
    {
        [, $other] = $this->person($this->ubuntu, 'learner', ['email' => 'sipho@example.test']);
        $this->fresh()->postJson($this->url("/enrolments/{$this->enrolment}/acceptance-letter"), [], $this->bearer($this->admin))->assertOk();
        $this->assertSame([], $this->fresh()->getJson($this->url('/learn/documents'), $this->bearer($other))->assertOk()->json('data'));
        $this->fresh()->postJson($this->url('/learn/documents/link'), ['enrolment_id' => $this->enrolment, 'key' => 'letter'], $this->bearer($other))->assertNotFound();
        $this->fresh()->get($this->url("/enrolments/{$this->enrolment}/acceptance-letter"), $this->bearer($other))->assertNotFound();
        $this->fresh()->get($this->url('/learn/documents/file/'.str_repeat('a', 48)))->assertNotFound();
        $this->fresh()->getJson($this->url('/learn/documents'))->assertUnauthorized();
    }
}
