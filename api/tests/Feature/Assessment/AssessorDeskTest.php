<?php

declare(strict_types=1);

namespace Tests\Feature\Assessment;

use App\Learners\IdNumbers;
use App\Models\AssessmentTask;
use App\Models\Centre;
use App\Models\Cohort;
use App\Models\Enrolment;
use App\Models\Learner;
use App\Models\LearnerMessage;
use App\Models\LicencePool;
use App\Models\LogbookEntry;
use App\Models\MentorLink;
use App\Models\Package;
use App\Models\ProgrammeVersion;
use App\Models\Workplace;
use App\Programmes\GuideImporter;
use App\Tenancy\TenantContext;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\Feature\Access\AccessTestCase;

/** U7-4c: send-backs to the learner and the mentor, and the redacted AI query desk that never decides. */
final class AssessorDeskTest extends AccessTestCase
{
    private Enrolment $enrolment;

    private AssessmentTask $obs;

    private string $assessor;

    /** @var list<string> */
    private array $days = [];

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2027-03-10 09:00:00');
        Notification::fake();
        app(GuideImporter::class)->import(publish: true);
        app(TenantContext::class)->clear();
        $programme = (string) DB::table('programmes')->where('code', 'technical-support')->value('id');
        $version = ProgrammeVersion::query()->where('programme_id', $programme)->where('status', 'published')->firstOrFail();
        $this->obs = AssessmentTask::query()->create(['programme_version_id' => $version->id, 'code' => 'TS-P02', 'title' => 'Observed repair', 'component' => 'practical', 'kind' => 'observation', 'position' => 2, 'settings' => ['items' => ['Works safely']], 'status' => 'published', 'content' => []]);
        $package = Package::query()->create(['code' => 'ts', 'name' => 'TS', 'programme_id' => $programme, 'includes_simulators' => true, 'includes_courses' => true, 'billing' => 'term', 'term_months' => 12, 'min_seats' => 1]);
        [$user] = $this->person($this->ubuntu, 'learner');
        $this->enrolment = app(TenantContext::class)->runAs($this->ubuntu, function () use ($user, $package, $version): Enrolment {
            $pool = LicencePool::query()->forceCreate(['package_id' => $package->id, 'programme_id' => $version->programme_id, 'billing' => 'term', 'term_months' => 12, 'unit_price_cents' => 1, 'seats' => 5, 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31', 'status' => 'active']);
            $cohort = Cohort::query()->create(['centre_id' => Centre::query()->create(['name' => 'Main'])->id, 'programme_id' => $version->programme_id, 'programme_version_id' => $version->id, 'name' => 'TS Feb', 'starts_on' => '2027-02-01', 'join_code' => strtoupper(Str::random(8))]);
            $learner = Learner::query()->create(['user_id' => $user->id, 'first_names' => 'Sipho Thabo', 'surname' => 'Ndlovu', 'id_type' => 'sa_id', 'phone' => '+27821234567', 'status' => 'active'] + IdNumbers::protect('sa_id', '8001015009087'));
            $e = Enrolment::query()->create(['learner_id' => $learner->id, 'cohort_id' => $cohort->id, 'programme_id' => $version->programme_id, 'programme_version_id' => $version->id, 'licence_pool_id' => $pool->id, 'seat_taken_at' => '2027-02-01 08:00:00', 'status' => 'active']);
            $w = Workplace::query()->create(['enrolment_id' => $e->id, 'employer' => 'Vodacom Soweto', 'mentor_name' => 'Lerato Dube', 'mentor_phone' => '+27820000000', 'confirm_by' => 'link', 'starts_on' => '2027-02-10']);
            foreach (['2027-03-01', '2027-03-02'] as $day) {
                $this->days[] = LogbookEntry::query()->create(['enrolment_id' => $e->id, 'workplace_id' => $w->id, 'client_id' => (string) Str::uuid(), 'day' => $day, 'hours' => 8,
                    'outcomes' => [], 'note' => 'Sipho replaced a power supply; call 082 123 4567 if stuck', 'status' => 'confirmed', 'confirmed_at' => now()->subDays(5), 'confirmed_via' => 'link', 'confirmed_name' => 'Lerato Dube'])->id;
            }

            return $e;
        });
        app(TenantContext::class)->clear();
        [, $this->assessor] = $this->person($this->ubuntu, 'assessor');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_the_assessor_sends_back_to_the_learner_and_to_the_mentor_with_a_reason(): void
    {
        $url = $this->url("/assess/enrolments/{$this->enrolment->id}/send-back");
        $this->fresh()->postJson($url, ['to' => 'learner', 'note' => 'ok'], $this->bearer($this->assessor))->assertUnprocessable()->assertJsonValidationErrors('note');
        $this->fresh()->postJson($url, ['to' => 'learner', 'task_id' => $this->obs->id, 'note' => 'Add a photo of the new power supply in place.'], $this->bearer($this->assessor))->assertCreated();
        $body = app(TenantContext::class)->runAs($this->ubuntu, fn () => LearnerMessage::query()->value('body'));
        $this->assertSame('More evidence needed for Observed repair: Add a photo of the new power supply in place.', $body);

        $days = $this->fresh()->getJson($url, $this->bearer($this->assessor))->assertOk()->json('data');
        $this->assertCount(2, $days);
        $this->fresh()->postJson($url, ['to' => 'mentor', 'entry_ids' => [$this->days[0]], 'note' => 'Hours look high for a half day.'], $this->bearer($this->assessor))->assertCreated()->assertJsonPath('data.days', 1);
        $entry = app(TenantContext::class)->runAs($this->ubuntu, fn () => LogbookEntry::query()->findOrFail($this->days[0]));
        $this->assertSame(['submitted', null, 'Assessor asks: Hours look high for a half day.'], [$entry->status, $entry->confirmed_at, $entry->mentor_note]);
        $this->assertSame(1, app(TenantContext::class)->runAs($this->ubuntu, fn () => MentorLink::query()->count())); // a fresh link for the mentor
        $this->assertAudited('assessments.sent_back');

        [, $learner] = $this->person($this->ubuntu, 'learner', ['email' => 'other@ubuntu.test']);
        $this->fresh()->postJson($url, ['to' => 'learner', 'note' => 'More please.'], $this->bearer($learner))->assertForbidden();
    }

    public function test_with_no_days_in_this_programme_the_desk_says_where_the_learners_days_are(): void
    {
        // Varad, 31 Dec 2026: the same learner in a second programme; the workplace days are under the first.
        $other = ProgrammeVersion::query()->whereIn('programme_id', DB::table('programmes')->where('code', '!=', 'technical-support')->select('id'))->where('status', 'published')->firstOrFail();
        $package = Package::query()->create(['code' => 'oth', 'name' => 'Other', 'programme_id' => $other->programme_id, 'includes_simulators' => true, 'includes_courses' => true, 'billing' => 'term', 'term_months' => 12, 'min_seats' => 1]);
        $second = app(TenantContext::class)->runAs($this->ubuntu, function () use ($other, $package): Enrolment {
            $pool = LicencePool::query()->forceCreate(['package_id' => $package->id, 'programme_id' => $other->programme_id, 'billing' => 'term', 'term_months' => 12, 'unit_price_cents' => 1, 'seats' => 5, 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31', 'status' => 'active']);
            $cohort = Cohort::query()->create(['centre_id' => Centre::query()->value('id'), 'programme_id' => $other->programme_id, 'programme_version_id' => $other->id, 'name' => 'Other Mar', 'starts_on' => '2027-03-01', 'join_code' => strtoupper(Str::random(8))]);

            return Enrolment::query()->create(['learner_id' => $this->enrolment->learner_id, 'cohort_id' => $cohort->id, 'programme_id' => $other->programme_id, 'programme_version_id' => $other->id, 'licence_pool_id' => $pool->id, 'seat_taken_at' => '2027-03-01 08:00:00', 'status' => 'active']);
        });
        app(TenantContext::class)->clear();
        $this->fresh()->getJson($this->url("/assess/enrolments/{$second->id}/send-back"), $this->bearer($this->assessor))->assertOk()
            ->assertJsonPath('data', [])->assertJsonPath('elsewhere', ['Technical Support']);
        $this->fresh()->getJson($this->url("/assess/enrolments/{$this->enrolment->id}/send-back"), $this->bearer($this->assessor))->assertOk()->assertJsonPath('elsewhere', []);
    }

    public function test_the_query_desk_replaces_names_and_numbers_and_never_decides(): void
    {
        $url = $this->url("/assess/enrolments/{$this->enrolment->id}/ask");
        config(['services.anthropic.key' => '']);
        $this->fresh()->postJson($url, ['question' => 'Do the logbook hours match?'], $this->bearer($this->assessor))->assertUnprocessable()->assertJsonValidationErrors('question');

        config(['services.anthropic.key' => 'k-'.str_repeat('x', 20)]);
        Http::fake(['api.anthropic.com/*' => Http::response(['content' => [['type' => 'text', 'text' => '{"answer":"[LEARNER] logged 16 hours over two days.","points":["2027-03-01","2027-03-02"]}']], 'usage' => ['input_tokens' => 10, 'output_tokens' => 10]])]);
        [, $moderator] = $this->person($this->ubuntu, 'moderator');
        $out = $this->fresh()->postJson($url, ['question' => 'Did Sipho Ndlovu (8001015009087) work with Lerato Dube at Vodacom Soweto?'], $this->bearer($moderator))->assertOk()->json('data');
        $this->assertSame('[LEARNER] logged 16 hours over two days.', $out['answer']);
        $this->assertGreaterThan(5, $out['replaced']);

        Http::assertSent(function (HttpRequest $r): bool {
            $sent = (string) json_encode($r->data());
            foreach (['Sipho', 'Ndlovu', 'Thabo', 'Lerato', 'Dube', 'Vodacom', '8001015009087', '082 123 4567'] as $secret) {
                $this->assertStringNotContainsString($secret, $sent);
            }
            $this->assertStringContainsString('Never decide or recommend competent', (string) $r['system']);

            return true;
        });
        $audit = app(TenantContext::class)->runAs($this->ubuntu, fn () => DB::table('audit_logs')->where('action', 'assessments.ai_query')->value('meta'));
        $this->assertStringNotContainsString('Sipho', (string) $audit);
    }
}
