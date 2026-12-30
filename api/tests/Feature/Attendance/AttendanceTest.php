<?php

declare(strict_types=1);

namespace Tests\Feature\Attendance;

use App\Assessment\PortfolioExport;
use App\Attendance\Attendance;
use App\Attendance\PhoneKey;
use App\Attendance\StillHereNotices;
use App\Jobs\StillHereNotify;
use App\Learners\IdNumbers;
use App\Learning\ActivityCatalogue;
use App\Models\Activity;
use App\Models\AssessmentDecision;
use App\Models\AssessmentTask;
use App\Models\Attempt;
use App\Models\AttendanceDevice;
use App\Models\AttendanceMark;
use App\Models\AttendanceSession;
use App\Models\AuditLog;
use App\Models\Centre;
use App\Models\Cohort;
use App\Models\CourseAssessment;
use App\Models\Enrolment;
use App\Models\Learner;
use App\Models\LearnerMessage;
use App\Models\LicencePool;
use App\Models\Package;
use App\Models\PracticalChecklistItem;
use App\Models\PracticalPhoto;
use App\Models\PracticalRecord;
use App\Models\ProgrammeVersion;
use App\Models\PushSubscription;
use App\Notifications\CheckInPhoneApproved;
use App\Notify\PushSender;
use App\Programmes\GuideImporter;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Access\AccessTestCase;
use Tests\Support\FakePush;

/** Sprint 8.1: attendance registers, rotating codes, geofence flags, offline check-ins, selfies and retention. */
final class AttendanceTest extends AccessTestCase
{
    private ProgrammeVersion $version;

    private Cohort $cohort;

    private string $facilitator;

    private string $admin;

