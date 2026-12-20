<?php

declare(strict_types=1);

namespace Tests\Feature\Documents;

use App\Learners\IdNumbers;
use App\Models\Centre;
use App\Models\Cohort;
use App\Models\Contract;
use App\Models\Enrolment;
use App\Models\InductionRecord;
use App\Models\Learner;
use App\Models\LicencePool;
use App\Models\LogbookEntry;
use App\Models\MentorLink;
use App\Models\Package;
use App\Models\SignatureReminder;
use App\Models\SignatureRequest;
use App\Models\Workplace;
use App\Programmes\GuideImporter;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Feature\Access\AccessTestCase;

/** SF-4e-1: every signature a learner's file needs, reminders to whoever owes one, and the printed trail. */
final class SignatureTrailTest extends AccessTestCase
{
    private string $admin;

    private string $cohort;

    /** @var list<string> */
    private array $enrolments = [];

    private string $employerRequest;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        app(GuideImporter::class)->import(publish: true);
        app(TenantContext::class)->clear();
        [, $this->admin] = $this->person($this->ubuntu, 'tp_admin');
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
            [$thandiwe, $sipho] = $this->enrolments;
            // Thandiwe: contract signed by her, employer still to sign; a placement that ended with two confirmed days, unsigned.
            $contract = Contract::query()->create(['enrolment_id' => $thandiwe, 'status' => 'signing', 'kinds' => ['learner_agreement']]);
            SignatureRequest::query()->create(['contract_id' => $contract->id, 'role' => 'learner', 'name' => 'Thandiwe Mokoena', 'phone' => '0825550101', 'token_hash' => hash('sha256', 'a'),
                'status' => 'signed', 'signed_name' => 'Thandiwe Mokoena', 'signed_at' => now()->subDay(), 'expires_at' => now()->addMonth(), 'sent_at' => now()->subDays(2)]);
            $this->employerRequest = SignatureRequest::query()->create(['contract_id' => $contract->id, 'role' => 'employer', 'name' => 'Lerato Dube', 'phone' => '0825550199', 'token_hash' => hash('sha256', 'b'),
                'status' => 'pending', 'expires_at' => now()->addMonth(), 'sent_at' => now()->subDays(2)])->id;
            $w = Workplace::query()->create(['enrolment_id' => $thandiwe, 'employer' => 'Fixit Repairs', 'mentor_name' => 'Lerato Dube', 'mentor_phone' => '0825550199', 'confirm_by' => 'link',
                'starts_on' => now()->subMonth()->toDateString(), 'ends_on' => now()->subDay()->toDateString()]);
            foreach ([3, 2] as $ago) {
                LogbookEntry::query()->create(['enrolment_id' => $thandiwe, 'workplace_id' => $w->id, 'client_id' => (string) Str::uuid(), 'day' => now()->subDays($ago)->toDateString(), 'hours' => 8, 'outcomes' => [], 'status' => 'confirmed']);
            }
            // Sipho: signed his induction; the academy has not countersigned.
            InductionRecord::query()->create(['enrolment_id' => $sipho, 'items' => [['text' => 'Rules', 'ticked' => true]], 'learner_name' => 'Sipho Ndlovu', 'learner_signed_at' => now()]);

