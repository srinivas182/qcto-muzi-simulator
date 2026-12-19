<?php

declare(strict_types=1);

namespace Tests\Feature\Documents;

use App\Learners\IdNumbers;
use App\Models\Centre;
use App\Models\Cohort;
use App\Models\Enrolment;
use App\Models\Learner;
use App\Models\LicencePool;
use App\Models\Moderation;
use App\Models\Package;
use App\Programmes\GuideImporter;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Feature\Access\AccessTestCase;

/** SF-4d: a class's moderation and verification readiness, checked for staff and ticked by them. */
final class VerificationReadinessTest extends AccessTestCase
{
    private string $admin;

    private string $cohort;

    /** @var list<string> */
    private array $enrolments = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        app(GuideImporter::class)->import(publish: true);
        app(TenantContext::class)->clear();
        [, $this->admin] = $this->person($this->ubuntu, 'tp_admin');
        $this->ubuntu->update(['accreditation_number' => 'SDP-77', 'accreditation_expires_at' => now()->addYear()]);
        $programme = (string) DB::table('programmes')->where('code', 'technical-support')->value('id');
        $package = Package::query()->create(['code' => 'ts', 'name' => 'TS', 'programme_id' => $programme, 'includes_simulators' => true, 'includes_courses' => true, 'billing' => 'term', 'term_months' => 12, 'min_seats' => 1]);
        $this->cohort = app(TenantContext::class)->runAs($this->ubuntu, function () use ($programme, $package): string {
            $version = (string) DB::table('programme_versions')->where('programme_id', $programme)->where('status', 'published')->value('id');
            $pool = LicencePool::query()->forceCreate(['package_id' => $package->id, 'programme_id' => $programme, 'billing' => 'term', 'term_months' => 12, 'unit_price_cents' => 1, 'seats' => 5, 'starts_on' => now()->subMonth()->toDateString(), 'ends_on' => now()->addYear()->toDateString(), 'status' => 'active']);
            $cohort = Cohort::query()->create(['centre_id' => Centre::query()->create(['name' => 'Soweto'])->id, 'programme_id' => $programme, 'programme_version_id' => $version, 'name' => 'TS February', 'starts_on' => now()->toDateString(), 'join_code' => strtoupper(Str::random(8))]);
            foreach ([['Thandiwe', 'Mokoena', 'P0012345', '0825550101'], ['Sipho', 'Ndlovu', 'P0098765', '0825550102']] as [$first, $last, $passport, $phone]) {
                $l = Learner::query()->create(['first_names' => $first, 'surname' => $last, 'id_type' => 'passport', 'phone' => $phone, 'status' => 'active'] + IdNumbers::protect('passport', $passport));
                $this->enrolments[] = Enrolment::query()->create(['learner_id' => $l->id, 'cohort_id' => $cohort->id, 'programme_id' => $programme, 'programme_version_id' => $version, 'licence_pool_id' => $pool->id, 'seat_taken_at' => now(), 'status' => 'active'])->id;
            }

            return $cohort->id;
        });
    }

    public function test_the_checklist_checks_what_it_can_and_staff_tick_the_rest(): void
    {
        $h = $this->bearer($this->admin);
        $state = $this->fresh()->getJson($this->url("/cohorts/{$this->cohort}/verification"), $h)->assertOk()->json('data');
        $items = collect($state['sections'])->flatMap(fn ($s) => $s['items'])->keyBy('key');
        $this->assertSame(['provider', 'instruments', 'learners', 'moderation', 'visit'], array_column($state['sections'], 'key'));
        $this->assertTrue($items['accreditation']['done']);
        $this->assertSame(['have' => 0, 'of' => 2], $items['induction']['detail']);
        $this->assertEqualsCanonicalizing(['Thandiwe Mokoena', 'Sipho Ndlovu'], $items['induction']['missing']);
        $this->assertSame(['have' => 0, 'need' => 1, 'of' => 2], $items['sample']['detail']);
        $this->assertFalse($items['policies']['done']);
        $this->assertSame(2, $state['learners']);

        // One moderated portfolio meets the 25% sample of two learners.
        app(TenantContext::class)->runAs($this->ubuntu, fn () => Moderation::query()->forceCreate(['subject_type' => 'decision', 'subject_id' => (string) Str::uuid(), 'enrolment_id' => $this->enrolments[0], 'reason' => 'random', 'status' => 'agreed']));
        $this->fresh()->putJson($this->url("/cohorts/{$this->cohort}/verification/policies"), ['done' => true, 'note' => 'QMS v3, signed 2027-01-10'], $h)->assertOk();
        $this->fresh()->putJson($this->url("/cohorts/{$this->cohort}/verification/induction"), ['done' => true], $h)->assertUnprocessable(); // worked out, not ticked
        $state = $this->fresh()->getJson($this->url("/cohorts/{$this->cohort}/verification"), $h)->json('data');
        $items = collect($state['sections'])->flatMap(fn ($s) => $s['items'])->keyBy('key');
        $this->assertTrue($items['sample']['done']);
        $this->assertSame(['done' => true, 'note' => 'QMS v3, signed 2027-01-10'], array_intersect_key($items['policies'], ['done' => 1, 'note' => 1]));
        $this->assertNotNull($items['policies']['by']);
        $this->assertAudited('verification.checked');

        $pdf = (string) $this->fresh()->get($this->url("/cohorts/{$this->cohort}/verification.pdf"), $h)->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent();
        $file = (string) tempnam(sys_get_temp_dir(), 'vr');
        file_put_contents($file, $pdf);
        $text = (string) preg_replace('/\s+/', ' ', Process::run(['pdftotext', $file, '-'])->output());
        foreach (['Moderation and verification readiness', 'Learner portfolios', '0 of 2 learners', 'QMS v3', '1 moderated; 1 needed', 'DOC-'] as $want) {
            $this->assertStringContainsString($want, $text);
        }

        [, $learner] = $this->person($this->ubuntu, 'learner');
        $this->fresh()->getJson($this->url("/cohorts/{$this->cohort}/verification"), $this->bearer($learner))->assertForbidden();
    }
}