    /** @var array{0: string, 1: Enrolment} */
    private array $sipho;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2027-03-10 06:55:00'); // 08:55 in Johannesburg
        Storage::fake('local');
        app(GuideImporter::class)->import(publish: true);
        app(TenantContext::class)->clear();
        $programme = (string) DB::table('programmes')->where('code', 'technical-support')->value('id');
        $this->version = ProgrammeVersion::query()->where('programme_id', $programme)->where('status', 'published')->firstOrFail();
        $this->cohort = app(TenantContext::class)->runAs($this->ubuntu, fn () => Cohort::query()->create([
            'centre_id' => Centre::query()->create(['name' => 'Soweto', 'latitude' => -26.2485, 'longitude' => 27.8540, 'geofence_radius_m' => 150])->id,
            'programme_id' => $programme, 'programme_version_id' => $this->version->id, 'name' => 'TS March', 'starts_on' => '2027-03-01', 'join_code' => strtoupper(Str::random(8)),
        ]));
        [$user, $this->facilitator] = $this->person($this->ubuntu, 'facilitator');
        app(TenantContext::class)->runAs($this->ubuntu, fn () => $this->cohort->facilitators()->attach($user->id, ['tenant_id' => $this->ubuntu->id]));
        [, $this->admin] = $this->person($this->ubuntu, 'tp_admin');
        $this->sipho = $this->enrolled('Sipho');
        // Most tests check in without a selfie; the default (selfie on) has its own test.
        app(TenantContext::class)->runAs($this->ubuntu, fn () => $this->ubuntu->forceFill(['settings' => ['attendance' => ['selfie' => false]]])->save());
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @return array{0: string, 1: Enrolment} */
    private function enrolled(string $name): array
    {
        [$user, $token] = $this->person($this->ubuntu, 'learner');
        $package = Package::query()->create(['code' => 'ts'.Str::random(4), 'name' => 'TS', 'programme_id' => $this->version->programme_id, 'includes_simulators' => true, 'includes_courses' => true, 'billing' => 'term', 'term_months' => 12, 'min_seats' => 1]);

        return [$token, app(TenantContext::class)->runAs($this->ubuntu, function () use ($user, $package, $name): Enrolment {
            $pool = LicencePool::query()->forceCreate(['package_id' => $package->id, 'programme_id' => $this->version->programme_id, 'billing' => 'term', 'term_months' => 12, 'unit_price_cents' => 1, 'seats' => 5, 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31', 'status' => 'active']);
            $learner = Learner::query()->create(['user_id' => $user->id, 'first_names' => $name, 'surname' => 'Ndlovu', 'id_type' => 'passport', 'phone' => '+2782'.random_int(1000000, 9999999), 'status' => 'active'] + IdNumbers::protect('passport', 'P'.random_int(1000000, 9999999)));

            return Enrolment::query()->create(['learner_id' => $learner->id, 'cohort_id' => $this->cohort->id, 'programme_id' => $this->version->programme_id, 'programme_version_id' => $this->version->id, 'licence_pool_id' => $pool->id, 'seat_taken_at' => '2027-03-01 08:00:00', 'status' => 'active']);
        })];
    }

    private function open(array $body = []): TestResponse
    {
        return $this->fresh()->postJson($this->url("/cohorts/{$this->cohort->id}/attendance-sessions"), $body + ['starts_at' => '2027-03-10T09:00:00+02:00', 'ends_at' => '2027-03-10T12:00:00+02:00', 'title' => 'Networking'], $this->bearer($this->facilitator));
    }

    /** @param array{0: string, 1: Enrolment} $who */
    private function checkIn(array $who, array $body, ?UploadedFile $selfie = null): TestResponse
    {
        $data = $body + ['client_id' => (string) Str::uuid(), 'enrolment_id' => $who[1]->id];
        if ($selfie !== null) {
            $data['selfie'] = $selfie;
        }

        return $this->fresh()->post($this->url('/learn/attendance/check-in'), $data, $this->bearer($who[0]) + ['Accept' => 'application/json']);
    }

    private function code(string $session, ?string $at = null): string
    {
        return app(TenantContext::class)->runAs($this->ubuntu, fn () => Attendance::code(AttendanceSession::query()->findOrFail($session), $at === null ? null : CarbonImmutable::parse($at)));
    }

    public function test_the_rotating_code_is_stable_in_a_window_changes_after_and_accepts_the_last_one(): void
    {
        $s = new AttendanceSession(['secret' => str_repeat('ab', 32)]);
        $t = CarbonImmutable::parse('2027-03-10 07:00:00');
        $this->assertMatchesRegularExpression('/^\d{6}$/', Attendance::code($s, $t));
        $this->assertSame(Attendance::code($s, $t), Attendance::code($s, $t->addSeconds(29)));
        $this->assertNotSame(Attendance::code($s, $t), Attendance::code($s, $t->addSeconds(30)));
        $this->assertTrue(Attendance::valid($s, Attendance::code($s, $t), $t->addSeconds(45)));  // a slow typist
        $this->assertFalse(Attendance::valid($s, Attendance::code($s, $t), $t->addSeconds(75))); // too old
        $this->assertSame(0, Attendance::metres(-26.2485, 27.8540, -26.2485, 27.8540));
        $this->assertEqualsWithDelta(1112, Attendance::metres(-26.2485, 27.8540, -26.2385, 27.8540), 5);
    }

    public function test_a_learner_checks_in_with_the_code_location_and_selfie_and_the_facilitator_sees_it(): void
    {
        $open = $this->open()->assertCreated()->assertJsonPath('data.counts.waiting', 1)->assertJsonMissingPath('data.secret');
        $id = (string) $open->json('data.id');
        $this->assertSame($open->json('data.now.code'), $this->code($id));
        $this->assertSame("simuwork:attend:{$id}:".$open->json('data.now.code'), $open->json('data.now.qr'));
        $this->assertAudited('attendance.opened');

        $this->checkIn($this->sipho, ['code' => '000000', 'latitude' => -26.2485, 'longitude' => 27.8540])->assertUnprocessable()->assertJsonValidationErrors('code');

        // A selfie needs consent first; then it's stored privately.
        $selfie = UploadedFile::fake()->image('me.jpg', 320, 320)->size(60);
        $this->checkIn($this->sipho, ['code' => $this->code($id), 'latitude' => -26.2486, 'longitude' => 27.8541, 'accuracy_m' => 20], $selfie)->assertUnprocessable()->assertJsonValidationErrors('consent');
        $client = (string) Str::uuid();
        $this->checkIn($this->sipho, ['client_id' => $client, 'code' => $this->code($id), 'latitude' => -26.2486, 'longitude' => 27.8541, 'accuracy_m' => 20, 'consent' => '1'], UploadedFile::fake()->image('me.jpg', 320, 320)->size(60))
            ->assertOk()->assertJsonPath('data.status', 'present')->assertJsonPath('data.flags', ['not_registered']);
        app(TenantContext::class)->runAs($this->ubuntu, fn () => $this->assertDatabaseHas('user_consents', ['purpose' => 'attendance_selfie', 'version' => '2026-12', 'granted' => true]));
        // Sent twice from the phone: the same mark.
        $this->checkIn($this->sipho, ['client_id' => $client, 'code' => '999999'])->assertOk()->assertJsonPath('data.status', 'present');

        $register = $this->fresh()->getJson($this->url("/attendance-sessions/{$id}"), $this->bearer($this->facilitator))->assertOk()
            ->assertJsonPath('data.counts.present', 1)->assertJsonPath('data.rows.0.selfie', true)->assertJsonPath('data.rows.0.distance_m', 15);
        $mark = (string) $register->json('data.rows.0.mark_id');
        $this->fresh()->get($this->url("/attendance-marks/{$mark}/selfie"), $this->bearer($this->facilitator))->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->fresh()->get($this->url("/attendance-marks/{$mark}/selfie"), $this->bearer($this->sipho[0]) + ['Accept' => 'application/json'])->assertForbidden();

        $today = $this->fresh()->getJson($this->url('/attendance/today'), $this->bearer($this->facilitator))->assertOk();
        $this->assertSame([$id], array_column($today->json('data.sessions'), 'id'));
    }

    public function test_far_away_late_and_offline_check_ins_are_flagged_not_refused(): void
    {
        $id = (string) $this->open()->json('data.id');
        $thandi = $this->enrolled('Thandi');
        $bongi = $this->enrolled('Bongi');

        // 1.1 km away: flagged.
        $this->checkIn($this->sipho, ['code' => $this->code($id), 'latitude' => -26.2385, 'longitude' => 27.8540, 'accuracy_m' => 30])->assertOk()->assertJsonPath('data.flags', ['outside', 'not_registered']);
        // No location at all: flagged.
        $this->checkIn($thandi, ['code' => $this->code($id)])->assertOk()->assertJsonPath('data.flags', ['no_location', 'not_registered']);

        // Offline at 09:05 with that moment's code, sent at 09:40: present, flagged offline.
        Carbon::setTestNow('2027-03-10 07:40:00');
        // Scanned from the screen: the session is known, the class isn't sent.
        $this->checkIn($bongi, ['code' => '123', 'session_id' => $id, 'enrolment_id' => null])->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->checkIn($bongi, ['code' => $this->code($id, '2027-03-10 07:05:00'), 'at' => '2027-03-10T09:05:10+02:00', 'offline' => '1', 'latitude' => -26.2485, 'longitude' => 27.8540])
            ->assertOk()->assertJsonPath('data.status', 'present')->assertJsonPath('data.flags', ['offline', 'not_registered']);
        // A code from 09:05 doesn't work at 09:40 online.
        $late = $this->enrolled('Late');
        $this->checkIn($late, ['code' => $this->code($id, '2027-03-10 07:05:00'), 'latitude' => -26.2485, 'longitude' => 27.8540])->assertUnprocessable();
        // After the 15-minute grace: late.
        $this->checkIn($late, ['code' => $this->code($id), 'latitude' => -26.2485, 'longitude' => 27.8540])->assertOk()->assertJsonPath('data.status', 'late');

        // Showing up counts as an active day for the learner's streak.
        $this->fresh()->getJson($this->url("/learn/enrolments/{$this->sipho[1]->id}/rewards"), $this->bearer($this->sipho[0]))->assertOk()->assertJsonPath('data.streak.days', 1)->assertJsonPath('data.streak.today', true);

        $this->fresh()->getJson($this->url("/attendance-sessions/{$id}"), $this->bearer($this->facilitator))->assertOk()
            ->assertJsonPath('data.counts.present', 3)->assertJsonPath('data.counts.late', 1)->assertJsonPath('data.counts.flagged', 2);
    }

    public function test_the_facilitator_marks_by_hand_with_a_reason_and_closing_marks_the_rest_absent(): void
    {
        $id = (string) $this->open()->json('data.id');
        $thandi = $this->enrolled('Thandi');
        $this->fresh()->postJson($this->url("/attendance-sessions/{$id}/marks"), ['enrolment_id' => $thandi[1]->id, 'status' => 'present'], $this->bearer($this->facilitator))->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->fresh()->postJson($this->url("/attendance-sessions/{$id}/marks"), ['enrolment_id' => $thandi[1]->id, 'status' => 'present', 'reason' => 'Phone battery flat'], $this->bearer($this->facilitator))
            ->assertOk()->assertJsonPath('data.counts.present', 1);
        $this->assertAudited('attendance.marked');
        // A learner can't mark the register.
        $this->fresh()->postJson($this->url("/attendance-sessions/{$id}/marks"), ['enrolment_id' => $this->sipho[1]->id, 'status' => 'present', 'reason' => 'me'], $this->bearer($this->sipho[0]))->assertForbidden();

        $this->fresh()->postJson($this->url("/attendance-sessions/{$id}/close"), [], $this->bearer($this->facilitator))->assertOk()
            ->assertJsonPath('data.closed', true)->assertJsonPath('data.counts.absent', 1)->assertJsonPath('data.counts.waiting', 0);
        $this->assertAudited('attendance.closed');
        // Closed: no more online check-ins.
        $this->checkIn($this->sipho, ['code' => $this->code($id), 'latitude' => -26.2485, 'longitude' => 27.8540])->assertUnprocessable();

        $this->fresh()->getJson($this->url("/learn/enrolments/{$this->sipho[1]->id}/attendance"), $this->bearer($this->sipho[0]))->assertOk()->assertJsonPath('data.rate', 0)->assertJsonPath('data.sessions.0.status', 'absent');
        $this->fresh()->getJson($this->url("/learn/enrolments/{$thandi[1]->id}/attendance"), $this->bearer($thandi[0]))->assertOk()->assertJsonPath('data.rate', 100);
        $this->fresh()->getJson($this->url("/learn/enrolments/{$thandi[1]->id}/attendance"), $this->bearer($this->sipho[0]))->assertNotFound();
    }

    public function test_selfies_are_deleted_after_the_retention_period_and_other_providers_see_nothing(): void
    {
        $id = (string) $this->open()->json('data.id');
        $this->checkIn($this->sipho, ['code' => $this->code($id), 'latitude' => -26.2485, 'longitude' => 27.8540, 'consent' => '1'], UploadedFile::fake()->image('me.jpg', 200, 200)->size(40))->assertOk();
        $path = (string) app(TenantContext::class)->runAs($this->ubuntu, fn () => AttendanceMark::query()->value('selfie_path'));
        Storage::disk('local')->assertExists($path);

        $this->artisan('attendance:purge-selfies')->assertSuccessful();
        Storage::disk('local')->assertExists($path); // still within 90 days
        Carbon::setTestNow('2027-06-10 07:00:00');
        $this->artisan('attendance:purge-selfies')->assertSuccessful();
        Storage::disk('local')->assertMissing($path);
        $this->assertNull(app(TenantContext::class)->runAs($this->ubuntu, fn () => AttendanceMark::query()->value('selfie_path')));

        [, $lebone] = $this->person($this->lebone, 'tp_admin');
        $this->fresh()->getJson($this->url("/attendance-sessions/{$id}", 'lebone.simuwork.test'), $this->bearer($lebone))->assertNotFound();
    }

    public function test_the_staff_app_home_shows_only_what_each_role_uses(): void
    {
        $id = (string) $this->open()->json('data.id');
        $this->fresh()->postJson($this->url("/attendance-sessions/{$id}/close"), [], $this->bearer($this->facilitator))->assertOk();

        $f = $this->fresh()->getJson($this->url('/staff/today'), $this->bearer($this->facilitator))->assertOk();
        $this->assertSame([$id], array_column($f->json('data.registers'), 'id'));
        $f->assertJsonMissingPath('data.registers.0.rows')->assertJsonMissingPath('data.numbers')->assertJsonPath('data.classes.0.name', 'TS March');

        $m = $this->fresh()->getJson($this->url('/staff/today'), $this->bearer($this->admin))->assertOk();
        $m->assertJsonPath('data.numbers.learners', 1)->assertJsonPath('data.numbers.attendance_week', 0)->assertJsonPath('data.numbers.at_risk', 1);

        $this->fresh()->getJson($this->url('/staff/today'), $this->bearer($this->sipho[0]))->assertOk()->assertExactJson(['data' => []]);
        [, $mod] = $this->person($this->ubuntu, 'moderator');
        $this->fresh()->getJson($this->url('/staff/today'), $this->bearer($mod))->assertOk()->assertJsonPath('data.moderation.open', 0);
    }

    public function test_u3_1_the_provider_home_shows_what_needs_doing_who_is_live_and_the_seats_and_reminds_quiet_learners_in_one_click(): void
    {
        $sipho = $this->sipho[1];
        $activity = app(TenantContext::class)->runAs(null, function (): string {
            $a = app(ActivityCatalogue::class)->create($this->version, ['kind' => 'lesson', 'code' => 'TS-LIVE', 'title' => 'Working safely', 'weight' => 1, 'required' => true], []);
            app(ActivityCatalogue::class)->publish($a);

            return $a->id;
        }, platform: true);
        $thandi = $this->enrolled('Thandi Zanele')[1];
        app(TenantContext::class)->runAs($this->ubuntu, function () use ($sipho, $thandi, $activity): void {
            $sipho->update(['started_at' => now()->subDays(10), 'last_activity_at' => now()->subDays(9)]); // quiet for a week
            $thandi->update(['started_at' => now()->subDay(), 'last_activity_at' => now()]);
            Attempt::query()->create(['client_id' => (string) Str::uuid(), 'enrolment_id' => $thandi->id, 'activity_id' => $activity, 'mode' => 'practice', 'content_version' => 1, 'started_at' => now()->subMinutes(4), 'completed' => false, 'duration_seconds' => 0, 'result' => []]);
        });
        $m = $this->fresh()->getJson($this->url('/staff/today'), $this->bearer($this->admin))->assertOk()->json('data');
        $this->assertSame(['id' => 'quiet', 'count' => 1, 'to' => '/admin/reports', 'action' => 'nudge'], $m['needs'][0]);
        $this->assertContains('seats_free', array_column($m['needs'], 'id'));
        $this->assertSame(1, $m['live']['count']);
        $this->assertSame('Thandi N.', $m['live']['people'][0]['name']); // U5-2: first name and the surname's initial (preview T1)
        $this->assertNull($m['live']['people'][0]['left']); // practice has no clock
        $this->assertSame(10, $m['seats']['total']);
        $this->assertSame(2, $m['seats']['used']);

        // U5-2 (preview T1): the board. Stuck in practice (4 tries this week, best under 50), a real job failed on a
        // safety step, and a failed mid-course waiting for its retake, each per learner; the headline numbers and the class.
        app(TenantContext::class)->runAs($this->ubuntu, function () use ($sipho, $thandi, $activity): void {
            foreach ([20, 30, 35, 40] as $i => $score) {
                Attempt::query()->create(['client_id' => (string) Str::uuid(), 'enrolment_id' => $sipho->id, 'activity_id' => $activity, 'mode' => 'practice', 'content_version' => 1, 'started_at' => now()->subHours(5 - $i), 'finished_at' => now()->subHours(5 - $i)->addMinutes(9), 'completed' => true, 'score' => $score, 'duration_seconds' => 540, 'result' => ['passed' => false]]);
            }
            Attempt::query()->create(['client_id' => (string) Str::uuid(), 'enrolment_id' => $thandi->id, 'activity_id' => $activity, 'mode' => 'job', 'content_version' => 1, 'started_at' => now()->subHours(2), 'finished_at' => now()->subHours(2)->addMinutes(12), 'completed' => true, 'score' => 55, 'duration_seconds' => 720, 'result' => ['passed' => false, 'critical' => true]]);
            Attempt::query()->create(['client_id' => (string) Str::uuid(), 'enrolment_id' => $sipho->id, 'activity_id' => $activity, 'mode' => 'job', 'content_version' => 1, 'started_at' => now()->subHours(3), 'finished_at' => now()->subHours(3)->addMinutes(12), 'completed' => true, 'score' => 81, 'duration_seconds' => 720, 'result' => ['passed' => true]]);
            CourseAssessment::query()->create(['enrolment_id' => $thandi->id, 'stage' => 'mid', 'attempt' => 1, 'paper' => [], 'jobs' => [], 'started_at' => now()->subDay(), 'deadline_at' => now()->subDay()->addHour(), 'score' => 52, 'passed' => false, 'finished_at' => now()->subDay()->addMinutes(40)]);
        });
        $b = $this->fresh()->getJson($this->url('/staff/today'), $this->bearer($this->admin))->assertOk()->json('data.board');
        $this->assertSame(['safety', 'stuck', 'retake'], array_column($b['cases'], 'kind'));
        $this->assertSame(['Thandi N.', 'Sipho N.', 'Thandi N.'], array_column($b['cases'], 'learner'));
        $this->assertSame(['tries' => 4, 'score' => 40], ['tries' => $b['cases'][1]['tries'], 'score' => $b['cases'][1]['score']]);
        $this->assertSame('mid', $b['cases'][2]['stage']);
        $this->assertSame(1, $b['kpis']['jobs_passed']);
        $this->assertSame(52, $b['kpis']['mid_avg']);
        $this->assertSame(2, $b['kpis']['active_week']);
        $this->assertSame(1, $b['classes'][0]['jobs_passed']);
        $this->assertSame(52, $b['classes'][0]['mid_avg']);

        // One click reminds every quiet learner, within the weekly limit.
        $this->fresh()->postJson($this->url('/staff/today/nudge-quiet'), [], $this->bearer($this->admin))->assertOk()->assertJsonPath('data.sent', 1);
        $this->fresh()->postJson($this->url('/staff/today/nudge-quiet'), [], $this->bearer($this->admin))->assertOk()->assertJsonPath('data', ['sent' => 0, 'skipped' => 1]);
        $this->assertAudited('learning.reminder_sent');
        // A facilitator sees their classes' needs (no seats) and can't send the reminders without the right.
        $f = $this->fresh()->getJson($this->url('/staff/today'), $this->bearer($this->facilitator))->assertOk();
        $f->assertJsonPath('data.needs.0.id', 'quiet')->assertJsonMissingPath('data.seats');
        $this->fresh()->postJson($this->url('/staff/today/nudge-quiet'), [], $this->bearer($this->facilitator))->assertForbidden();
    }

    public function test_the_register_exports_as_csv_and_pdf_and_shows_on_class_progress(): void
    {
        $id = (string) $this->open(['title' => '=HYPERLINK("x")'])->json('data.id');
        $this->checkIn($this->sipho, ['code' => $this->code($id), 'latitude' => -26.2485, 'longitude' => 27.8540])->assertOk();
        $thandi = $this->enrolled('Thandi');
        $this->fresh()->postJson($this->url("/attendance-sessions/{$id}/close"), [], $this->bearer($this->facilitator))->assertOk();

        $csv = $this->fresh()->get($this->url("/cohorts/{$this->cohort->id}/attendance.csv?from=2027-03-01&to=2027-03-31"), $this->bearer($this->facilitator))->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=utf-8')->getContent();
        $lines = array_values(array_filter(explode("\n", (string) $csv)));
        $this->assertCount(3, $lines);
        $this->assertStringContainsString('2027-03-10,09:00,12:00,"\'=HYPERLINK(""x"")",centre,"Sipho Ndlovu",present,08:55', $lines[1]);
        $this->assertStringContainsString('"Thandi Ndlovu",absent', $lines[2]);
        $this->assertAudited('attendance.exported');
        $this->fresh()->get($this->url("/cohorts/{$this->cohort->id}/attendance.csv?from=2026-01-01&to=2027-03-31"), $this->bearer($this->facilitator) + ['Accept' => 'application/json'])->assertUnprocessable();

        $pdf = $this->fresh()->get($this->url("/attendance-sessions/{$id}/register.pdf"), $this->bearer($this->facilitator))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', (string) $pdf->getContent());
        $this->assertAudited('attendance.register_printed');
        $this->fresh()->get($this->url("/attendance-sessions/{$id}/register.pdf"), $this->bearer($this->sipho[0]) + ['Accept' => 'application/json'])->assertForbidden();

        $board = $this->fresh()->getJson($this->url("/cohorts/{$this->cohort->id}/progress"), $this->bearer($this->admin))->assertOk();
        $rows = collect($board->json('data.learners'))->keyBy('name');
        $this->assertSame(100, $rows['Sipho Ndlovu']['attendance']);
        $this->assertSame(0, $rows['Thandi Ndlovu']['attendance']);
        $this->assertTrue($rows['Thandi Ndlovu']['attendance_risk']);
        $board->assertJsonPath('data.summary.attendance_risk', 1);
        $this->fresh()->getJson($this->url("/learners/{$thandi[1]->learner_id}"), $this->bearer($this->admin))->assertOk()
            ->assertJsonPath('data.attendance.0.rate', 0)->assertJsonPath('data.attendance.0.at_risk', true)->assertJsonPath('data.attendance.0.cohort', 'TS March');
    }

    public function test_a_selfie_is_on_by_default_and_the_provider_can_switch_it_off_and_set_retention(): void
    {
        app(TenantContext::class)->runAs($this->ubuntu, fn () => $this->ubuntu->forceFill(['settings' => []])->save());
        $this->fresh()->getJson($this->url('/academy/attendance'), $this->bearer($this->admin))->assertOk()->assertExactJson(['data' => ['selfie' => true, 'selfie_days' => 90, 'weekly_digest' => true]]);
        $id = (string) $this->open()->json('data.id');
        $this->fresh()->getJson($this->url("/learn/enrolments/{$this->sipho[1]->id}/attendance"), $this->bearer($this->sipho[0]))->assertJsonPath('data.selfie_required', true);
        $this->checkIn($this->sipho, ['code' => $this->code($id)])->assertUnprocessable()->assertJsonPath('errors.selfie.0', 'selfie_required');
        $this->checkIn($this->sipho, ['code' => $this->code($id), 'consent' => '1'], UploadedFile::fake()->image('me.jpg', 200, 200)->size(40))->assertOk();

        $this->fresh()->patchJson($this->url('/academy/attendance'), ['selfie' => false, 'selfie_days' => 30], $this->bearer($this->facilitator))->assertForbidden();
        $this->fresh()->patchJson($this->url('/academy/attendance'), ['selfie_days' => 3], $this->bearer($this->admin))->assertUnprocessable();
        $this->fresh()->patchJson($this->url('/academy/attendance'), ['selfie' => false, 'selfie_days' => 30], $this->bearer($this->admin))->assertOk()->assertExactJson(['data' => ['selfie' => false, 'selfie_days' => 30, 'weekly_digest' => true]]);
        $this->assertAudited('attendance.settings_changed');
        $thandi = $this->enrolled('Thandi');
        $this->checkIn($thandi, ['code' => $this->code($id)])->assertOk();
    }

    public function test_a_facilitator_can_switch_the_selfie_off_for_one_register_only(): void
    {
        app(TenantContext::class)->runAs($this->ubuntu, fn () => $this->ubuntu->forceFill(['settings' => []])->save());
        $id = (string) $this->open(['selfie' => false])->assertJsonPath('data.selfie', false)->json('data.id');
        $this->fresh()->getJson($this->url("/learn/enrolments/{$this->sipho[1]->id}/attendance"), $this->bearer($this->sipho[0]))->assertJsonPath('data.selfie_required', false);
        $this->checkIn($this->sipho, ['code' => $this->code($id)])->assertOk(); // no selfie needed for this register
        // The provider's setting is unchanged for the next register.
        $this->fresh()->getJson($this->url('/academy/attendance'), $this->bearer($this->admin))->assertJsonPath('data.selfie', true);
    }

    /**
     * 5c-4: a phone key like the browser makes (P-256), with a signer that answers like Web Crypto (raw r‖s).
     *
     * @return array{0: string, 1: \Closure(string): string}
     */
    private function phoneKey(): array
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        $this->assertNotFalse($key);
        $pem = (string) openssl_pkey_get_details($key)['key'];
        $spki = str_replace(['-----BEGIN PUBLIC KEY-----', '-----END PUBLIC KEY-----', "\n"], '', $pem);

        return [$spki, static function (string $message) use ($key): string {
            openssl_sign($message, $der, $key, OPENSSL_ALGO_SHA256);

            return rtrim(strtr(base64_encode(PhoneKey::raw((string) $der)), '+/', '-_'), '=');
        }];
    }

    /**
     * Register a phone for a learner and have the facilitator approve it.
     *
     * @param  array{0: string, 1: Enrolment}  $who
     * @return array{0: string, 1: \Closure(string): string, 2: string}
     */
    private function phone(array $who, bool $approve = true, ?string $browser = null): array
    {
        [$spki, $sign] = $this->phoneKey();
        $browser ??= (string) Str::uuid();
        $device = (string) $this->fresh()->postJson($this->url('/learn/attendance/phone'), ['public_key' => $spki, 'browser_id' => $browser, 'latitude' => -26.2485, 'longitude' => 27.8540, 'accuracy' => 12], $this->bearer($who[0]))
            ->assertCreated()->assertJsonPath('data.status', 'pending')->json('data.id');
        if ($approve) {
            $this->fresh()->postJson($this->url("/attendance-devices/{$device}/decide"), ['approve' => true], $this->bearer($this->facilitator))->assertOk()->assertJsonPath('data.status', 'active');
        }

        return [$device, $sign, $browser];
    }

    /**
     * The phone at the door: get a challenge, sign it, send the action. No sign-in.
     *
     * @param  array{0: string, 1: \Closure(string): string, 2: string}  $phone
     */
    private function door(string $session, array $phone, string $action, array $body = []): TestResponse
    {
        $nonce = (string) $this->fresh()->postJson($this->url("/attend/{$session}/challenge"), ['device_id' => $phone[0]])->assertOk()->json('data.nonce');
        $code = $action === 'in' ? (string) ($body['code'] ?? $this->code($session)) : '';

        return $this->fresh()->postJson($this->url("/attend/{$session}"), $body + [
            'device_id' => $phone[0], 'nonce' => $nonce, 'action' => $action, 'code' => $code, 'browser_id' => $phone[2],
            'signature' => ($phone[1])(PhoneKey::message($session, $nonce, $action, $code)), 'latitude' => -26.2486, 'longitude' => 27.8541, 'accuracy' => 15,
        ]);
    }

    public function test_5c4_a_registered_phone_checks_in_without_signing_in_by_signing_the_code_on_screen(): void
    {
        $id = (string) $this->open(['latitude' => -26.2485, 'longitude' => 27.8541, 'accuracy' => 10])->assertCreated()->json('data.id');
        $this->fresh()->getJson($this->url("/attendance-sessions/{$id}"), $this->bearer($this->facilitator))->assertJsonPath('data.opener_located', true)->assertJsonPath('data.opener_distance_m', 10);

        // Not registered yet: the door says so; a waiting phone is "pending" until the facilitator approves it.
        $phone = $this->phone($this->sipho, approve: false);
        $this->fresh()->postJson($this->url("/attend/{$id}/challenge"), ['device_id' => $phone[0]])->assertUnprocessable()->assertJsonPath('errors.device.0', 'pending');
        $this->fresh()->getJson($this->url("/attendance-sessions/{$id}"), $this->bearer($this->facilitator))->assertJsonPath('data.phone_requests', 1)->assertJsonPath('data.rows.0.phone', 'pending');
        $this->fresh()->postJson($this->url("/attendance-devices/{$phone[0]}/decide"), ['approve' => true], $this->bearer($this->sipho[0]))->assertForbidden();
        Notification::fake();
        $this->fresh()->postJson($this->url("/attendance-devices/{$phone[0]}/decide"), ['approve' => true], $this->bearer($this->facilitator))->assertOk();
        $this->assertAudited('attendance.phone_approved');
        // OB-14: the learner is told by SMS or WhatsApp and by email that the phone is approved.
        Notification::assertSentOnDemand(CheckInPhoneApproved::class, fn (CheckInPhoneApproved $n) => $n->firstName === 'Sipho' && str_ends_with($n->url, '/learn/check-in'));
        $this->assertAudited('attendance.phone_approved_notice');
        $sent = app(TenantContext::class)->runAs(null, fn () => AuditLog::query()->where('action', 'attendance.phone_approved_notice')->latest('created_at')->firstOrFail()->meta, platform: true);
        app(TenantContext::class)->clear();
        $this->assertContains('email', (array) ($sent['sent'] ?? []));
        $this->assertContains('bell', (array) ($sent['sent'] ?? [])); // OB-17: also in the learner's inbox
        $this->assertCount(3, (array) ($sent['sent'] ?? []));

        // A wrong code or a forged signature fails; the real phone with the code on screen checks in.
        $this->door($id, $phone, 'in', ['code' => '000000'])->assertUnprocessable()->assertJsonValidationErrors('code');
        [, $otherSign] = $this->phoneKey();
        $this->door($id, [$phone[0], $otherSign, $phone[2]], 'in')->assertUnprocessable()->assertJsonValidationErrors('signature');
        $this->door($id, $phone, 'in')->assertOk()->assertJsonPath('data.status', 'present')->assertJsonPath('data.first_name', 'Sipho');
        // A challenge is used once.
        $nonce = (string) $this->fresh()->postJson($this->url("/attend/{$id}/challenge"), ['device_id' => $phone[0]])->assertJsonPath('data.checked_in', true)->json('data.nonce');
        $msg = PhoneKey::message($id, $nonce, 'out', '');
        $this->fresh()->postJson($this->url("/attend/{$id}"), ['device_id' => $phone[0], 'nonce' => $nonce, 'action' => 'out', 'signature' => ($phone[1])($msg)])->assertOk();
        $this->fresh()->postJson($this->url("/attend/{$id}"), ['device_id' => $phone[0], 'nonce' => $nonce, 'action' => 'out', 'signature' => ($phone[1])($msg)])->assertUnprocessable()->assertJsonValidationErrors('nonce');

        $row = $this->fresh()->getJson($this->url("/attendance-sessions/{$id}"), $this->bearer($this->facilitator))->assertOk()
            ->assertJsonPath('data.rows.0.method', 'phone')->assertJsonPath('data.rows.0.phone', 'active')->assertJsonPath('data.counts.present', 1)->json('data.rows.0');
        $this->assertNotNull($row['checked_out_at']);
        $this->assertContains('left_early', $row['flags']); // checked out at 08:55, class ends 12:00
        $mark = app(TenantContext::class)->runAs($this->ubuntu, fn () => AttendanceMark::query()->where('session_id', $id)->firstOrFail());
        $this->assertSame('phone_key', $mark->evidence['method']);
        $this->assertSame(15, $mark->evidence['accuracy_m']);
    }

    public function test_5c4_the_100_m_rule_one_phone_per_learner_and_the_signed_in_fallback_is_flagged(): void
    {
        $id = (string) $this->open()->json('data.id');
        $phone = $this->phone($this->sipho);
        // 1.1 km away (±30 m): refused, with the distance; no location at all: refused.
        $this->door($id, $phone, 'in', ['latitude' => -26.2385, 'longitude' => 27.8540, 'accuracy' => 30])->assertUnprocessable()->assertJsonPath('errors.location.0', 'too_far:1112');
        $this->door($id, $phone, 'in', ['latitude' => null, 'longitude' => null])->assertUnprocessable()->assertJsonPath('errors.location.0', 'location_needed');
        // 180 m away but the phone says ±150 m: allowed (it may be inside).
        $this->door($id, $phone, 'in', ['latitude' => -26.2469, 'longitude' => 27.8540, 'accuracy' => 400])->assertOk();

        // The same phone cannot be registered for a second learner.
        $thandi = $this->enrolled('Thandi');
        [$spki] = $this->phoneKey();
        $this->fresh()->postJson($this->url('/learn/attendance/phone'), ['public_key' => $spki, 'browser_id' => $phone[2]], $this->bearer($thandi[0]))->assertUnprocessable()->assertJsonValidationErrors('browser_id');
        $this->fresh()->postJson($this->url('/learn/attendance/phone'), ['public_key' => 'bm90IGEga2V5', 'browser_id' => (string) Str::uuid()], $this->bearer($thandi[0]))->assertUnprocessable()->assertJsonValidationErrors('public_key');

        // Thandi checks in by signing in instead: allowed, flagged for the facilitator.
        $this->checkIn($thandi, ['code' => $this->code($id), 'latitude' => -26.2485, 'longitude' => 27.8540])->assertOk()->assertJsonPath('data.flags', ['not_registered']);

        // OB-17 (Varad #3): a waiting phone that is already another learner's approved phone cannot be approved by staff either.
        $clash = app(TenantContext::class)->runAs($this->ubuntu, fn () => AttendanceDevice::query()->create(['learner_id' => $thandi[1]->learner_id, 'public_key' => 'x', 'browser_id' => $phone[2], 'label' => 'Chrome on Windows', 'status' => AttendanceDevice::PENDING])->id);
        app(TenantContext::class)->clear();
        $list = $this->fresh()->getJson($this->url("/cohorts/{$this->cohort->id}/phones"), $this->bearer($this->facilitator))->assertOk()->json('data');
        $this->assertSame('Sipho Ndlovu', collect($list)->firstWhere('pending.id', $clash)['pending_same_as'] ?? null);
        $this->fresh()->postJson($this->url("/attendance-devices/{$clash}/decide"), ['approve' => true], $this->bearer($this->facilitator))
            ->assertUnprocessable()->assertJsonPath('errors.device.0', "This phone is already Sipho Ndlovu's check-in phone. Remove it from Sipho Ndlovu first, or ask this learner to register their own phone.");
        $this->fresh()->postJson($this->url("/attendance-devices/{$clash}/decide"), ['approve' => false, 'note' => 'Same phone as Sipho'], $this->bearer($this->facilitator))->assertOk();

        // OB-17 (Varad #8): the right code of another class says so.
        $other = $this->enrolled('Zanele');
        app(TenantContext::class)->runAs($this->ubuntu, fn () => Enrolment::query()->whereKey($other[1]->id)->update(['cohort_id' => Cohort::query()->create(['programme_id' => $this->cohort->programme_id, 'programme_version_id' => $this->cohort->programme_version_id, 'centre_id' => $this->cohort->centre_id, 'name' => 'Evening class', 'starts_on' => '2027-03-01', 'join_code' => strtoupper(Str::random(8))])->id]));
        app(TenantContext::class)->clear();
        $this->checkIn($other, ['code' => $this->code($id), 'latitude' => -26.2485, 'longitude' => 27.8540])->assertUnprocessable()
            ->assertJsonPath('errors.code.0', 'That code is for another class ('.$this->cohort->name.'). Check in at your own class: Evening class.');

        // A new phone replaces the old one only once approved; the old key then stops working.
        $new = $this->phone($this->sipho, approve: false);
        $this->fresh()->getJson($this->url('/learn/attendance/phone'), $this->bearer($this->sipho[0]))->assertJsonPath('data.active.id', $phone[0])->assertJsonPath('data.pending.id', $new[0]);
        $this->fresh()->getJson($this->url("/cohorts/{$this->cohort->id}/phones"), $this->bearer($this->facilitator))->assertOk()->assertJsonPath('data.0.pending.id', $new[0]);
        $this->fresh()->postJson($this->url("/attendance-devices/{$new[0]}/decide"), ['approve' => true], $this->bearer($this->facilitator))->assertOk();
        $this->fresh()->postJson($this->url("/attend/{$id}/challenge"), ['device_id' => $phone[0]])->assertUnprocessable()->assertJsonPath('errors.device.0', 'not_registered');
        // Removing needs a note.
        $this->fresh()->postJson($this->url("/attendance-devices/{$new[0]}/decide"), ['approve' => false], $this->bearer($this->facilitator))->assertUnprocessable()->assertJsonValidationErrors('note');
        $this->fresh()->postJson($this->url("/attendance-devices/{$new[0]}/decide"), ['approve' => false, 'note' => 'Lost phone'], $this->bearer($this->facilitator))->assertOk()->assertJsonPath('data.status', 'revoked');
        $this->assertAudited('attendance.phone_removed');
    }

    public function test_5c4_still_here_checks_and_the_headcount_show_who_left_and_extra_check_ins(): void
    {
        $id = (string) $this->open()->json('data.id');
        $thandi = $this->enrolled('Thandi');
        $a = $this->phone($this->sipho);
        $b = $this->phone($thandi);
        $this->door($id, $a, 'in')->assertOk();
        $this->door($id, $b, 'in')->assertOk();
        // No check open yet.
        $this->door($id, $a, 'here')->assertUnprocessable()->assertJsonValidationErrors('action');

        Carbon::setTestNow('2027-03-10 08:00:00');
        $this->fresh()->postJson($this->url("/attendance-sessions/{$id}/ping"), [], $this->bearer($this->facilitator))->assertOk()->assertJsonPath('data.ping.answered', 0);
        $this->fresh()->postJson($this->url("/attendance-sessions/{$id}/ping"), [], $this->bearer($this->facilitator))->assertUnprocessable();
        $this->fresh()->postJson($this->url("/attend/{$id}/challenge"), ['device_id' => $a[0]])->assertJsonPath('data.answered', false)->assertJsonPath('data.ping.until', '2027-03-10T08:03:00+00:00');
        $this->door($id, $a, 'here')->assertOk();
        // Thandi went home: her "still here" from 1 km away is refused.
        $this->door($id, $b, 'here', ['latitude' => -26.2385, 'longitude' => 27.8540, 'accuracy' => 20])->assertUnprocessable()->assertJsonValidationErrors('location');

        Carbon::setTestNow('2027-03-10 08:05:00');
        $this->fresh()->postJson($this->url("/attendance-sessions/{$id}/headcount"), ['count' => 1], $this->bearer($this->facilitator))->assertOk()->assertJsonPath('data.over_headcount', true);
        $r = $this->fresh()->getJson($this->url("/attendance-sessions/{$id}"), $this->bearer($this->facilitator))->assertOk()->assertJsonPath('data.pings', 1)->assertJsonPath('data.headcount', 1);
        $rows = collect($r->json('data.rows'))->keyBy('name');
        $this->assertSame(0, $rows['Sipho Ndlovu']['missed']);
        $this->assertSame(1, $rows['Thandi Ndlovu']['missed']);
        $this->assertContains('missed_check', $rows['Thandi Ndlovu']['flags']);
        $this->assertAudited('attendance.still_here');
        $this->assertAudited('attendance.headcount');
    }

    /** Varad, 25 Dec 2026: a learner who checked in by signing in is asked "I'm still here" too, and flagged if they miss it. */
    public function test_still_here_reaches_learners_who_checked_in_by_signing_in(): void
    {
        $id = (string) $this->open()->json('data.id');
        $thandi = $this->enrolled('Thandi');
        $this->checkIn($this->sipho, ['code' => $this->code($id), 'latitude' => -26.2485, 'longitude' => 27.8540])->assertOk();
        $this->checkIn($thandi, ['code' => $this->code($id), 'latitude' => -26.2485, 'longitude' => 27.8540])->assertOk();
        $this->fresh()->getJson($this->url('/learn/attendance/still-here'), $this->bearer($this->sipho[0]))->assertOk()->assertJsonPath('data.0.session_id', $id)->assertJsonPath('data.0.ping', null);

        Carbon::setTestNow('2027-03-10 08:00:00');
        $this->fresh()->postJson($this->url("/attendance-sessions/{$id}/ping"), [], $this->bearer($this->facilitator))->assertOk();
        $this->fresh()->getJson($this->url('/learn/attendance/still-here'), $this->bearer($this->sipho[0]))->assertJsonPath('data.0.answered', false)->assertJsonPath('data.0.ping.until', '2027-03-10T08:03:00+00:00');
        $here = ['latitude' => -26.2485, 'longitude' => 27.8540, 'accuracy' => 15];
        $this->fresh()->postJson($this->url("/learn/attendance-sessions/{$id}/still-here"), $here, $this->bearer($this->sipho[0]))->assertOk()->assertJsonPath('data.0.answered', true);
        // From home it is refused; without location it is refused at the centre.
        $this->fresh()->postJson($this->url("/learn/attendance-sessions/{$id}/still-here"), ['latitude' => -26.2385, 'longitude' => 27.8540, 'accuracy' => 20], $this->bearer($thandi[0]))->assertUnprocessable()->assertJsonValidationErrors('location');
        $this->fresh()->postJson($this->url("/learn/attendance-sessions/{$id}/still-here"), [], $this->bearer($thandi[0]))->assertUnprocessable()->assertJsonValidationErrors('location');

        Carbon::setTestNow('2027-03-10 08:05:00');
        $rows = collect($this->fresh()->getJson($this->url("/attendance-sessions/{$id}"), $this->bearer($this->facilitator))->json('data.rows'))->keyBy('name');
        $this->assertSame([0, 1], [$rows['Sipho Ndlovu']['missed'], $rows['Thandi Ndlovu']['missed']]);
        $this->assertContains('missed_check', $rows['Thandi Ndlovu']['flags']);
    }

    /** PE-1a (approved by Srini, 25 Dec 2026): practical evidence from the live class, with photo, place and time. */
    /** PUSH-1: the check reaches learners who closed the page; a text follows if the academy wants; the register shows how. */
    public function test_push1_still_here_notifies_closed_pages_texts_those_who_do_not_answer_and_shows_how_each_was_reached(): void
    {
        $push = new FakePush(['https://fcm.googleapis.com/fcm/send/gone']);
        $this->app->instance(PushSender::class, $push);
        config(['identity.messaging.sms.api_key' => 'test-key', 'identity.messaging.driver_override' => null]);
        Http::fake(['platform.clickatell.com/*' => Http::response(['messages' => []], 202)]);
        $id = (string) $this->open(['latitude' => -26.2485, 'longitude' => 27.8541, 'accuracy' => 10])->json('data.id');
        $keys = ['p256dh' => 'BNcRdreALRFXTkOOUHK1EtK2wtaz5Ry4YfYCA_0QTpQtUbVlUls0VJXg7A8u-Ts1XbjhazAkj7I99e8QcYP7DkM', 'auth' => 'tBHItJI5svbpez7KI4CCXg'];

        // Sipho checked in signed in, and turns notifications on.
        $this->checkIn($this->sipho, ['code' => $this->code($id), 'latitude' => -26.2485, 'longitude' => 27.8540])->assertOk();
        $this->fresh()->postJson($this->url('/learn/push'), ['on' => true, 'endpoint' => 'https://fcm.googleapis.com/fcm/send/sipho', 'keys' => $keys], $this->bearer($this->sipho[0]))->assertOk()->assertJsonPath('data.on', true);
        // Only the browsers' own push services: anything else is refused (no request forgery).
        $this->fresh()->postJson($this->url('/learn/push'), ['on' => true, 'endpoint' => 'https://169.254.169.254/latest', 'keys' => $keys], $this->bearer($this->sipho[0]))->assertUnprocessable()->assertJsonValidationErrors('endpoint');

        // Thandi checked in with her registered phone and turns them on from the check-in page (signed by the phone).
        $thandi = $this->enrolled('Thandi');
        $phone = $this->phone($thandi);
        $this->door($id, $phone, 'in')->assertOk();
        $nonce = (string) $this->fresh()->postJson($this->url("/attend/{$id}/challenge"), ['device_id' => $phone[0]])->json('data.nonce');
        $this->fresh()->postJson($this->url("/attend/{$id}/push"), ['device_id' => $phone[0], 'nonce' => $nonce, 'on' => true, 'endpoint' => 'https://web.push.apple.com/thandi', 'keys' => $keys,
            'signature' => ($phone[1])(PhoneKey::message($id, $nonce, 'push'))])->assertOk()->assertJsonPath('data.on', true);
        // A forged request (not signed by her phone) is refused.
        $nonce = (string) $this->fresh()->postJson($this->url("/attend/{$id}/challenge"), ['device_id' => $phone[0]])->json('data.nonce');
        [, $other] = $this->phoneKey();
        $this->fresh()->postJson($this->url("/attend/{$id}/push"), ['device_id' => $phone[0], 'nonce' => $nonce, 'on' => true, 'endpoint' => 'https://fcm.googleapis.com/fcm/send/attacker', 'keys' => $keys,
            'signature' => $other(PhoneKey::message($id, $nonce, 'push'))])->assertUnprocessable()->assertJsonValidationErrors('signature');

        // Lerato checked in, has no notifications on, and has a phone number; a stale browser of hers has ended.
        $lerato = $this->enrolled('Lerato');
        $this->checkIn($lerato, ['code' => $this->code($id), 'latitude' => -26.2485, 'longitude' => 27.8540])->assertOk();
        app(TenantContext::class)->runAs($this->ubuntu, function () use ($lerato): void {
            $lerato[1]->learner->forceFill(['phone' => '+27820000001'])->save();
            PushSubscription::query()->create(['learner_id' => $lerato[1]->learner_id, 'endpoint' => 'https://fcm.googleapis.com/fcm/send/gone', 'endpoint_hash' => hash('sha256', 'https://fcm.googleapis.com/fcm/send/gone'), 'p256dh' => 'x', 'auth' => 'y']);
        });

        // Texts are the academy's choice (off by default); the facilitator cannot turn them on, the admin can.
        $this->fresh()->putJson($this->url('/attendance/still-here-fallback'), ['on' => true], $this->bearer($this->facilitator))->assertForbidden();
        $this->fresh()->putJson($this->url('/attendance/still-here-fallback'), ['on' => true], $this->bearer($this->admin))->assertOk()->assertJsonPath('data.on', true);

        Carbon::setTestNow('2027-03-10 08:00:00');
        Queue::fake();
        $this->fresh()->postJson($this->url("/attendance-sessions/{$id}/ping"), [], $this->bearer($this->facilitator))->assertOk();
        [$notify, $fallback] = Queue::pushed(StillHereNotify::class)->sortBy(fn (StillHereNotify $j) => $j->fallback)->values()->all();
        $this->assertSame(StillHereNotices::FALLBACK_SECONDS, (int) now()->diffInSeconds($fallback->delay, true));
        app()->call([$notify, 'handle']);
        // Sipho and Thandi answer within the minute; Lerato does not, so only she gets the text.
        $this->fresh()->postJson($this->url("/learn/attendance-sessions/{$id}/still-here"), ['latitude' => -26.2485, 'longitude' => 27.8540, 'accuracy' => 15], $this->bearer($this->sipho[0]))->assertOk();
        $this->door($id, $phone, 'here')->assertOk();
        app()->call([$fallback, 'handle']);

        $this->assertEqualsCanonicalizing(['https://fcm.googleapis.com/fcm/send/sipho', 'https://web.push.apple.com/thandi'], array_column($push->sent, 'endpoint'));
        $this->assertSame('Your facilitator asks: are you still here? Tap to answer.', $push->sent[0]['payload']['body']);
        $this->assertStringNotContainsString('Sipho', (string) json_encode($push->sent)); // no personal details on a lock screen
        $urls = collect($push->sent)->pluck('payload.url', 'endpoint');
        $this->assertStringEndsWith("/attend?s={$id}", (string) $urls['https://web.push.apple.com/thandi']);
        $this->assertStringEndsWith('/learn', (string) $urls['https://fcm.googleapis.com/fcm/send/sipho']);
        $this->assertCount(1, Http::recorded(fn ($r) => str_contains((string) json_encode($r->data()), 'are you still here'))); // only Lerato
        Http::assertSent(fn ($r) => str_contains($r->url(), 'clickatell') && str_contains((string) json_encode($r->data()), 'are you still here') && str_contains((string) json_encode($r->data()), '27820000001'));
        app(TenantContext::class)->runAs($this->ubuntu, fn () => $this->assertFalse(PushSubscription::query()->where('endpoint_hash', hash('sha256', 'https://fcm.googleapis.com/fcm/send/gone'))->exists()));

        $register = $this->fresh()->getJson($this->url("/attendance-sessions/{$id}"), $this->bearer($this->facilitator))->assertOk()->json('data');
        $rows = collect($register['rows'])->keyBy('name');
        $this->assertTrue($register['still_here_fallback']);
        $this->assertSame([['push'], ['push'], ['sms']], [$rows['Sipho Ndlovu']['reached'], $rows['Thandi Ndlovu']['reached'], $rows['Lerato Ndlovu']['reached']]);
        $this->assertSame([true, true, false], [$rows['Sipho Ndlovu']['notifications'], $rows['Thandi Ndlovu']['notifications'], $rows['Lerato Ndlovu']['notifications']]);

        // Turning off deletes the subscription.
        $this->fresh()->postJson($this->url('/learn/push'), ['on' => false, 'endpoint' => 'https://fcm.googleapis.com/fcm/send/sipho'], $this->bearer($this->sipho[0]))->assertOk()->assertJsonPath('data.on', false);
    }

    public function test_pe1a_the_facilitator_records_real_work_of_present_learners_with_photos_and_where_and_when(): void
    {
        $task = AssessmentTask::query()->create(['programme_version_id' => $this->version->id, 'code' => 'PM-01-OBS', 'title' => 'Set up a workstation', 'component' => 'practical',
            'kind' => 'observation', 'position' => 90, 'required' => true, 'status' => 'published', 'settings' => ['items' => ['Connects the cables safely', 'Logs in and checks the network']]]);
        $id = (string) $this->open()->json('data.id');
        $base = "/attendance-sessions/{$id}/practical";
        $at = ['latitude' => -26.2486, 'longitude' => 27.8541, 'accuracy' => 15];
        $thandi = $this->enrolled('Thandi');
        // Sipho checks in; Thandi is not here.
        $this->checkIn($this->sipho, ['code' => $this->code($id), 'latitude' => -26.2485, 'longitude' => 27.8540])->assertOk();

        $board = $this->fresh()->getJson($this->url($base), $this->bearer($this->facilitator))->assertOk();
        $this->assertSame('PM-01-OBS', collect($board->json('data.tasks'))->firstWhere('id', $task->id)['code'] ?? null);
        $this->fresh()->putJson($this->url("{$base}/task"), ['task_id' => $task->id], $this->bearer($this->facilitator))->assertOk()->assertJsonPath('data.task_id', $task->id);

        // A photo taken now, at the centre.
        $jpeg = UploadedFile::fake()->image('work.jpg', 800, 600)->size(80);
        $photo = (string) $this->fresh()->post($this->url("{$base}/photos"), ['photo' => $jpeg, 'taken_at' => now()->toIso8601String()] + $at, $this->bearer($this->facilitator))
            ->assertCreated()->assertJsonPath('data.flags', [])->json('data.id');

        // "Done" needs a photo; absent learners cannot be marked; notes need words.
        $this->fresh()->postJson($this->url("{$base}/records"), ['enrolment_ids' => [$this->sipho[1]->id], 'status' => 'done'] + $at, $this->bearer($this->facilitator))->assertUnprocessable()->assertJsonValidationErrors('photo_ids');
        $this->fresh()->postJson($this->url("{$base}/records"), ['enrolment_ids' => [$thandi[1]->id], 'status' => 'done', 'photo_ids' => [$photo]] + $at, $this->bearer($this->facilitator))->assertUnprocessable()->assertJsonValidationErrors('enrolment_ids');
        $this->fresh()->postJson($this->url("{$base}/records"), ['enrolment_ids' => [$this->sipho[1]->id], 'status' => 'not_yet'] + $at, $this->bearer($this->facilitator))->assertUnprocessable()->assertJsonValidationErrors('note');

        $client = (string) Str::uuid();
        $done = fn () => $this->fresh()->postJson($this->url("{$base}/records"), ['enrolment_ids' => [$this->sipho[1]->id], 'status' => 'done', 'photo_ids' => [$photo], 'checklist' => [true, true], 'client_id' => $client] + $at, $this->bearer($this->facilitator));
        $row = collect($done()->assertCreated()->json('data.learners'))->firstWhere('enrolment_id', $this->sipho[1]->id);
        $this->assertSame('checked_in', $row['present']);
        $this->assertSame(['done', [], [$photo], 1, [true, true]], [$row['records'][0]['status'], $row['records'][0]['flags'], $row['records'][0]['photo_ids'], $row['records'][0]['try'], $row['records'][0]['checklist']]);
        $this->assertStringContainsString('Location -26.2486', $row['records'][0]['where']);
        $this->assertStringContainsString('IP', $row['records'][0]['where']);
        $done()->assertCreated(); // sent twice from the offline queue: still one record
        $this->assertSame(1, app(TenantContext::class)->runAs($this->ubuntu, fn () => PracticalRecord::query()->count()));
        app(TenantContext::class)->clear();
        $this->assertAudited('practical.recorded');

        // A record made far from the centre with an old photo is flagged, not refused; marked present by hand is flagged too.
        $this->fresh()->postJson($this->url("/attendance-sessions/{$id}/marks"), ['enrolment_id' => $thandi[1]->id, 'status' => 'present', 'reason' => 'Phone flat'], $this->bearer($this->facilitator))->assertOk();
        $old = (string) $this->fresh()->post($this->url("{$base}/photos"), ['photo' => UploadedFile::fake()->image('old.jpg', 640, 480)->size(60), 'taken_at' => now()->subDays(3)->toIso8601String(), 'latitude' => -26.30, 'longitude' => 27.90, 'accuracy' => 10], $this->bearer($this->facilitator))
            ->assertCreated()->json('data.id');
        $far = collect($this->fresh()->postJson($this->url("{$base}/records"), ['enrolment_ids' => [$thandi[1]->id], 'status' => 'done_with_help', 'note' => 'I held the cable', 'photo_ids' => [$old], 'latitude' => -26.30, 'longitude' => 27.90, 'accuracy' => 10], $this->bearer($this->facilitator))
            ->assertCreated()->json('data.learners'))->firstWhere('enrolment_id', $thandi[1]->id)['records'][0];
        $this->assertEqualsCanonicalizing(['outside_centre', 'marked_by_hand', 'old_photo'], $far['flags']);

        // Withdraw a mistake: kept with its reason. The photo is only for staff of this class.
        $this->fresh()->postJson($this->url("/practical-records/{$far['id']}/withdraw"), ['reason' => 'Wrong learner'], $this->bearer($this->facilitator))->assertOk();
        $this->assertSame(['withdrawn', 'Wrong learner'], app(TenantContext::class)->runAs($this->ubuntu, fn () => [PracticalRecord::query()->findOrFail($far['id'])->status, PracticalRecord::query()->findOrFail($far['id'])->withdrawn_reason]));
        app(TenantContext::class)->clear();
        $this->fresh()->get($this->url("/practical-photos/{$photo}"), $this->bearer($this->facilitator))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->fresh()->get($this->url("/practical-photos/{$photo}"), $this->bearer($this->sipho[0]))->assertForbidden();

        // After the class plus 2 hours, nothing more can be recorded.
        Carbon::setTestNow('2027-03-10 12:30:00');
        $this->fresh()->postJson($this->url("{$base}/records"), ['enrolment_ids' => [$this->sipho[1]->id], 'status' => 'note', 'note' => 'Good teamwork'] + $at, $this->bearer($this->facilitator))->assertUnprocessable()->assertJsonValidationErrors('session');
    }

    /** PE-1b: the learner sees the record with notes and photos, replies or says "That's not right"; staff answer. */
    public function test_pe1b_the_learner_sees_practical_work_and_replies_and_staff_answer(): void
    {
        $task = AssessmentTask::query()->create(['programme_version_id' => $this->version->id, 'code' => 'PM-01-OBS', 'title' => 'Set up a workstation', 'component' => 'practical',
            'kind' => 'observation', 'position' => 90, 'required' => true, 'status' => 'published', 'settings' => ['items' => []]]);
        $id = (string) $this->open()->json('data.id');
        $base = "/attendance-sessions/{$id}/practical";
        $at = ['latitude' => -26.2486, 'longitude' => 27.8541, 'accuracy' => 15];
        $this->checkIn($this->sipho, ['code' => $this->code($id), 'latitude' => -26.2485, 'longitude' => 27.8540])->assertOk();
        $this->fresh()->putJson($this->url("{$base}/task"), ['task_id' => $task->id], $this->bearer($this->facilitator))->assertOk();
        $photo = (string) $this->fresh()->post($this->url("{$base}/photos"), ['photo' => UploadedFile::fake()->image('w.jpg', 640, 480)->size(50), 'taken_at' => now()->toIso8601String()] + $at, $this->bearer($this->facilitator))->json('data.id');
        $this->fresh()->postJson($this->url("{$base}/records"), ['enrolment_ids' => [$this->sipho[1]->id], 'status' => 'not_yet', 'note' => 'Cables loose'] + $at, $this->bearer($this->facilitator))->assertCreated();
        $this->fresh()->postJson($this->url("{$base}/records"), ['enrolment_ids' => [$this->sipho[1]->id], 'status' => 'done', 'photo_ids' => [$photo]] + $at, $this->bearer($this->facilitator))->assertCreated();

        // One bell message for the class, not one per record.
        $this->assertSame(1, app(TenantContext::class)->runAs($this->ubuntu, fn () => LearnerMessage::query()->where('enrolment_id', $this->sipho[1]->id)->where('body', 'like', '%practical work in class%')->count()));
        app(TenantContext::class)->clear();

        $log = $this->fresh()->getJson($this->url('/learn/practical'), $this->bearer($this->sipho[0]))->assertOk();
        $this->assertSame(['done', 'not_yet'], array_column($log->json('data'), 'status'));
        $this->assertSame(['code' => 'PM-01-OBS', 'title' => 'Set up a workstation'], $log->json('data.0.task'));
        $this->assertSame([$photo], $log->json('data.0.photo_ids'));
        $this->fresh()->get($this->url("/learn/practical-photos/{$photo}"), $this->bearer($this->sipho[0]))->assertOk();
        $record = (string) $log->json('data.0.id');

        // "That's not right" needs words; it flags the record for the assessor and the facilitator's bell.
        $this->fresh()->postJson($this->url("/learn/practical-records/{$record}/replies"), ['body' => 'no', 'not_right' => true], $this->bearer($this->sipho[0]))->assertUnprocessable()->assertJsonValidationErrors('body');
        $this->fresh()->post($this->url("/learn/practical-records/{$record}/replies"), ['body' => 'I did it alone, no help', 'not_right' => '1', 'photo' => UploadedFile::fake()->image('mine.jpg', 400, 300)->size(30)] + $at, $this->bearer($this->sipho[0]))
            ->assertCreated()->assertJsonPath('data.not_right', true)->assertJsonPath('data.photo', true);
        $this->assertContains('not_right', app(TenantContext::class)->runAs($this->ubuntu, fn () => PracticalRecord::query()->findOrFail($record)->flags));
        app(TenantContext::class)->clear();
        $this->assertAudited('practical.disputed');
        $alerts = $this->fresh()->getJson($this->url('/staff/alerts'), $this->bearer($this->facilitator))->assertOk()->json('data.items');
        $this->assertSame(['kind' => 'practical_replies', 'count' => 1, 'to' => "/teach/attendance/{$id}/practical"], array_intersect_key(collect($alerts)->firstWhere('kind', 'practical_replies') ?? [], array_flip(['kind', 'count', 'to'])));

        // Staff answer in the thread: the learner gets a bell message, and the alert clears.
        $board = $this->fresh()->postJson($this->url("/practical-records/{$record}/replies"), ['body' => 'Thanks, I will check with the assessor'] + $at, $this->bearer($this->facilitator))->assertCreated();
        $thread = collect($board->json('data.learners'))->firstWhere('enrolment_id', $this->sipho[1]->id)['records'][1]['replies'];
        $this->assertSame(['learner', 'staff'], array_column($thread, 'author'));
        $this->assertNull(collect($this->fresh()->getJson($this->url('/staff/alerts'), $this->bearer($this->facilitator))->json('data.items'))->firstWhere('kind', 'practical_replies'));
        $this->assertSame(1, app(TenantContext::class)->runAs($this->ubuntu, fn () => LearnerMessage::query()->where('enrolment_id', $this->sipho[1]->id)->where('body', 'like', '%answered you%')->count()));
        app(TenantContext::class)->clear();

        // Another learner cannot see or answer Sipho's record or photo.
        $thandi = $this->enrolled('Thandi');
        $this->fresh()->getJson($this->url('/learn/practical'), $this->bearer($thandi[0]))->assertOk()->assertJsonCount(0, 'data');
        $this->fresh()->get($this->url("/learn/practical-photos/{$photo}"), $this->bearer($thandi[0]))->assertNotFound();
        $this->fresh()->postJson($this->url("/learn/practical-records/{$record}/replies"), ['body' => 'hi'], $this->bearer($thandi[0]))->assertNotFound();
    }

    /** PE-1b: the assessor reviews a class at a time; flagged first; approve all unflagged; who may sign off is a setting. */
    public function test_pe1b_the_assessor_signs_off_class_records_and_the_academy_chooses_who(): void
    {
        $task = AssessmentTask::query()->create(['programme_version_id' => $this->version->id, 'code' => 'PM-01-OBS', 'title' => 'Set up a workstation', 'component' => 'practical',
            'kind' => 'observation', 'position' => 90, 'required' => true, 'status' => 'published', 'settings' => ['items' => ['Connects the cables safely', 'Checks the network']]]);
        $id = (string) $this->open()->json('data.id');
        $base = "/attendance-sessions/{$id}/practical";
        $at = ['latitude' => -26.2486, 'longitude' => 27.8541, 'accuracy' => 15];
        $thandi = $this->enrolled('Thandi');
        $lerato = $this->enrolled('Lerato');
        $this->checkIn($this->sipho, ['code' => $this->code($id), 'latitude' => -26.2485, 'longitude' => 27.8540])->assertOk();
        $this->checkIn($thandi, ['code' => $this->code($id), 'latitude' => -26.2485, 'longitude' => 27.8540])->assertOk();
        $this->fresh()->postJson($this->url("/attendance-sessions/{$id}/marks"), ['enrolment_id' => $lerato[1]->id, 'status' => 'present', 'reason' => 'Phone flat'], $this->bearer($this->facilitator))->assertOk();
        $this->fresh()->putJson($this->url("{$base}/task"), ['task_id' => $task->id], $this->bearer($this->facilitator))->assertOk();
        $photo = (string) $this->fresh()->post($this->url("{$base}/photos"), ['photo' => UploadedFile::fake()->image('w.jpg', 640, 480)->size(50), 'taken_at' => now()->toIso8601String()] + $at, $this->bearer($this->facilitator))->json('data.id');
        $this->fresh()->postJson($this->url("{$base}/records"), ['enrolment_ids' => [$this->sipho[1]->id, $thandi[1]->id, $lerato[1]->id], 'status' => 'done', 'photo_ids' => [$photo], 'checklist' => [true, true]] + $at, $this->bearer($this->facilitator))->assertCreated();
        [, $assessor] = $this->person($this->ubuntu, 'assessor');

        // The facilitator has no sign-off right by default; the assessor sees the class, flagged (Lerato, present by hand) first.
        $this->fresh()->getJson($this->url('/assess/practical'), $this->bearer($this->facilitator))->assertForbidden();
        $list = $this->fresh()->getJson($this->url('/assess/practical'), $this->bearer($assessor))->assertOk();
        // Varad, 29 Dec 2026: the assessor's bell says practical work waits for her sign-off.
        $bell = collect($this->fresh()->getJson($this->url('/staff/alerts'), $this->bearer($assessor))->assertOk()->json('data.items'))->firstWhere('kind', 'practical_review');
        $this->assertSame('/assess/practical', $bell['to'] ?? null);
        $this->assertGreaterThan(0, $bell['count']);
        $rows = $list->json('data.0.records');
        $this->assertSame(['Lerato', 'Sipho', 'Thandi'], array_map(fn ($r) => explode(' ', $r['learner'])[0], $rows));
        $this->assertSame(['marked_by_hand'], $rows[0]['flags']);
        $this->fresh()->get($this->url("/assess/practical-photos/{$photo}"), $this->bearer($assessor))->assertOk();

        // The declaration is required; a flagged record is not signed off in the batch without being checked.
        $ids = array_column($rows, 'id');
        $body = ['result' => 'competent', 'feedback' => 'Set up the workstation safely and checked the network.'];
        $this->fresh()->postJson($this->url('/assess/practical/decisions'), $body + ['record_ids' => $ids], $this->bearer($assessor))->assertUnprocessable()->assertJsonValidationErrors('declaration');
        $this->fresh()->postJson($this->url('/assess/practical/decisions'), $body + ['record_ids' => $ids, 'declaration' => true], $this->bearer($assessor))->assertUnprocessable()->assertJsonValidationErrors('record_ids');
        $after = $this->fresh()->postJson($this->url('/assess/practical/decisions'), $body + ['record_ids' => [$rows[1]['id'], $rows[2]['id']], 'declaration' => true], $this->bearer($assessor))
            ->assertCreated()->assertJsonCount(2, 'decided');
        $this->assertSame(['Lerato'], array_map(fn ($r) => explode(' ', $r['learner'])[0], $after->json('data.0.records')));
        $d = app(TenantContext::class)->runAs($this->ubuntu, fn () => AssessmentDecision::query()->where('enrolment_id', $this->sipho[1]->id)->firstOrFail());
        app(TenantContext::class)->clear();
        $this->assertSame(['competent', $rows[1]['id'], [true, true]], [$d->result, $d->practical_record_id, array_column((array) $d->observation, 'met')]);
        $this->assertSame([true, true], $rows[1]['checklist']);

        // The academy lets chosen people sign off; the facilitator may not sign their own record unless allowed.
        $facilitatorId = (string) app(TenantContext::class)->runAs($this->ubuntu, fn () => $this->cohort->facilitators()->value('users.id'));
        app(TenantContext::class)->clear();
        $this->fresh()->patchJson($this->url('/academy/practical'), ['who' => 'people', 'user_ids' => []], $this->bearer($this->admin))->assertUnprocessable();
        $this->fresh()->patchJson($this->url('/academy/practical'), ['who' => 'people', 'user_ids' => [$facilitatorId], 'photo_years' => 7], $this->bearer($this->admin))->assertOk()
            ->assertJsonPath('data.who', 'people')->assertJsonPath('data.photo_years', 7)->assertJsonPath('data.recorder_may_sign', false);
        $this->assertAudited('practical.settings_changed');
        $this->fresh()->getJson($this->url('/assess/practical'), $this->bearer($assessor))->assertForbidden();
        $mine = $this->fresh()->getJson($this->url('/assess/practical'), $this->bearer($this->facilitator))->assertOk()->json('data.0.records.0');
        $this->assertFalse($mine['may_sign']);
        $this->fresh()->postJson($this->url('/assess/practical/decisions'), $body + ['record_ids' => [$mine['id']], 'flags_checked' => true, 'declaration' => true], $this->bearer($this->facilitator))->assertUnprocessable();
        $this->fresh()->patchJson($this->url('/academy/practical'), ['recorder_may_sign' => true], $this->bearer($this->admin))->assertOk();
        $this->fresh()->postJson($this->url('/assess/practical/decisions'), $body + ['record_ids' => [$mine['id']], 'flags_checked' => true, 'declaration' => true], $this->bearer($this->facilitator))->assertCreated();
        $this->fresh()->getJson($this->url('/assess/practical'), $this->bearer($this->facilitator))->assertOk()->assertJsonCount(0, 'data');
    }

    /** PE-1b: after class, send the matching simulator to the class or only to those not there yet; managers see patterns. */
    public function test_pe1b_send_practice_after_class_and_manager_patterns(): void
    {
        $sim = Activity::query()->create(['programme_version_id' => $this->version->id, 'kind' => Activity::SCENARIO, 'code' => 'SIM-WS', 'title' => 'Set up a workstation (simulator)',
            'position' => 900, 'status' => Activity::PUBLISHED, 'content' => ['steps' => []]]);
        $code = 'PE1B-01';
        DB::table('activity_outcomes')->insert(['activity_id' => $sim->id, 'outcome_code' => $code]);
        $task = AssessmentTask::query()->create(['programme_version_id' => $this->version->id, 'code' => 'PM-01-OBS', 'title' => 'Set up a workstation', 'component' => 'practical',
            'kind' => 'observation', 'position' => 90, 'required' => true, 'status' => 'published', 'settings' => ['items' => []]]);
        DB::table('assessment_task_outcomes')->insert(['assessment_task_id' => $task->id, 'outcome_code' => $code]);
        $id = (string) $this->open()->json('data.id');
        $base = "/attendance-sessions/{$id}/practical";
        $at = ['latitude' => -26.2486, 'longitude' => 27.8541, 'accuracy' => 15];
        $thandi = $this->enrolled('Thandi');
        $this->checkIn($this->sipho, ['code' => $this->code($id), 'latitude' => -26.2485, 'longitude' => 27.8540])->assertOk();
        $this->checkIn($thandi, ['code' => $this->code($id), 'latitude' => -26.2485, 'longitude' => 27.8540])->assertOk();
        $board = $this->fresh()->putJson($this->url("{$base}/task"), ['task_id' => $task->id], $this->bearer($this->facilitator))->assertOk();
        $this->assertContains($sim->id, array_column($board->json('data.practice'), 'id'));
        $this->fresh()->postJson($this->url("{$base}/practice"), ['activity_id' => $sim->id, 'to' => 'not_yet'], $this->bearer($this->facilitator))->assertUnprocessable()->assertJsonValidationErrors('to');
        // Varad, 28 Dec: everyone listed is here, so "absent today" has nobody; Lerato joins the list and is absent.
        $this->fresh()->postJson($this->url("{$base}/practice"), ['activity_id' => $sim->id, 'to' => 'absent'], $this->bearer($this->facilitator))->assertUnprocessable()->assertJsonValidationErrors('to');
        $lerato = $this->enrolled('Lerato');
        $this->fresh()->getJson($this->url($base), $this->bearer($this->facilitator))->assertJsonPath('data.absent', 1);
        $this->fresh()->postJson($this->url("{$base}/practice"), ['activity_id' => $sim->id, 'to' => 'absent'], $this->bearer($this->facilitator))->assertCreated()->assertJsonPath('sent', 1);
        $this->fresh()->postJson($this->url("{$base}/records"), ['enrolment_ids' => [$thandi[1]->id], 'status' => 'not_yet', 'note' => 'Cables loose'] + $at, $this->bearer($this->facilitator))->assertCreated()
            ->assertJsonPath('data.not_there_yet', 1);

        $this->fresh()->postJson($this->url("{$base}/practice"), ['activity_id' => $sim->id, 'to' => 'not_yet'], $this->bearer($this->facilitator))->assertCreated()->assertJsonPath('sent', 1);
        $this->fresh()->postJson($this->url("{$base}/practice"), ['activity_id' => $sim->id, 'to' => 'class'], $this->bearer($this->facilitator))->assertCreated()->assertJsonPath('sent', 1); // Thandi and Lerato already have it
        $this->fresh()->postJson($this->url("{$base}/practice"), ['activity_id' => (string) Str::uuid(), 'to' => 'class'], $this->bearer($this->facilitator))->assertUnprocessable();
        $this->assertAudited('practical.practice_sent');
        $mine = $this->fresh()->getJson($this->url('/learn/practical'), $this->bearer($thandi[0]))->assertOk();
        $this->assertSame([$sim->id, $thandi[1]->id], [$mine->json('practice.0.activity_id'), $mine->json('practice.0.enrolment_id')]);
        $this->assertSame(1, app(TenantContext::class)->runAs($this->ubuntu, fn () => LearnerMessage::query()->where('enrolment_id', $thandi[1]->id)->where('body', 'like', '%"'.$sim->title.'"%')->count()));
        app(TenantContext::class)->clear();

        // The manager sees flag counts per facilitator (counts only); a facilitator does not.
        $this->fresh()->getJson($this->url('/practical/patterns'), $this->bearer($this->facilitator))->assertForbidden();
        [, $manager] = $this->person($this->ubuntu, 'centre_manager');
        $p = $this->fresh()->getJson($this->url('/practical/patterns'), $this->bearer($manager))->assertOk()->json('data.staff.0');
        $this->assertSame([1, 0], [$p['records'], $p['flagged']]);
    }

    /** PE-1c: done in class makes the observation ready (simulators never gate); the PoE carries it; photos follow retention. */
    public function test_pe1c_class_work_readies_the_observation_goes_in_the_poe_and_photos_are_purged(): void
    {
        $task = AssessmentTask::query()->create(['programme_version_id' => $this->version->id, 'code' => 'PM-01-OBS', 'title' => 'Set up a workstation', 'component' => 'practical',
            'kind' => 'observation', 'position' => 90, 'required' => true, 'status' => 'published', 'settings' => ['items' => []]]);
        $id = (string) $this->open()->json('data.id');
        $base = "/attendance-sessions/{$id}/practical";
        $at = ['latitude' => -26.2486, 'longitude' => 27.8541, 'accuracy' => 15];
        $this->checkIn($this->sipho, ['code' => $this->code($id), 'latitude' => -26.2485, 'longitude' => 27.8540])->assertOk();
        $this->fresh()->putJson($this->url("{$base}/task"), ['task_id' => $task->id], $this->bearer($this->facilitator))->assertOk();
        $photo = (string) $this->fresh()->post($this->url("{$base}/photos"), ['photo' => UploadedFile::fake()->image('w.jpg', 640, 480)->size(50), 'taken_at' => now()->toIso8601String()] + $at, $this->bearer($this->facilitator))->json('data.id');
        $unused = (string) $this->fresh()->post($this->url("{$base}/photos"), ['photo' => UploadedFile::fake()->image('x.jpg', 640, 480)->size(40), 'taken_at' => now()->toIso8601String()] + $at, $this->bearer($this->facilitator))->json('data.id');
        $this->fresh()->postJson($this->url("{$base}/records"), ['enrolment_ids' => [$this->sipho[1]->id], 'status' => 'done', 'photo_ids' => [$photo]] + $at, $this->bearer($this->facilitator))->assertCreated();

        [$assessorUser, $assessor] = $this->person($this->ubuntu, 'assessor');
        $row = collect($this->fresh()->getJson($this->url('/assess/queue'), $this->bearer($assessor))->assertOk()->json('data.observe'))->firstWhere('task.id', $task->id);
        $this->assertSame([true, true], [$row['ready'], $row['in_class']]);

        // The portfolio carries the class record and its photo.
        $enrolment = app(TenantContext::class)->runAs($this->ubuntu, fn () => Enrolment::query()->findOrFail($this->sipho[1]->id));
        $zipPath = app(TenantContext::class)->runAs($this->ubuntu, fn () => app(PortfolioExport::class)->learner($this->ubuntu, $enrolment, $assessorUser));
        app(TenantContext::class)->clear();
        $zip = new \ZipArchive;
        $zip->open($zipPath);
        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $names[] = (string) $zip->getNameIndex($i);
        }
        $this->assertNotEmpty(preg_grep('~^evidence/practical/2027-03-10-pm-01-obs-[0-9a-f]{8}/record\.json$~', $names));
        $this->assertNotEmpty(preg_grep('~^evidence/practical/.+/photo-[0-9a-f]{8}\.jpg$~', $names));
        $zip->close();

        // A photo never used is deleted after a day; used photos stay for the academy's years (default 5), then go.
        Carbon::setTestNow('2027-03-12 08:00:00');
        $this->artisan('practical:purge-photos')->assertSuccessful();
        $left = fn () => app(TenantContext::class)->runAs($this->ubuntu, fn () => PracticalPhoto::query()->pluck('id')->all());
        $this->assertSame([$photo], $left());
        Carbon::setTestNow('2032-03-11 08:00:00');
        $this->artisan('practical:purge-photos')->assertSuccessful();
        $this->assertSame([], $left());
        app(TenantContext::class)->clear();
    }