            return $cohort->id;
        });
    }

    public function test_the_trail_shows_every_signature_and_who_still_owes_one(): void
    {
        $h = $this->bearer($this->admin);
        $state = $this->fresh()->getJson($this->url("/cohorts/{$this->cohort}/signatures"), $h)->assertOk()->json('data');
        $rows = collect($state['learners'])->keyBy('learner');
        $t = collect($rows['Thandiwe Mokoena']['items'])->keyBy('key');
        $this->assertSame(['signed', 'link'], [$t['contract:learner']['state'], $t['contract:learner']['via']]);
        $this->assertSame(['waiting', true], [$t['contract:employer']['state'], $t['contract:employer']['can_remind']]);
        $this->assertSame('na', $t['contract:provider']['state']);
        $this->assertSame(['waiting', true], [$t['induction']['state'], $t['induction']['can_remind']]);
        $this->assertSame('not_started', $t['countersign']['state']);
        $this->assertSame(['waiting', 2, 'Lerato Dube'], [$t['statement']['state'], $t['statement']['days'], $t['statement']['who']]);
        $this->assertSame('not_started', $t['letter']['state']);
        $this->assertSame(3, $rows['Thandiwe Mokoena']['missing']);

        $s = collect($rows['Sipho Ndlovu']['items'])->keyBy('key');
        $this->assertSame(['signed', 'Sipho Ndlovu'], [$s['induction']['state'], $s['induction']['name']]);
        $this->assertSame(['waiting', false], [$s['countersign']['state'], $s['countersign']['can_remind']]); // the academy's own task
        $this->assertSame('na', $s['statement']['state']);
        $this->assertSame('not_started', $s['contract:learner']['state']);

        $this->fresh()->getJson($this->url("/cohorts/{$this->cohort}/signatures"))->assertUnauthorized();

        // Issuing the acceptance letter signs it for the academy.
        $this->fresh()->postJson($this->url("/enrolments/{$this->enrolments[1]}/acceptance-letter"), [], $h)->assertOk();
        $state = $this->fresh()->getJson($this->url("/cohorts/{$this->cohort}/signatures"), $h)->json('data');
        $s = collect(collect($state['learners'])->firstWhere('learner', 'Sipho Ndlovu')['items'])->keyBy('key');
        $this->assertSame(['signed', 'issued'], [$s['letter']['state'], $s['letter']['via']]);
    }

    public function test_staff_remind_whoever_owes_a_signature_once_a_day(): void
    {
        $h = $this->bearer($this->admin);
        [$thandiwe, $sipho] = $this->enrolments;
        $url = $this->url("/cohorts/{$this->cohort}/signatures/remind");
        $this->fresh()->postJson($url, ['enrolment_id' => $thandiwe, 'item' => 'induction'], $h)->assertOk()->assertJsonPath('data.channel', 'log');
        $this->fresh()->postJson($url, ['enrolment_id' => $thandiwe, 'item' => 'induction'], $h)->assertUnprocessable()->assertJsonValidationErrors('item');
        $this->assertAudited('signatures.reminded');

        $this->fresh()->postJson($url, ['enrolment_id' => $thandiwe, 'item' => 'statement'], $h)->assertOk();
        $this->assertSame(1, app(TenantContext::class)->runAs($this->ubuntu, fn () => MentorLink::query()->count()));
        $this->assertAudited('workplace.mentor_link_sent');

        $before = app(TenantContext::class)->runAs($this->ubuntu, fn () => SignatureRequest::query()->findOrFail($this->employerRequest)->token_hash);
        $this->fresh()->postJson($url, ['enrolment_id' => $thandiwe, 'item' => 'contract:employer'], $h)->assertOk();
        $this->assertNotSame($before, app(TenantContext::class)->runAs($this->ubuntu, fn () => SignatureRequest::query()->findOrFail($this->employerRequest)->token_hash));

        $this->fresh()->postJson($url, ['enrolment_id' => $sipho, 'item' => 'induction'], $h)->assertUnprocessable(); // already signed
        $this->fresh()->postJson($url, ['enrolment_id' => $sipho, 'item' => 'countersign'], $h)->assertUnprocessable(); // staff countersign themselves
        $this->fresh()->postJson($url, ['enrolment_id' => $sipho, 'item' => 'nonsense'], $h)->assertUnprocessable();

        $state = $this->fresh()->getJson($this->url("/cohorts/{$this->cohort}/signatures"), $h)->json('data');
        $t = collect(collect($state['learners'])->firstWhere('learner', 'Thandiwe Mokoena')['items'])->keyBy('key');
        $this->assertNotNull($t['induction']['reminded_at']);
        $this->assertSame(1, $t['statement']['reminders']);
    }

    public function test_automatic_reminders_go_weekly_and_stop_after_four(): void
    {
        $this->travel(4)->days(); // the induction is now three days overdue
        $this->artisan('projects:remind')->assertSuccessful();
        $count = fn (string $item) => app(TenantContext::class)->runAs($this->ubuntu, fn () => SignatureReminder::query()->where('item', $item)->where('automatic', true)->count());
        $this->assertSame([1, 1, 0], [$count('induction'), $count('statement'), $count('contract:employer')]); // the contract link is only 6 days old

        $this->artisan('projects:remind')->assertSuccessful(); // the same week: nothing new
        $this->assertSame(1, $count('induction'));

        foreach (range(1, 5) as $week) {
            $this->travel(8)->days();
            $this->artisan('projects:remind')->assertSuccessful();
        }
        $this->assertSame([4, 4], [$count('induction'), $count('statement')]);
        $this->assertGreaterThan(0, $count('contract:employer'));
        $this->assertSame(0, app(TenantContext::class)->runAs($this->ubuntu, fn () => SignatureReminder::query()->where('enrolment_id', $this->enrolments[1])->count()));
    }

    public function test_the_printed_trail_is_on_the_letterhead(): void
    {
        $pdf = (string) $this->fresh()->get($this->url("/cohorts/{$this->cohort}/signatures.pdf"), $this->bearer($this->admin))->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent();
        $file = tempnam(sys_get_temp_dir(), 'trail');
        file_put_contents($file, $pdf);
        $text = (string) preg_replace('/\s+/', ' ', Process::run(['pdftotext', $file, '-'])->output());
        @unlink($file);
        foreach (['Signature trail', 'Thandiwe Mokoena', 'Statement of Work', 'Waiting', 'Signing link', 'Developed and Maintained by Mayura Consultancy Services'] as $want) {
            $this->assertStringContainsString($want, $text);
        }
        $this->assertAudited('signatures.trail_printed');
    }
}
