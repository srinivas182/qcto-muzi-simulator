<?php

declare(strict_types=1);

namespace Tests\Feature\Workplace;

use App\Learners\IdNumbers;
use App\Models\AssessmentTask;
use App\Models\Centre;
use App\Models\Cohort;
use App\Models\Enrolment;
use App\Models\Learner;
use App\Models\LearnerMessage;
use App\Models\LicencePool;
use App\Models\LogbookEntry;
use App\Models\Package;
use App\Models\ProgrammeVersion;
use App\Notifications\EmailCode;
use App\Notifications\MentorLinkMail;
use App\Programmes\GuideImporter;
use App\Tenancy\TenantContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Access\AccessTestCase;

/** Sprint 5.3a: the workplace placement and the learner's daily logbook check-in. */
final class LogbookTest extends AccessTestCase
{
    private ProgrammeVersion $version;

    private Enrolment $enrolment;

    private string $learner;

    private string $admin;

    /** @var list<string> */
    private array $codes;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2027-03-10 16:00:00');
        Storage::fake('local');
        app(GuideImporter::class)->import(publish: true);
        app(TenantContext::class)->clear();
        $programme = (string) DB::table('programmes')->where('code', 'technical-support')->value('id');
        $this->version = ProgrammeVersion::query()->where('programme_id', $programme)->where('status', 'published')->firstOrFail();
        $this->codes = DB::table('outcomes')->where('programme_version_id', $this->version->id)->orderBy('position')->limit(3)->pluck('code')->all();
        $task = AssessmentTask::query()->create(['programme_version_id' => $this->version->id, 'code' => 'TS-W01', 'title' => 'Workplace logbook', 'component' => 'workplace', 'kind' => 'logbook', 'position' => 1, 'settings' => ['min_days' => 20], 'status' => 'published', 'content' => []]);
        DB::table('assessment_task_outcomes')->insert([['assessment_task_id' => $task->id, 'outcome_code' => $this->codes[0]], ['assessment_task_id' => $task->id, 'outcome_code' => $this->codes[1]]]);
        [$this->learner, $this->enrolment] = $this->enrolled();
        [, $this->admin] = $this->person($this->ubuntu, 'tp_admin');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @return array{0: string, 1: Enrolment} */
    private function enrolled(): array
    {
        [$user, $token] = $this->person($this->ubuntu, 'learner');
        $package = Package::query()->create(['code' => 'ts'.Str::random(4), 'name' => 'TS', 'programme_id' => $this->version->programme_id, 'includes_simulators' => true, 'includes_courses' => true, 'billing' => 'term', 'term_months' => 12, 'min_seats' => 1]);

        return [$token, app(TenantContext::class)->runAs($this->ubuntu, function () use ($user, $package): Enrolment {
            $pool = LicencePool::query()->forceCreate(['package_id' => $package->id, 'programme_id' => $this->version->programme_id, 'billing' => 'term', 'term_months' => 12, 'unit_price_cents' => 1, 'seats' => 5, 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31', 'status' => 'active']);
            $cohort = Cohort::query()->create(['centre_id' => Centre::query()->create(['name' => 'Main'])->id, 'programme_id' => $this->version->programme_id, 'programme_version_id' => $this->version->id, 'name' => 'TS', 'starts_on' => '2027-02-01', 'join_code' => strtoupper(Str::random(8))]);
            $learner = Learner::query()->create(['user_id' => $user->id, 'first_names' => 'Sipho', 'surname' => 'Ndlovu', 'id_type' => 'passport', 'phone' => '+2782'.random_int(1000000, 9999999), 'status' => 'active'] + IdNumbers::protect('passport', 'P'.random_int(1000000, 9999999)));

            return Enrolment::query()->create(['learner_id' => $learner->id, 'cohort_id' => $cohort->id, 'programme_id' => $this->version->programme_id, 'programme_version_id' => $this->version->id, 'licence_pool_id' => $pool->id, 'seat_taken_at' => '2027-02-01 08:00:00', 'status' => 'active']);
        })];
    }

    private function place(): TestResponse
    {
        return $this->fresh()->putJson($this->url("/enrolments/{$this->enrolment->id}/workplace"), [
            'employer' => 'Khanya IT Repairs', 'site' => 'Soweto', 'mentor_name' => 'Thabo Mokoena', 'mentor_phone' => '082 555 0101', 'confirm_by' => 'link', 'starts_on' => '2027-03-01',
            'mentor_no_email' => true, // cell only (MENTOR-1: the provider confirmed there is no email)
        ], $this->bearer($this->admin));
    }

    private function checkIn(array $body = []): TestResponse
    {
        return $this->fresh()->postJson($this->url("/learn/enrolments/{$this->enrolment->id}/logbook"), $body + ['client_id' => (string) Str::uuid(), 'day' => '2027-03-10', 'hours' => 7.5, 'outcomes' => [$this->codes[0]], 'note' => 'Replaced a RAM module.'], $this->bearer($this->learner));
    }

    public function test_a_learner_logs_a_day_against_the_workplace_outcomes_safely_and_once(): void
    {
        $this->checkIn()->assertUnprocessable()->assertJsonValidationErrors('workplace'); // no placement yet
        $this->place()->assertOk()->assertJsonPath('data.mentor_phone', '+27825550101');
        $this->assertAudited('workplace.placed');

        $view = $this->fresh()->getJson($this->url("/learn/enrolments/{$this->enrolment->id}/logbook"), $this->bearer($this->learner))->assertOk();
        $view->assertJsonPath('data.workplace.employer', 'Khanya IT Repairs')->assertJsonMissingPath('data.workplace.mentor_phone')->assertJsonCount(2, 'data.outcomes')->assertJsonPath('data.summary.min_days', 20);

        $id = (string) Str::uuid();
        $first = $this->checkIn(['client_id' => $id, 'outcomes' => [$this->codes[0], $this->codes[2], 'NOPE']])->assertCreated()->assertJsonPath('data.outcomes', [$this->codes[0]]); // only the logbook's outcomes
        $this->checkIn(['client_id' => $id, 'hours' => 3])->assertCreated()->assertJsonPath('data.id', $first->json('data.id'))->assertJsonPath('data.hours', 7.5); // resent from the phone: no change
        $this->assertAudited('workplace.checked_in');

        $this->checkIn(['day' => '2027-03-11'])->assertUnprocessable()->assertJsonValidationErrors('day');       // tomorrow
        $this->checkIn(['day' => '2027-02-20'])->assertUnprocessable()->assertJsonValidationErrors('day');       // before the placement and > 14 days
        $this->checkIn(['day' => '2027-03-09', 'hours' => 14])->assertUnprocessable()->assertJsonValidationErrors('hours');
        $this->checkIn(['day' => '2027-03-02'])->assertCreated(); // 8 days late: fine, no signal on site

        // A small photo; too big is refused.
        $entry = (string) $first->json('data.id');
        $photo = fn (UploadedFile $f) => $this->fresh()->post($this->url("/learn/logbook/{$entry}/photo"), ['photo' => $f], $this->bearer($this->learner) + ['Accept' => 'application/json']);
        $photo(UploadedFile::fake()->create('big.jpg', 300, 'image/jpeg'))->assertUnprocessable();
        $photo(UploadedFile::fake()->image('day.jpg', 640, 480)->size(90))->assertOk()->assertJsonPath('data.photo', true);
        $this->fresh()->get($this->url("/logbook/{$entry}/photo"), $this->bearer($this->learner))->assertOk();
        $this->fresh()->get($this->url("/logbook/{$entry}/photo"), $this->bearer($this->admin))->assertOk();
        [$other] = $this->enrolled();
        $this->fresh()->get($this->url("/logbook/{$entry}/photo"), $this->bearer($other) + ['Accept' => 'application/json'])->assertNotFound();

        // A confirmed day can't be changed.
        app(TenantContext::class)->runAs($this->ubuntu, fn () => LogbookEntry::query()->whereKey($entry)->update(['status' => 'confirmed']));
        $this->checkIn()->assertUnprocessable()->assertJsonValidationErrors('day');
        $staff = $this->fresh()->getJson($this->url("/enrolments/{$this->enrolment->id}/logbook"), $this->bearer($this->admin))->assertOk()
            ->assertJsonPath('data.summary.days', 2)->assertJsonPath('data.summary.confirmed_days', 1)->assertJsonPath('data.workplace.mentor_phone', '+27825550101');
        $this->assertSame([$this->codes[0] => 1], $staff->json('data.summary.outcomes'));
    }

    public function test_only_staff_place_learners_and_other_providers_see_nothing(): void
    {
        $this->fresh()->putJson($this->url("/enrolments/{$this->enrolment->id}/workplace"), ['employer' => 'X', 'mentor_name' => 'Y', 'mentor_phone' => '0825550101', 'mentor_no_email' => true, 'confirm_by' => 'link', 'starts_on' => '2027-03-01'], $this->bearer($this->learner))->assertForbidden();
        $this->fresh()->putJson($this->url("/enrolments/{$this->enrolment->id}/workplace"), ['employer' => 'X', 'mentor_name' => 'Y', 'mentor_phone' => '0825550101', 'confirm_by' => 'account', 'starts_on' => '2027-03-01'], $this->bearer($this->admin))
            ->assertUnprocessable()->assertJsonValidationErrors('mentor_user_id');
        $this->place()->assertOk();
        [, $lebone] = $this->person($this->lebone, 'tp_admin');
        $this->fresh()->getJson($this->url("/enrolments/{$this->enrolment->id}/logbook", 'lebone.simuwork.test'), $this->bearer($lebone))->assertNotFound();
    }

    public function test_the_mentor_confirms_days_by_link_and_phone_code_and_the_statement_lists_them(): void
    {
        $this->place()->assertOk();
        $a = $this->checkIn(['day' => '2027-03-09'])->assertCreated()->json('data.id');
        $b = $this->checkIn(['day' => '2027-03-10', 'outcomes' => [$this->codes[1]]])->assertCreated()->json('data.id');

        $token = null;
        Log::listen(function ($m) use (&$token): void {
            if (preg_match('#/m/([A-Za-z0-9]{40})#', (string) ($m->context['text'] ?? ''), $hit) === 1) {
                $token = $hit[1];
            }
        });
        $this->fresh()->postJson($this->url("/enrolments/{$this->enrolment->id}/workplace/mentor-link"), [], $this->bearer($this->admin))->assertOk()->assertJsonPath('data.channel', 'log');
        $this->assertAudited('workplace.mentor_link_sent');
        $this->assertNotNull($token);

        $this->fresh()->getJson($this->url("/mentor/{$token}"))->assertOk()->assertJsonPath('data.employer', 'Khanya IT Repairs')->assertJsonPath('data.phone_hint', '••• 101')->assertJsonMissingPath('data.mentor_phone');
        $this->fresh()->getJson($this->url("/mentor/{$token}/days"))->assertUnauthorized(); // a forwarded link is not enough
        $this->fresh()->postJson($this->url("/mentor/{$token}/code"))->assertOk();
        $code = end($this->sentCodes['+27825550101']);
        $this->fresh()->postJson($this->url("/mentor/{$token}/verify"), ['code' => $code === '000000' ? '111111' : '000000'])->assertUnprocessable();
        $session = (string) $this->fresh()->postJson($this->url("/mentor/{$token}/verify"), ['code' => $code])->assertOk()->json('data.session');
        $h = ['X-Mentor-Session' => $session];
        $this->fresh()->getJson($this->url("/mentor/{$token}/days"), $h)->assertOk()->assertJsonCount(2, 'data.days')->assertJsonPath('data.days.0.learner', 'Sipho Ndlovu');

        $this->fresh()->postJson($this->url("/mentor/{$token}/days"), ['decisions' => [['id' => $b, 'action' => 'query']]], $h)->assertUnprocessable()->assertJsonValidationErrors('note');
        $this->fresh()->postJson($this->url("/mentor/{$token}/days"), ['decisions' => [['id' => $a, 'action' => 'confirm'], ['id' => $b, 'action' => 'query', 'note' => 'You left at 12.']]], $h)
            ->assertOk()->assertJsonPath('data.confirmed', 1)->assertJsonPath('data.queried', 1);
        $this->assertAudited('workplace.day_confirmed');
        $this->fresh()->postJson($this->url("/mentor/{$token}/days"), ['decisions' => [['id' => $a, 'action' => 'query', 'note' => 'x']]], $h)->assertOk()->assertJsonPath('data.queried', 0); // decided days stay decided

        // SF-4b: the mentor signs the Statement of Work Experience (it covers the days confirmed so far).
        $this->fresh()->getJson($this->url("/mentor/{$token}/days"), $h)->assertOk()->assertJsonPath('data.statements.0.confirmed_days', 1)->assertJsonPath('data.statements.0.signed_at', null);
        $this->fresh()->postJson($this->url("/mentor/{$token}/statement"), ['name' => 'x'], $h)->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->fresh()->postJson($this->url("/mentor/{$token}/statement"), ['name' => 'Lerato Dube'])->assertUnauthorized();
        // Varad, 30 Dec 2026: only the mentor's own name signs.
        $this->fresh()->postJson($this->url("/mentor/{$token}/statement"), ['name' => 'Lerato Dube'], $h)->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->fresh()->getJson($this->url("/mentor/{$token}/days"), $h)->assertOk()->assertJsonPath('data.statements.0.sign_as', 'Thabo Mokoena');
        $this->fresh()->postJson($this->url("/mentor/{$token}/statement"), ['name' => ' Thabo   Mokoena '], $h)->assertOk()->assertJsonPath('data.statements.0.signed_days', 1);
        $this->assertAudited('workplace.statement_signed_by_mentor');

        // The learner fixes the queried day; a new link replaces the old one.
        $this->checkIn(['day' => '2027-03-10', 'hours' => 4])->assertCreated()->assertJsonPath('data.status', 'submitted');
        $old = $token;
        $this->fresh()->postJson($this->url("/enrolments/{$this->enrolment->id}/workplace/mentor-link"), [], $this->bearer($this->admin))->assertOk();
        $this->assertNotSame($old, $token);
        $this->fresh()->getJson($this->url("/mentor/{$old}"))->assertNotFound();

        $pdf = $this->fresh()->get($this->url("/enrolments/{$this->enrolment->id}/work-experience"), $this->bearer($this->learner))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', (string) $pdf->getContent());
        $file = (string) tempnam(sys_get_temp_dir(), 'swe');
        file_put_contents($file, (string) $pdf->getContent());
        $text = (string) preg_replace('/\s+/', ' ', Process::run(['pdftotext', $file, '-'])->output());
        foreach (['HOURS', 'Workplace mentor: Thabo Mokoena', 'covering 1 confirmed days', 'DOC-'] as $want) {
            $this->assertStringContainsString($want, $text);
        }
        $this->assertAudited('workplace.statement_issued');
        [$other] = $this->enrolled();
        $this->fresh()->get($this->url("/enrolments/{$this->enrolment->id}/work-experience"), $this->bearer($other) + ['Accept' => 'application/json'])->assertNotFound();
    }

    public function test_the_mentor_confirms_only_the_tasks_seen_and_the_learner_hears_of_asks_on_the_bell(): void
    {
        $this->place()->assertOk();
        $a = $this->checkIn(['day' => '2027-03-09', 'outcomes' => [$this->codes[0], $this->codes[1]]])->assertCreated()->json('data.id');
        $b = $this->checkIn(['day' => '2027-03-10'])->assertCreated()->json('data.id');
        $token = null;
        Log::listen(function ($m) use (&$token): void {
            if (preg_match('#/m/([A-Za-z0-9]{40})#', (string) ($m->context['text'] ?? ''), $hit) === 1) {
                $token = $hit[1];
            }
        });
        $this->fresh()->postJson($this->url("/enrolments/{$this->enrolment->id}/workplace/mentor-link"), [], $this->bearer($this->admin))->assertOk();
        $this->fresh()->postJson($this->url("/mentor/{$token}/code"))->assertOk();
        $session = (string) $this->fresh()->postJson($this->url("/mentor/{$token}/verify"), ['code' => end($this->sentCodes['+27825550101'])])->assertOk()->json('data.session');
        $h = ['X-Mentor-Session' => $session];
        $this->fresh()->getJson($this->url("/mentor/{$token}/days"), $h)->assertOk()->assertJsonPath('data.days.0.outcome_items.1.code', $this->codes[1]);

        // No task ticked: refused. One of two: confirmed with that one only, and the learner is told.
        $this->fresh()->postJson($this->url("/mentor/{$token}/days"), ['decisions' => [['id' => $a, 'action' => 'confirm', 'outcomes' => []]]], $h)->assertUnprocessable()->assertJsonValidationErrors('outcomes');
        $this->fresh()->postJson($this->url("/mentor/{$token}/days"), ['decisions' => [['id' => $a, 'action' => 'confirm', 'outcomes' => [$this->codes[0], 'NOT-MINE']], ['id' => $b, 'action' => 'query', 'note' => 'You left at 12.']]], $h)
            ->assertOk()->assertJsonPath('data.confirmed', 1)->assertJsonPath('data.queried', 1);
        $entry = app(TenantContext::class)->runAs($this->ubuntu, fn () => LogbookEntry::query()->findOrFail($a));
        $this->assertSame([$this->codes[0]], $entry->outcomes);
        $this->assertSame('Confirmed without 1 task I did not see.', $entry->mentor_note);
        $bell = app(TenantContext::class)->runAs($this->ubuntu, fn () => LearnerMessage::query()->where('enrolment_id', $this->enrolment->id)->orderBy('created_at')->pluck('body')->all());
        $this->assertCount(1, array_filter($bell, fn (string $m) => str_contains($m, 'not every task you listed')));
        $this->assertCount(1, array_filter($bell, fn (string $m) => str_contains($m, 'Your mentor asked about your workday of 10 Mar: "You left at 12."')));
        // Varad, 31 Dec 2026: the bell knows what each message is about; the learner sees the tasks not confirmed.
        $kinds = app(TenantContext::class)->runAs($this->ubuntu, fn () => LearnerMessage::query()->where('enrolment_id', $this->enrolment->id)->pluck('kind')->all());
        $this->assertContains('workplace_queried', $kinds);
        $this->assertContains('workplace_part_confirmed', $kinds);
        $this->fresh()->getJson($this->url('/learn/messages'), $this->bearer($this->learner))->assertOk()->assertJsonPath('data.items.0.kind', fn ($k) => in_array($k, ['workplace_queried', 'workplace_part_confirmed', 'workplace_placed'], true));
        $mine = $this->fresh()->getJson($this->url("/learn/enrolments/{$this->enrolment->id}/logbook"), $this->bearer($this->learner))->assertOk()->json('data.entries');
        $day = collect($mine)->firstWhere('id', $a);
        $this->assertSame([$this->codes[1]], $day['mentor_removed']);

        // She sends the task again: the day waits for the mentor with both tasks. A second send is refused.
        $this->fresh()->postJson($this->url("/learn/logbook/{$a}/resend"), [], $this->bearer($this->learner))->assertOk()
            ->assertJsonPath('data.status', 'submitted')->assertJsonPath('data.outcomes', [$this->codes[0], $this->codes[1]])->assertJsonPath('data.mentor_removed', []);
        $this->fresh()->postJson($this->url("/learn/logbook/{$a}/resend"), [], $this->bearer($this->learner))->assertUnprocessable();
        // Nobody else's day: another learner gets 404.
        [$other] = $this->enrolled();
        $this->fresh()->postJson($this->url("/learn/logbook/{$b}/resend"), [], $this->bearer($other))->assertNotFound();
    }

    public function test_a_mentor_with_an_account_confirms_only_their_learners_days(): void
    {
        [$mentor, $mentorToken] = $this->person($this->ubuntu, 'assessor');
        $this->fresh()->putJson($this->url("/enrolments/{$this->enrolment->id}/workplace"), ['employer' => 'Khanya IT Repairs', 'mentor_name' => 'Thabo', 'mentor_phone' => '0825550101', 'confirm_by' => 'account', 'mentor_user_id' => $mentor->id, 'starts_on' => '2027-03-01'], $this->bearer($this->admin))->assertOk();
        $id = $this->checkIn()->assertCreated()->json('data.id');
        $this->fresh()->postJson($this->url("/enrolments/{$this->enrolment->id}/workplace/mentor-link"), [], $this->bearer($this->admin))->assertUnprocessable(); // account mode: no link
        [, $otherMentor] = $this->person($this->ubuntu, 'assessor');
        $this->fresh()->getJson($this->url('/mentor-days'), $this->bearer($otherMentor))->assertOk()->assertJsonCount(0, 'data.days');
        $this->fresh()->postJson($this->url('/mentor-days'), ['decisions' => [['id' => $id, 'action' => 'confirm']]], $this->bearer($otherMentor))->assertOk()->assertJsonPath('data.confirmed', 0);
        $this->fresh()->getJson($this->url('/mentor-days'), $this->bearer($mentorToken))->assertOk()->assertJsonCount(1, 'data.days');
        $this->fresh()->postJson($this->url('/mentor-days'), ['decisions' => [['id' => $id, 'action' => 'confirm']]], $this->bearer($mentorToken))->assertOk()->assertJsonPath('data.confirmed', 1);
        $this->fresh()->getJson($this->url("/learn/enrolments/{$this->enrolment->id}/logbook"), $this->bearer($this->learner))->assertJsonPath('data.entries.0.status', 'confirmed');
    }

    public function test_photo_storage_is_capped_and_old_evidence_is_deleted_on_time(): void
    {
        $this->place()->assertOk();
        $entry = (string) $this->checkIn()->assertCreated()->json('data.id');
        config(['evidence.quota_mb' => 1]);
        $other = (string) $this->checkIn(['day' => '2027-03-09'])->assertCreated()->json('data.id');
        app(TenantContext::class)->runAs($this->ubuntu, fn () => LogbookEntry::query()->whereKey($other)->update(['photo_bytes' => 1024 * 1024 - 10 * 1024])); // another day's photos nearly fill it
        $this->fresh()->post($this->url("/learn/logbook/{$entry}/photo"), ['photo' => UploadedFile::fake()->image('d.jpg', 640, 480)->size(90)], $this->bearer($this->learner) + ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonPath('errors.photo.0', 'Your training provider’s photo storage is full. Ask them to contact support.');
        $this->fresh()->getJson($this->url('/academy/assessment'), $this->bearer($this->admin))->assertJsonPath('data.storage.quota_bytes', 1024 * 1024);

        // Five years after the learner finishes, logbook photos go; the days stay.
        config(['evidence.quota_mb' => 5120]);
        app(TenantContext::class)->runAs($this->ubuntu, fn () => LogbookEntry::query()->whereKey($other)->update(['photo_bytes' => null]));
        $this->fresh()->post($this->url("/learn/logbook/{$entry}/photo"), ['photo' => UploadedFile::fake()->image('d.jpg', 640, 480)->size(90)], $this->bearer($this->learner) + ['Accept' => 'application/json'])->assertOk();
        $path = (string) app(TenantContext::class)->runAs($this->ubuntu, fn () => LogbookEntry::query()->findOrFail($entry)->photo_path);
        Storage::disk('local')->assertExists($path);
        app(TenantContext::class)->runAs($this->ubuntu, fn () => $this->enrolment->forceFill(['status' => 'completed', 'ended_at' => '2027-06-30 12:00:00'])->save());
        Carbon::setTestNow('2031-06-01 09:00:00');
        $this->artisan('learning:daily')->assertSuccessful();
        Storage::disk('local')->assertExists($path); // not yet five years
        Carbon::setTestNow('2032-07-01 09:00:00');
        $this->artisan('learning:daily')->assertSuccessful();
        Storage::disk('local')->assertMissing($path);
        $after = app(TenantContext::class)->runAs($this->ubuntu, fn () => LogbookEntry::query()->findOrFail($entry));
        $this->assertNull($after->photo_path);
        $this->assertSame(7.5, $after->hours);
    }

    public function test_mentor1_the_link_and_the_code_also_go_to_the_mentors_email(): void
    {
        $body = ['employer' => 'Khanya IT Repairs', 'mentor_name' => 'Thabo Mokoena', 'mentor_phone' => '082 555 0101', 'confirm_by' => 'link', 'starts_on' => '2027-03-01'];
        $url = $this->url("/enrolments/{$this->enrolment->id}/workplace");
        // Email is required for a link mentor, unless the provider ticks "no email".
        $this->fresh()->putJson($url, $body, $this->bearer($this->admin))->assertUnprocessable()->assertJsonValidationErrors('mentor_email');
        $this->fresh()->putJson($url, $body + ['mentor_email' => 'not an email'], $this->bearer($this->admin))->assertUnprocessable()->assertJsonValidationErrors('mentor_email');
        $this->fresh()->putJson($url, $body + ['mentor_email' => ' Thabo@Khanya.example '], $this->bearer($this->admin))->assertOk()
            ->assertJsonPath('data.mentor_email', 'thabo@khanya.example')->assertJsonPath('data.mentor_no_email', false);
        $this->checkIn(['day' => '2027-03-09'])->assertCreated();

        Notification::fake();
        $this->fresh()->postJson($this->url("/enrolments/{$this->enrolment->id}/workplace/mentor-link"), [], $this->bearer($this->admin))->assertOk()->assertJsonPath('data.channel', 'log+email');
        $token = null;
        Notification::assertSentOnDemand(MentorLinkMail::class, function (MentorLinkMail $n, array $channels, object $notifiable) use (&$token): bool {
            preg_match('#/m/([A-Za-z0-9]{40})#', $n->url, $hit);
            $token = $hit[1] ?? null;

            return $notifiable->routes['mail'] === 'thabo@khanya.example' && $n->firstName !== '' && ! str_contains($n->url, 'Dube');
        });
        $this->assertNotNull($token);
        $this->fresh()->getJson($this->url("/mentor/{$token}"))->assertOk()->assertJsonPath('data.phone_hint', '••• 101 and t•••@khanya.example');

        // The code goes to the email too, and that code opens the days.
        $this->fresh()->postJson($this->url("/mentor/{$token}/code"))->assertOk();
        $code = null;
        Notification::assertSentOnDemand(EmailCode::class, function (EmailCode $n, array $channels, object $notifiable) use (&$code): bool {
            $code = $n->code;

            return $notifiable->routes['mail'] === 'thabo@khanya.example';
        });
        $this->fresh()->postJson($this->url("/mentor/{$token}/verify"), ['code' => $code])->assertOk()->assertJsonStructure(['data' => ['session']]);

        // "No email" clears it: cell only again.
        $this->fresh()->putJson($url, $body + ['mentor_email' => 'thabo@khanya.example', 'mentor_no_email' => true], $this->bearer($this->admin))->assertOk()
            ->assertJsonPath('data.mentor_email', null)->assertJsonPath('data.mentor_no_email', true);
    }

    public function test_the_placed_learner_is_told_and_always_finds_the_logbook(): void
    {
        // A programme with no logbook task yet (e.g. a unit-standard curriculum).
        AssessmentTask::query()->where('kind', 'logbook')->update(['status' => 'retired']);
        $items = fn () => collect($this->fresh()->getJson($this->url("/learn/enrolments/{$this->enrolment->id}/assessments"), $this->bearer($this->learner))->assertOk()->json('data'));
        $this->assertNull($items()->firstWhere('kind', 'logbook')); // not placed: nothing to show
        $this->place()->assertOk();
        $item = $items()->firstWhere('kind', 'logbook');
        $this->assertSame(['workplace', 'Workplace logbook'], [$item['id'], $item['title']]);
        $this->fresh()->getJson($this->url("/learn/enrolments/{$this->enrolment->id}/logbook"), $this->bearer($this->learner))->assertOk();
        // The learner gets a message naming the company and the mentor, once (not again on a small edit).
        $messages = fn () => collect($this->fresh()->getJson($this->url('/learn/messages'), $this->bearer($this->learner))->assertOk()->json('data.items'))->pluck('body')->filter(fn ($b) => str_contains((string) $b, 'You are placed at'));
        $this->assertCount(1, $messages());
        $this->assertStringContainsString('Khanya IT Repairs', (string) $messages()->first());
        $this->assertStringContainsString('Workplace logbook', (string) $messages()->first());
        $this->place()->assertOk();
        $this->assertCount(1, $messages());
    }

    public function test_the_test_outbox_keeps_what_would_be_sent_on_a_test_server_only(): void
    {
        $url = $this->url("/enrolments/{$this->enrolment->id}/workplace");
        $this->fresh()->putJson($url, ['employer' => 'Khanya IT Repairs', 'mentor_name' => 'Thabo Mokoena', 'mentor_phone' => '082 555 0101', 'confirm_by' => 'link', 'starts_on' => '2027-03-01', 'mentor_email' => 'thabo@khanya.example'], $this->bearer($this->admin))->assertOk();
        $this->checkIn(['day' => '2027-03-09'])->assertCreated();

        // A live server: nothing kept, and the page answers 404.
        config(['identity.test_outbox' => false, 'identity.otp.test_code' => null, 'mail.default' => 'log']);
        $this->fresh()->postJson($this->url("/enrolments/{$this->enrolment->id}/workplace/mentor-link"), [], $this->bearer($this->admin))->assertOk();
        $this->fresh()->getJson($this->url('/test-outbox'), $this->bearer($this->admin))->assertNotFound();

        // A test server: the SMS and the email with the mentor's link are there for the tester.
        config(['identity.test_outbox' => true]);
        $this->fresh()->postJson($this->url("/enrolments/{$this->enrolment->id}/workplace/mentor-link"), [], $this->bearer($this->admin))->assertOk();
        $items = collect($this->fresh()->getJson($this->url('/test-outbox'), $this->bearer($this->admin))->assertOk()->json('data'));
        $this->assertSame(['email', 'sms'], $items->pluck('channel')->sort()->values()->all());
        $email = $items->firstWhere('channel', 'email');
        $this->assertSame('thabo@khanya.example', $email['to']);
        $this->assertMatchesRegularExpression('#/m/[A-Za-z0-9]{40}#', $email['body']);
        $this->assertStringNotContainsString('## ', $email['body']); // readable: no Markdown marks
        $this->assertStringNotContainsString('](', $email['body']); // each link once, plain
        $this->assertMatchesRegularExpression('#/m/[A-Za-z0-9]{40}#', $items->firstWhere('channel', 'sms')['body']);
        $this->fresh()->getJson($this->url('/test-outbox'), $this->bearer($this->learner))->assertForbidden(); // staff only
    }

    public function test_saving_a_link_mentor_sends_the_link_at_once_and_again_only_when_the_contact_changes(): void
    {
        $url = $this->url("/enrolments/{$this->enrolment->id}/workplace");
        $body = ['employer' => 'Khanya IT Repairs', 'mentor_name' => 'Thabo Mokoena', 'mentor_phone' => '082 555 0101', 'confirm_by' => 'link', 'starts_on' => '2027-03-01', 'mentor_email' => 'thabo@khanya.example'];
        $this->fresh()->putJson($url, $body, $this->bearer($this->admin))->assertOk()->assertJsonPath('data.mentor_link_sent', fn ($c) => is_string($c) && str_contains($c, 'email'));
        $this->fresh()->putJson($url, ['site' => 'Umhlanga'] + $body, $this->bearer($this->admin))->assertOk()->assertJsonPath('data.mentor_link_sent', null); // nothing about the mentor changed
        $this->fresh()->putJson($url, ['mentor_email' => 'thabo.m@khanya.example'] + $body, $this->bearer($this->admin))->assertOk()->assertJsonPath('data.mentor_link_sent', fn ($c) => is_string($c));
    }
}
