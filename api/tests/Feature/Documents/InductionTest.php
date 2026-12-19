<?php

declare(strict_types=1);

namespace Tests\Feature\Documents;

use App\Documents\Induction;
use App\Learners\IdNumbers;
use App\Models\Centre;
use App\Models\Cohort;
use App\Models\Enrolment;
use App\Models\IssuedDocument;
use App\Models\Learner;
use App\Models\LicencePool;
use App\Models\Package;
use App\Programmes\GuideImporter;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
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
        $this->fresh()->postJson($this->url("/enrolments/{$this->enrolment}/induction/countersign"), [], $this->bearer($this->admin))->assertOk()->assertJsonPath('data.status', 'complete');
        $this->fresh()->postJson($this->url("/enrolments/{$this->enrolment}/induction/countersign"), [], $this->bearer($this->admin))->assertUnprocessable();

        $pdf = (string) $this->fresh()->get($this->url("/enrolments/{$this->enrolment}/induction.pdf"), $me)->assertOk()->getContent(); // the learner downloads it too
        $this->assertSame(app(TenantContext::class)->runAs($this->ubuntu, fn () => IssuedDocument::query()->where('kind', Induction::KIND)->value('sha256')), hash('sha256', $pdf));
        $this->fresh()->postJson($this->url("/enrolments/{$this->enrolment}/induction/countersign"), [], $me)->assertForbidden();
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
