<?php

declare(strict_types=1);

namespace Tests\Feature\Documents;

use App\Documents\Induction;
use App\Documents\SigningEvidence;
use App\Learners\IdNumbers;
use App\Models\Centre;
use App\Models\Cohort;
use App\Models\Enrolment;
use App\Models\InductionRecord;
use App\Models\IssuedDocument;
use App\Models\Learner;
use App\Models\LicencePool;
use App\Models\Package;
use App\Notifications\InductionReady;
use App\Programmes\GuideImporter;
use App\Tenancy\TenantContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Feature\Access\AccessTestCase;

/** SF-3c: the learner signs the induction checklist in the app; the academy countersigns and it is issued. */
final class InductionTest extends AccessTestCase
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
            $centre = Centre::query()->create(['name' => 'Soweto']);
            $cohort = Cohort::query()->create(['centre_id' => $centre->id, 'programme_id' => $programme, 'programme_version_id' => $version, 'name' => 'TS Feb', 'starts_on' => now()->toDateString(), 'join_code' => strtoupper(Str::random(8))]);
            $learner = Learner::query()->create(['first_names' => 'Thandiwe', 'surname' => 'Mokoena', 'id_type' => 'sa_id', 'status' => 'active', 'user_id' => $user->id] + IdNumbers::protect('sa_id', '8001015009087'));

            return Enrolment::query()->create(['learner_id' => $learner->id, 'cohort_id' => $cohort->id, 'programme_id' => $programme, 'programme_version_id' => $version, 'licence_pool_id' => $pool->id, 'seat_taken_at' => now(), 'status' => 'active'])->id;
        });
    }

    public function test_the_learner_signs_the_academy_countersigns_and_the_checklist_is_issued(): void
    {
        $me = $this->bearer($this->learnerToken);
        $this->assertSame([$this->enrolment], array_column($this->fresh()->getJson($this->url('/learn/inductions'), $me)->assertOk()->json('data'), 'enrolment_id'));
        $view = $this->fresh()->getJson($this->url("/learn/enrolments/{$this->enrolment}/induction"), $me)->assertOk()->assertJsonPath('data.status', 'pending')->json('data');
        $n = count($view['items']);
        $this->assertSame(count(Induction::DEFAULT_ITEMS), $n);

        // Every item must be ticked, and the name typed as on the profile.
        $all = array_fill(0, $n, true);
        $this->fresh()->postJson($this->url("/learn/enrolments/{$this->enrolment}/induction"), ['ticks' => [true, false] + $all, 'name' => 'Thandiwe Mokoena'], $me)->assertUnprocessable()->assertJsonValidationErrors('ticks');
        $this->fresh()->postJson($this->url("/learn/enrolments/{$this->enrolment}/induction"), ['ticks' => $all, 'name' => 'Thandi'], $me)->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->fresh()->postJson($this->url("/learn/enrolments/{$this->enrolment}/induction"), ['ticks' => $all, 'name' => '  thandiwe   MOKOENA '], $me)->assertOk()->assertJsonPath('data.status', 'learner_signed');
        $this->assertSame([], $this->fresh()->getJson($this->url('/learn/inductions'), $me)->json('data'));
        $this->assertAudited('induction.learner_signed');

        // Staff see it in the class and countersign; the PDF is issued on the letterhead.
        $cohort = (string) app(TenantContext::class)->runAs($this->ubuntu, fn () => Enrolment::query()->findOrFail($this->enrolment)->cohort_id);
        $this->assertSame('learner_signed', $this->fresh()->getJson($this->url("/cohorts/{$cohort}"), $this->bearer($this->admin))->assertOk()->json('data.enrolments.0.induction'));
        $this->fresh()->get($this->url("/enrolments/{$this->enrolment}/induction.pdf"), $this->bearer($this->admin))->assertNotFound();
        // OB-17 (Varad #4): the staff bell and the Classes menu show the checklist waiting to be countersigned.
        $this->fresh()->getJson($this->url('/staff/alerts'), $this->bearer($this->admin))->assertOk()->assertJsonPath('data.items.0.kind', 'countersign')->assertJsonPath('data.items.0.count', 1)->assertJsonPath('data.items.0.to', "/admin/cohorts/{$cohort}");
        $this->assertSame(1, $this->fresh()->getJson($this->url('/nav/counts'), $this->bearer($this->admin))->assertOk()->json('data')['admin.cohorts'] ?? null);
        Notification::fake();
        $this->fresh()->postJson($this->url("/enrolments/{$this->enrolment}/induction/countersign"), [], $this->bearer($this->admin))->assertOk()->assertJsonPath('data.status', 'complete');
        // OB-17 (Varad #1): the learner is told: the bell on their home, and an email.
        Notification::assertSentOnDemand(InductionReady::class, fn (InductionReady $n) => $n->firstName === 'Thandiwe' && str_ends_with($n->url, '/learn/documents'));
        $this->assertStringContainsString('countersigned', (string) $this->fresh()->getJson($this->url('/learn/messages'), $me)->assertOk()->assertJsonPath('data.unread', 1)->json('data.items.0.body'));
        $this->assertAudited('induction.ready_notice');
        $this->assertSame(0, $this->fresh()->getJson($this->url('/staff/alerts'), $this->bearer($this->admin))->json('data.total'));
        $this->fresh()->postJson($this->url("/enrolments/{$this->enrolment}/induction/countersign"), [], $this->bearer($this->admin))->assertUnprocessable();

        $pdf = (string) $this->fresh()->get($this->url("/enrolments/{$this->enrolment}/induction.pdf"), $me)->assertOk()->getContent(); // the learner downloads it too
        $this->assertSame(app(TenantContext::class)->runAs($this->ubuntu, fn () => IssuedDocument::query()->where('kind', Induction::KIND)->value('sha256')), hash('sha256', $pdf));
        $this->fresh()->postJson($this->url("/enrolments/{$this->enrolment}/induction/countersign"), [], $me)->assertForbidden();
    }

    public function test_every_signature_keeps_a_signing_record_printed_and_shown_on_the_check_page(): void
    {
        // 5c-S (Srini): time to the second, IP, device, location (or why not), and how the signer proved who they are.
        $me = $this->bearer($this->learnerToken) + ['User-Agent' => 'Mozilla/5.0 (Linux; Android 14) Chrome/131.0 Mobile Safari/537.36'];
        $n = count($this->fresh()->getJson($this->url("/learn/enrolments/{$this->enrolment}/induction"), $me)->json('data.items'));
        $this->fresh()->postJson($this->url("/learn/enrolments/{$this->enrolment}/induction"), ['ticks' => array_fill(0, $n, true), 'name' => 'Thandiwe Mokoena',
            'latitude' => -26.2385, 'longitude' => 27.9081, 'accuracy' => 31.6, 'location' => 'shared'], $me)->assertOk();
        $this->fresh()->postJson($this->url("/enrolments/{$this->enrolment}/induction/countersign"), ['location' => 'denied'], $this->bearer($this->admin))->assertOk();

        $record = app(TenantContext::class)->runAs($this->ubuntu, fn () => InductionRecord::query()->where('enrolment_id', $this->enrolment)->firstOrFail());
        $this->assertSame(['shared', -26.2385, 27.9081, 32, 'Chrome on Android', 'signed_in'], [$record->learner_evidence['location'], $record->learner_evidence['lat'], $record->learner_evidence['lng'],
            $record->learner_evidence['accuracy_m'], $record->learner_evidence['device'], $record->learner_evidence['method']]);
        $this->assertMatchesRegularExpression('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/', $record->learner_evidence['at']); // to the second
        $this->assertSame('denied', $record->staff_evidence['location']);
        $line = SigningEvidence::line($record->learner_evidence);
        $this->assertStringContainsString('SAST', $line);
        $this->assertStringContainsString('IP 127.xx.xx.1', $line);
        $this->assertStringContainsString('Location -26.23850, 27.90810 (±32 m)', $line);
        $this->assertStringContainsString('Location not shared by the signer', SigningEvidence::line($record->staff_evidence, 'Countersigned'));

        // The public check page shows who signed and when; signed-in staff see the full record and a map link.
        $doc = app(TenantContext::class)->runAs($this->ubuntu, fn () => IssuedDocument::query()->findOrFail($record->issued_document_id));
        $public = $this->fresh()->getJson($this->url("/verify/{$doc->code}"))->assertOk()->json('data');
        $this->assertSame(['Learner', 'Academy (countersign)'], array_column($public['signatures'], 'role'));
        $this->assertNull($public['signatures'][0]['line']);
        $this->assertNull($public['signatures'][0]['map']);
        $staff = $this->fresh()->getJson($this->url("/verify/{$doc->code}"), $this->bearer($this->admin))->assertOk()->json('data');
        $this->assertTrue($staff['full']);
        $this->assertStringContainsString('openstreetmap.org/?mlat=-26.23850', (string) $staff['signatures'][0]['map']);

        // Anyone can check a copy: the issued file matches; a changed file does not.
        $pdf = Storage::disk('local')->get((string) $doc->path);
        $this->fresh()->post($this->url("/verify/{$doc->code}/file"), ['file' => UploadedFile::fake()->createWithContent('copy.pdf', (string) $pdf)], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('data.matches', true);
        $this->fresh()->post($this->url("/verify/{$doc->code}/file"), ['file' => UploadedFile::fake()->createWithContent('copy.pdf', $pdf.'x')], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('data.matches', false);
    }

    public function test_an_academy_sets_its_own_items(): void
    {
        $h = $this->bearer($this->admin);
        $this->fresh()->putJson($this->url('/letterhead/induction-items'), ['items' => ['One', 'Two']], $h)->assertUnprocessable();
        $this->fresh()->putJson($this->url('/letterhead/induction-items'), ['items' => ['Welcome and tour', 'Code of conduct', ' ', 'Appeals']], $h)
            ->assertOk()->assertJsonPath('data.induction_items', ['Welcome and tour', 'Code of conduct', 'Appeals'])->assertJsonPath('data.induction_default', false);
        $this->assertCount(3, $this->fresh()->getJson($this->url("/learn/enrolments/{$this->enrolment}/induction"), $this->bearer($this->learnerToken))->json('data.items'));
        $this->fresh()->putJson($this->url('/letterhead/induction-items'), ['items' => null], $h)->assertOk()->assertJsonPath('data.induction_default', true);
    }
}