    /** PE-2b: the academy adds its own checklist items; they count for competent, for this academy only. */
    /** PE-2c: a facilitator adds a practical task of the academy's own; the whole academy sees it, nobody else does. */
    public function test_pe2c_the_academy_adds_its_own_practical_task_records_and_signs_it_off_and_others_never_see_it(): void
    {
        $id = (string) $this->open()->json('data.id');
        $base = "/attendance-sessions/{$id}/practical";
        $at = ['latitude' => -26.2486, 'longitude' => 27.8541, 'accuracy' => 15];
        $this->checkIn($this->sipho, ['code' => $this->code($id), 'latitude' => -26.2485, 'longitude' => 27.8540])->assertOk();
        $modules = $this->fresh()->getJson($this->url($base), $this->bearer($this->facilitator))->assertOk()->json('data.modules');
        $this->assertNotEmpty($modules);

        $this->fresh()->postJson($this->url("{$base}/tasks"), ['title' => 'Crimp a network cable', 'module' => 'Not a module', 'items' => ['Strips the jacket', 'Crimps the plug']], $this->bearer($this->facilitator))->assertUnprocessable()->assertJsonValidationErrors('module');
        $this->fresh()->postJson($this->url("{$base}/tasks"), ['title' => 'Crimp a network cable', 'module' => $modules[0], 'items' => ['Only one']], $this->bearer($this->facilitator))->assertUnprocessable()->assertJsonValidationErrors('items');
        $board = $this->fresh()->postJson($this->url("{$base}/tasks"), ['title' => 'Crimp a network cable', 'module' => $modules[0], 'items' => ['Strips the jacket', 'Orders the wires T568B', 'Crimps the plug']], $this->bearer($this->facilitator))->assertCreated()->json('data');
        $own = collect($board['tasks'])->firstWhere('title', 'Crimp a network cable');
        $this->assertSame([true, true, 'Soweto', $modules[0], false], [$own['own'], $own['editable'], $own['centre'], $own['module'], $own['used']]);
        $this->assertSame($own['id'], $board['task_id']); // it is today's task
        $this->assertStringStartsWith('AC-', $own['code']);
        // 31 Dec 2026: from the random end of the academy's id, so academies made in the same weeks never share codes.
        $this->assertSame('AC-'.strtoupper(substr(str_replace('-', '', (string) $this->ubuntu->id), -6)).'-01', $own['code']);
        $this->fresh()->postJson($this->url("{$base}/tasks"), ['title' => 'crimp a network cable', 'module' => $modules[0], 'items' => ['a1', 'b2']], $this->bearer($this->facilitator))->assertUnprocessable()->assertJsonValidationErrors('title');
        $this->assertAudited('practical.academy_task_added');

        // Work is recorded and signed off like any practical task; it is never required (QCTO readiness uses the curriculum).
        $photo = (string) $this->fresh()->post($this->url("{$base}/photos"), ['photo' => UploadedFile::fake()->image('w.jpg', 640, 480)->size(50), 'taken_at' => now()->toIso8601String()] + $at, $this->bearer($this->facilitator))->json('data.id');
        $this->fresh()->postJson($this->url("{$base}/records"), ['enrolment_ids' => [$this->sipho[1]->id], 'status' => 'done', 'photo_ids' => [$photo], 'checklist' => [true, true, true]] + $at, $this->bearer($this->facilitator))->assertCreated();
        [, $assessor] = $this->person($this->ubuntu, 'assessor');
        $rec = $this->fresh()->getJson($this->url('/assess/practical'), $this->bearer($assessor))->assertOk()->json('data.0.records.0');
        $this->assertSame('Crimp a network cable', $rec['task']['title']);
        $this->fresh()->postJson($this->url('/assess/practical/decisions'), ['record_ids' => [$rec['id']], 'result' => 'competent', 'feedback' => 'Neat, tested cable.', 'declaration' => true], $this->bearer($assessor))->assertCreated();
        $task = app(TenantContext::class)->runAs($this->ubuntu, fn () => AssessmentTask::query()->findOrFail($own['id']));
        $this->assertFalse($task->required);

        // Once used, items can only be added at the end; only the maker or a manager may change it.
        $this->fresh()->patchJson($this->url("{$base}/tasks/{$own['id']}"), ['title' => 'Crimp a network cable', 'items' => ['Changed', 'Orders the wires T568B', 'Crimps the plug']], $this->bearer($this->facilitator))->assertUnprocessable()->assertJsonValidationErrors('items');
        $this->fresh()->patchJson($this->url("{$base}/tasks/{$own['id']}"), ['title' => 'Crimp a network cable', 'items' => ['Strips the jacket', 'Orders the wires T568B', 'Crimps the plug', 'Tests it with a tester']], $this->bearer($this->facilitator))->assertOk();
        [$other] = $this->person($this->ubuntu, 'facilitator', ['email' => 'other.facilitator@ubuntuskills.co.za']);
        app(TenantContext::class)->runAs($this->ubuntu, fn () => $this->cohort->facilitators()->attach($other->id, ['tenant_id' => $this->ubuntu->id]));
        $otherToken = $other->createToken('x')->plainTextToken;
        $this->fresh()->patchJson($this->url("{$base}/tasks/{$own['id']}"), ['retire' => true], $this->bearer($otherToken))->assertUnprocessable()->assertJsonValidationErrors('task');

        // Another academy and HQ never see it.
        $this->assertSame(0, app(TenantContext::class)->runAs($this->lebone, fn () => AssessmentTask::query()->whereNotNull('tenant_id')->count()));
        $this->assertSame(0, app(TenantContext::class)->runAs(null, fn () => AssessmentTask::query()->whereNotNull('tenant_id')->count(), platform: true));
        app(TenantContext::class)->clear();

        // Retired: off the list; the record and the sign-off stay.
        $after = $this->fresh()->patchJson($this->url("{$base}/tasks/{$own['id']}"), ['retire' => true], $this->bearer($this->facilitator))->assertOk()->json('data');
        $this->assertNotContains($own['id'], array_column($after['tasks'], 'id'));
        $this->assertNull($after['task_id']);
    }

    /** HELP-1: "I need help" from a learner who is checked in or marked present; the facilitator sees it and taps Helped. */
    public function test_help1_a_learner_asks_for_help_and_the_facilitator_sees_it_and_marks_helped(): void
    {
        $id = (string) $this->open()->json('data.id');
        $thandi = $this->enrolled('Thandi');
        $help = fn (array $who, array $body) => $this->fresh()->postJson($this->url("/learn/attendance-sessions/{$id}/help"), $body, $this->bearer($who[0]));

        // Not checked in: asked to check in first.
        $help($thandi, ['on' => true])->assertUnprocessable()->assertJsonValidationErrors('help');
        // Checked in: asks, with a note; asking again keeps one open request.
        $this->checkIn($this->sipho, ['code' => $this->code($id), 'latitude' => -26.2485, 'longitude' => 27.8540])->assertOk();
        $help($this->sipho, ['on' => true, 'note' => 'The cable will not click'])->assertOk()->assertJsonPath('data.0.help.note', 'The cable will not click');
        $help($this->sipho, ['on' => true])->assertOk()->assertJsonPath('data.0.help_left', 4);
        $this->assertAudited('attendance.help_asked');
        // Marked present by hand: may ask too (no "still here" check for them).
        $this->fresh()->postJson($this->url("/attendance-sessions/{$id}/marks"), ['enrolment_id' => $thandi[1]->id, 'status' => 'present', 'reason' => 'Phone battery flat'], $this->bearer($this->facilitator))->assertOk();
        $help($thandi, ['on' => true])->assertOk()->assertJsonPath('data.0.ping', null)->assertJsonPath('data.0.help.note', null);

        // The facilitator sees both on the register and on Practical work, and taps Helped.
        $rows = collect($this->fresh()->getJson($this->url("/attendance-sessions/{$id}"), $this->bearer($this->facilitator))->json('data.rows'))->keyBy('name');
        $this->assertSame('The cable will not click', $rows['Sipho Ndlovu']['help']['note']);
        $this->assertNotNull($rows['Thandi Ndlovu']['help']);
        $board = collect($this->fresh()->getJson($this->url("/attendance-sessions/{$id}/practical"), $this->bearer($this->facilitator))->json('data.learners'))->keyBy('name');
        $this->assertNotNull($board['Sipho Ndlovu']['help']);
        $mark = (string) $board['Sipho Ndlovu']['mark_id'];
        $after = $this->fresh()->postJson($this->url("/attendance-sessions/{$id}/help/{$mark}/done"), [], $this->bearer($this->facilitator))->assertOk()->json('data.rows');
        $this->assertNull(collect($after)->firstWhere('name', 'Sipho Ndlovu')['help']);
        $this->assertAudited('attendance.helped');
        // A learner cannot mark someone helped; Thandi takes hers back herself.
        $this->fresh()->postJson($this->url("/attendance-sessions/{$id}/help/{$mark}/done"), [], $this->bearer($thandi[0]))->assertForbidden();
        $help($thandi, ['on' => false])->assertOk()->assertJsonPath('data.0.help', null);

        // Up to 5 per class.
        for ($i = 0; $i < 4; $i++) {
            $help($this->sipho, ['on' => true])->assertOk();
            $help($this->sipho, ['on' => false])->assertOk();
        }
        $help($this->sipho, ['on' => true])->assertUnprocessable()->assertJsonValidationErrors('help');

        // The registered phone asks from the check-in page, signed; a forged request is refused.
        $lerato = $this->enrolled('Lerato');
        $phone = $this->phone($lerato);
        $this->door($id, $phone, 'in')->assertOk();
        $nonce = (string) $this->fresh()->postJson($this->url("/attend/{$id}/challenge"), ['device_id' => $phone[0]])->json('data.nonce');
        [, $other] = $this->phoneKey();
        $this->fresh()->postJson($this->url("/attend/{$id}/help"), ['device_id' => $phone[0], 'nonce' => $nonce, 'on' => true, 'signature' => $other(PhoneKey::message($id, $nonce, 'help'))])->assertUnprocessable()->assertJsonValidationErrors('signature');
        $nonce = (string) $this->fresh()->postJson($this->url("/attend/{$id}/challenge"), ['device_id' => $phone[0]])->json('data.nonce');
        $this->fresh()->postJson($this->url("/attend/{$id}/help"), ['device_id' => $phone[0], 'nonce' => $nonce, 'on' => true, 'note' => 'Stuck on step 2', 'signature' => ($phone[1])(PhoneKey::message($id, $nonce, 'help'))])
            ->assertOk()->assertJsonPath('data.help.note', 'Stuck on step 2');
        $this->fresh()->postJson($this->url("/attend/{$id}/challenge"), ['device_id' => $phone[0]])->assertJsonPath('data.help.note', 'Stuck on step 2');
    }

    public function test_pe2b_the_academy_adds_its_own_checklist_items_and_they_must_be_met(): void
    {
        $task = AssessmentTask::query()->create(['programme_version_id' => $this->version->id, 'code' => 'PM-01-OBS', 'title' => 'Set up a workstation', 'component' => 'practical',
            'kind' => 'observation', 'position' => 90, 'required' => true, 'status' => 'published', 'settings' => ['items' => ['Connects the cables safely']]]);
        $draft = AssessmentTask::query()->create(['programme_version_id' => $this->version->id, 'code' => 'PM-02-OBS', 'title' => 'Not live yet', 'component' => 'practical',
            'kind' => 'observation', 'position' => 91, 'required' => true, 'settings' => ['items' => ['x']]]);
        $id = (string) $this->open()->json('data.id');
        $base = "/attendance-sessions/{$id}/practical";
        $at = ['latitude' => -26.2486, 'longitude' => 27.8541, 'accuracy' => 15];
        $thandi = $this->enrolled('Thandi');
        $this->checkIn($this->sipho, ['code' => $this->code($id), 'latitude' => -26.2485, 'longitude' => 27.8540])->assertOk();
        $this->checkIn($thandi, ['code' => $this->code($id), 'latitude' => -26.2485, 'longitude' => 27.8540])->assertOk();

        $board = $this->fresh()->getJson($this->url($base), $this->bearer($this->facilitator))->assertOk();
        $this->assertNotContains($draft->id, array_column($board->json('data.tasks'), 'id')); // only live checklists
        $this->fresh()->postJson($this->url("{$base}/items"), ['item' => 'Labels both cable ends'], $this->bearer($this->facilitator))->assertUnprocessable()->assertJsonValidationErrors('item'); // task first
        $this->fresh()->putJson($this->url("{$base}/task"), ['task_id' => $task->id], $this->bearer($this->facilitator))->assertOk();
        $added = $this->fresh()->postJson($this->url("{$base}/items"), ['item' => 'Labels both cable ends'], $this->bearer($this->facilitator))->assertCreated();
        $row = collect($added->json('data.tasks'))->firstWhere('id', $task->id);
        $this->assertSame(['Connects the cables safely'], $row['items']);
        $this->assertSame(['Labels both cable ends', true], [$row['academy'][0]['item'], $row['academy'][0]['mine']]);
        $this->fresh()->postJson($this->url("{$base}/items"), ['item' => 'labels both cable ends'], $this->bearer($this->facilitator))->assertUnprocessable();
        $this->assertAudited('practical.checklist_item_added');

        // Records tick the academy item after the curriculum's; the record keeps it.
        $photo = (string) $this->fresh()->post($this->url("{$base}/photos"), ['photo' => UploadedFile::fake()->image('w.jpg', 640, 480)->size(50), 'taken_at' => now()->toIso8601String()] + $at, $this->bearer($this->facilitator))->json('data.id');
        $this->fresh()->postJson($this->url("{$base}/records"), ['enrolment_ids' => [$this->sipho[1]->id], 'status' => 'done', 'photo_ids' => [$photo], 'checklist' => [true, true]] + $at, $this->bearer($this->facilitator))->assertCreated();
        $this->fresh()->postJson($this->url("{$base}/records"), ['enrolment_ids' => [$thandi[1]->id], 'status' => 'done', 'photo_ids' => [$photo], 'checklist' => [true, false]] + $at, $this->bearer($this->facilitator))->assertCreated();

        // Another academy never sees it.
        $other = app(TenantContext::class)->runAs($this->lebone, fn () => PracticalChecklistItem::query()->count());
        app(TenantContext::class)->clear();
        $this->assertSame(0, $other);

        // The assessor: competent needs the academy item met too.
        [, $assessor] = $this->person($this->ubuntu, 'assessor');
        $rows = collect($this->fresh()->getJson($this->url('/assess/practical'), $this->bearer($assessor))->assertOk()->json('data.0.records'))->keyBy(fn ($r) => explode(' ', $r['learner'])[0]);
        $this->assertSame(['Connects the cables safely', 'Labels both cable ends'], $rows['Thandi']['task']['items']);
        $this->assertSame(1, $rows['Thandi']['academy_items']);
        $body = ['result' => 'competent', 'feedback' => 'Set up safely and labelled the cables.', 'declaration' => true];
        $this->fresh()->postJson($this->url('/assess/practical/decisions'), $body + ['record_ids' => [$rows['Thandi']['id']]], $this->bearer($assessor))->assertUnprocessable()->assertJsonValidationErrors('record_ids');
        $this->fresh()->postJson($this->url('/assess/practical/decisions'), $body + ['record_ids' => [$rows['Sipho']['id']]], $this->bearer($assessor))->assertCreated();
        $d = app(TenantContext::class)->runAs($this->ubuntu, fn () => AssessmentDecision::query()->where('enrolment_id', $this->sipho[1]->id)->firstOrFail());
        app(TenantContext::class)->clear();
        $this->assertSame([true], array_column((array) $d->observation, 'met')); // the curriculum's item; the record keeps the academy's

        // Only whoever added it (or a manager) removes it; it stays in the history.
        $itemId = $row['academy'][0]['id'];
        $this->fresh()->deleteJson($this->url("{$base}/items/{$itemId}"), [], $this->bearer($this->facilitator))->assertOk();
        $this->assertSame(1, app(TenantContext::class)->runAs($this->ubuntu, fn () => PracticalChecklistItem::query()->whereNotNull('removed_at')->count()));
        app(TenantContext::class)->clear();
        $this->assertSame([], collect($this->fresh()->getJson($this->url($base), $this->bearer($this->facilitator))->json('data.tasks'))->firstWhere('id', $task->id)['academy']);
    }

    public function test_5c4_the_phone_signature_helpers_round_trip(): void
    {
        [$spki, $sign] = $this->phoneKey();
        $pem = PhoneKey::pem($spki);
        $this->assertTrue(PhoneKey::verify($pem, 'hello', $sign('hello')));
        $this->assertFalse(PhoneKey::verify($pem, 'hello!', $sign('hello')));
        $this->assertFalse(PhoneKey::verify($pem, 'hello', 'short'));
    }

    public function test_one1_one_open_register_per_class_one_class_per_learner_and_forgotten_registers_close_themselves(): void
    {
        // One open register per class: a second for the same hours asks first; "replace" closes the open one.
        $first = (string) $this->open()->assertCreated()->json('data.id');
        $this->open(['title' => 'Again'])->assertUnprocessable()->assertJsonPath('errors.open.0', "already_open:{$first}");
        $a = (string) $this->open(['title' => 'Again', 'replace' => true])->assertCreated()->json('data.id');
        $this->assertTrue((bool) $this->fresh()->getJson($this->url("/attendance-sessions/{$first}"), $this->bearer($this->facilitator))->json('data.closed'));
        $this->open(['starts_at' => '2027-03-10T13:00:00+02:00', 'ends_at' => '2027-03-10T15:00:00+02:00'])->assertCreated(); // later hours: fine

        // A second class Sipho is also in, with its own register for the same morning.
        // A second class in another programme (one current enrolment per programme), like Machine Learning beside Technical Support.
        $sys = ProgrammeVersion::query()->where('status', 'published')->whereHas('programme', fn ($q) => $q->where('code', 'systems-support'))->firstOrFail();
        $other = app(TenantContext::class)->runAs($this->ubuntu, function () use ($sys): Cohort {
            $c = Cohort::query()->create(['centre_id' => $this->cohort->centre_id, 'programme_id' => $sys->programme_id, 'programme_version_id' => $sys->id,
                'name' => 'TS Workshop', 'starts_on' => '2027-03-01', 'join_code' => strtoupper(Str::random(8))]);
            $c->facilitators()->attach(DB::table('cohort_facilitators')->where('cohort_id', $this->cohort->id)->value('user_id'), ['tenant_id' => $this->ubuntu->id]);
            Enrolment::query()->create(['learner_id' => $this->sipho[1]->learner_id, 'cohort_id' => $c->id, 'programme_id' => $sys->programme_id,
                'programme_version_id' => $sys->id, 'licence_pool_id' => $this->sipho[1]->licence_pool_id, 'seat_taken_at' => '2027-03-01 08:00:00', 'status' => 'active']);

            return $c;
        });
        $inOther = app(TenantContext::class)->runAs($this->ubuntu, fn () => Enrolment::query()->where('cohort_id', $other->id)->firstOrFail());
        $b = (string) $this->fresh()->postJson($this->url("/cohorts/{$other->id}/attendance-sessions"), ['starts_at' => '2027-03-10T09:00:00+02:00', 'ends_at' => '2027-03-10T12:00:00+02:00'], $this->bearer($this->facilitator))
            ->assertCreated()->json('data.id');
        $at = ['latitude' => -26.2485, 'longitude' => 27.8540];

        // Checked in to A, then to B: moved out of A, told which class, his help request in A taken back.
        $this->checkIn($this->sipho, ['code' => $this->code($a), 'session_id' => $a] + $at)->assertOk()->assertJsonPath('data.left', []);
        $this->fresh()->postJson($this->url("/learn/attendance-sessions/{$a}/help"), ['on' => true], $this->bearer($this->sipho[0]))->assertOk();
        $this->checkIn([$this->sipho[0], $inOther], ['code' => $this->code($b), 'session_id' => $b] + $at)
            ->assertOk()->assertJsonPath('data.left', ['TS March']);
        $inA = app(TenantContext::class)->runAs($this->ubuntu, fn () => AttendanceMark::query()->where('session_id', $a)->where('enrolment_id', $this->sipho[1]->id)->firstOrFail());
        $fresh = fn () => app(TenantContext::class)->runAs($this->ubuntu, fn () => $inA->fresh());
        $this->assertNotNull($inA->checked_out_at);
        $this->assertNull($inA->help_at);
        $this->assertSame('moved_class', $inA->evidence['out']['reason']);
        $this->assertAudited('attendance.moved_class');
        // Home shows one class, named, with its start time.
        $open = $this->fresh()->getJson($this->url('/learn/attendance/still-here'), $this->bearer($this->sipho[0]))->assertOk()->json('data');
        $this->assertSame([['TS Workshop', $b]], array_map(fn ($o) => [$o['class'], $o['session_id']], $open));
        $this->assertSame('2027-03-10T07:00:00+00:00', $open[0]['starts_at']);
        // Back to A: in again there (first time kept), out of B.
        $this->checkIn($this->sipho, ['code' => $this->code($a), 'session_id' => $a] + $at)->assertOk();
        $this->assertNull($fresh()?->checked_out_at);
        $this->assertSame([$a], array_column($this->fresh()->getJson($this->url('/learn/attendance/still-here'), $this->bearer($this->sipho[0]))->json('data'), 'session_id'));

        // Marked present by hand in B: out of A too.
        $this->fresh()->postJson($this->url("/attendance-sessions/{$b}/marks"), ['enrolment_id' => $inOther->id, 'status' => 'present', 'reason' => 'Came to the workshop'], $this->bearer($this->facilitator))->assertOk();
        $this->assertNotNull($fresh()?->checked_out_at);

        // Forgotten registers close themselves 30 minutes after their end: the rest absent, shown as closed automatically.
        $thandi = $this->enrolled('Thandi');
        Carbon::setTestNow('2027-03-10 10:20:00'); // 12:20, only 20 minutes after the end
        $this->artisan('attendance:auto-close')->expectsOutputToContain('0 registers closed')->assertSuccessful();
        Carbon::setTestNow('2027-03-10 10:31:00');
        $this->artisan('attendance:auto-close')->expectsOutputToContain('2 registers closed')->assertSuccessful();
        $reg = $this->fresh()->getJson($this->url("/attendance-sessions/{$a}"), $this->bearer($this->facilitator))->assertOk();
        $reg->assertJsonPath('data.closed', true)->assertJsonPath('data.auto_closed', true);
        $row = collect($reg->json('data.rows'))->firstWhere('enrolment_id', $thandi[1]->id);
        $this->assertSame('absent', $row['status']);
        $this->assertStringContainsString('closed automatically', (string) $row['reason']);
        $this->assertAudited('attendance.closed');
    }

    public function test_help2_help_requests_are_in_the_staff_bell_and_the_role_is_in_the_session(): void
    {
        $id = (string) $this->open()->json('data.id');
        $this->checkIn($this->sipho, ['code' => $this->code($id), 'latitude' => -26.2485, 'longitude' => 27.8540])->assertOk();
        $this->fresh()->postJson($this->url("/learn/attendance-sessions/{$id}/help"), ['on' => true, 'note' => 'The cable will not click'], $this->bearer($this->sipho[0]))->assertOk();
        $items = $this->fresh()->getJson($this->url('/staff/alerts'), $this->bearer($this->facilitator))->assertOk()->json('data.items');
        $this->assertContains(['kind' => 'help', 'count' => 1, 'to' => "/teach/attendance/{$id}/practical", 'cohort' => 'TS March'], $items);
        // Helped: gone from the bell.
        $mark = (string) collect($this->fresh()->getJson($this->url("/attendance-sessions/{$id}"), $this->bearer($this->facilitator))->json('data.rows'))->firstWhere('name', 'Sipho Ndlovu')['mark_id'];
        $this->fresh()->postJson($this->url("/attendance-sessions/{$id}/help/{$mark}/done"), [], $this->bearer($this->facilitator))->assertOk();
        $this->assertNotContains('help', array_column($this->fresh()->getJson($this->url('/staff/alerts'), $this->bearer($this->facilitator))->json('data.items'), 'kind'));
        // The role shows in the account menu.
        $this->assertNotEmpty($this->fresh()->getJson($this->url('/session'), $this->bearer($this->facilitator))->assertOk()->json('data.roles'));
    }

    public function test_a_typed_code_lasts_two_minutes_and_a_refusal_says_why(): void
    {
        $at = ['latitude' => -26.2485, 'longitude' => 27.8540];
        $msg = fn (TestResponse $r) => $r->assertUnprocessable()->json('errors.code.0');
        $this->assertSame(Attendance::CODE_NO_REGISTER, $msg($this->checkIn($this->sipho, ['code' => '123456'] + $at)));
        $id = (string) $this->open()->json('data.id');
        $wrong = $this->code($id) === '000000' ? '000001' : '000000';
        $this->assertSame(Attendance::CODE_WRONG, $msg($this->checkIn($this->sipho, ['code' => $wrong] + $at)));
        // Shown 5 minutes ago: changed. Shown 90 seconds ago (typed, then a selfie): still fine.
        $this->assertSame(Attendance::CODE_CHANGED, $msg($this->checkIn($this->sipho, ['code' => $this->code($id, '2027-03-10 06:50:00')] + $at)));
        $old = $this->code($id, '2027-03-10 06:53:30');
        $this->checkIn($this->sipho, ['code' => $old] + $at)->assertOk();
        // A closed register says so.
        $thandi = $this->enrolled('Thandi');
        $this->fresh()->postJson($this->url("/attendance-sessions/{$id}/close"), [], $this->bearer($this->facilitator))->assertOk();
        $this->assertSame(Attendance::CODE_CLOSED, $msg($this->checkIn($thandi, ['code' => $this->code($id)] + $at)));
    }
}
