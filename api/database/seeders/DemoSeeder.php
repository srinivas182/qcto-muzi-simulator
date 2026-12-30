<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Billing\LicenceOrders;
use App\Billing\Payments;
use App\Cohorts\Cohorts;
use App\Cohorts\Enrolments;
use App\Content\ContentWave;
use App\Identity\ConsentService;
use App\Identity\PhoneNumber;
use App\Learners\IdNumbers;
use App\Learners\LearnerDirectory;
use App\Learning\ActivityCatalogue;
use App\Learning\LessonContent;
use App\Learning\ScenarioContent;
use App\Models\Activity;
use App\Models\Application;
use App\Models\AssessmentTask;
use App\Models\AttendanceMark;
use App\Models\AttendanceSession;
use App\Models\BillingSetting;
use App\Models\Centre;
use App\Models\Cohort;
use App\Models\Enrolment;
use App\Models\Learner;
use App\Models\LicencePool;
use App\Models\OutcomeCoverage;
use App\Models\Package;
use App\Models\Programme;
use App\Models\ProgrammeVersion;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Platform\DemoGuard;
use App\Programmes\GuideImporter;
use App\Sites\Applications;
use App\Sites\ProviderSite;
use App\Tenancy\DomainService;
use App\Tenancy\TenantContext;
use Database\Seeders\Demo\Simulators;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Demo data for local development and prospect demos (never production):
 *   php artisan db:seed --class=DemoSeeder
 * One provider (ubuntu.<platform domain>) with a person for each role, and HQ staff.
 * Every account's password is config('app.demo_password'): "demo-password-2026" locally; on a demo server,
 * the private DEMO_PASSWORD that deploy.sh install --demo generated.
 */
final class DemoSeeder extends Seeder
{
    /** The password published in the docs: fine on a laptop, never on a server on the internet. */
    public const PUBLIC_PASSWORD = 'demo-password-2026';

    public function run(TenantContext $context, DomainService $domains, ConsentService $consents): void
    {
        if (! DemoGuard::allowed()) {
            throw new RuntimeException('DemoSeeder must not run in production (except live story runs: STORY_RUNS=true with a private DEMO_PASSWORD).');
        }

        $context->runAs(null, function () use ($context, $domains, $consents): void {
            $tenant = Tenant::query()->firstOrCreate(['slug' => 'ubuntu'], ['name' => 'Ubuntu Skills Academy', 'status' => 'active']);
            $tenant->forceFill([
                'legal_name' => 'Ubuntu Skills Academy (Pty) Ltd', 'registration_number' => '2019/482113/07', 'vat_number' => '4710283456',
                'accreditation_number' => 'SDP0712/24-00321', 'accreditation_expires_at' => now()->addDays(45)->toDateString(),
                'contact_email' => 'hello@ubuntu.demo', 'contact_phone' => '+27 31 555 0142', 'billing_email' => 'accounts@ubuntu.demo',
                'address' => ['line1' => '14 Anton Lembede St', 'city' => 'Durban', 'province' => 'KwaZulu-Natal', 'postal_code' => '4001'],
            ])->save();
            if (! $tenant->domains()->exists()) {
                $domains->createSubdomain($tenant);
            }

            $people = [
                'tp_admin' => ['Nomsa Dlamini', 'admin@ubuntu.demo'],
                'centre_manager' => ['Pieter van Wyk', 'centre@ubuntu.demo'],
                'facilitator' => ['Lerato Mokoena', 'facilitator@ubuntu.demo'],
                'assessor' => ['Sibusiso Nkosi', 'assessor@ubuntu.demo'],
                'moderator' => ['Ayesha Patel', 'moderator@ubuntu.demo'],
                'learner' => ['Thandiwe Khumalo', 'learner@ubuntu.demo'],
                'qcto_reviewer' => ['Johan Botha', 'qcto@ubuntu.demo'],
            ];

            $context->runAs($tenant, function () use ($tenant, $people, $consents): void {
                foreach ($people as $roleKey => [$name, $email]) {
                    $user = User::query()->firstOrCreate(['email' => $email], ['name' => $name, 'password' => (string) config('app.demo_password'), 'email_verified_at' => now()]);
                    $role = Role::query()->where('key', $roleKey)->firstOrFail();
                    $user->roles()->syncWithoutDetaching([$role->id => ['tenant_id' => $tenant->id]]);
                    foreach (array_keys($consents->current()) as $purpose) {
                        $consents->record($user, $purpose, true);
                    }
                }
            });

            $hq = [
                'super_admin' => ['Srini (HQ)', 'srini@hq.demo'],
                'support_finance' => ['Thabo Molefe', 'support@hq.demo'],
                'content_manager' => ['Zanele Mthembu', 'content@hq.demo'],
            ];
            foreach ($hq as $roleKey => [$name, $email]) {
                $user = User::query()->whereNull('tenant_id')->firstOrCreate(['email' => $email, 'tenant_id' => null], ['name' => $name, 'password' => (string) config('app.demo_password'), 'email_verified_at' => now()]);
                $role = Role::query()->whereNull('tenant_id')->where('key', $roleKey)->firstOrFail();
                $user->roles()->syncWithoutDetaching([$role->id => ['tenant_id' => null]]);
            }
        }, platform: true);

        app(GuideImporter::class)->import(null, publish: true);
        $this->demoCoverage();
        $this->demoPackages();
        $this->demoBilling($context);
        $this->demoActivities($context);
        $this->demoAssessment($context);
        $this->demoSimulators($context);
        app(ContentWave::class)->load(); // CW1: Technical Support and Cellphone Repair to full coverage (drafts for SME review)
        $this->demoLearners($context);
        $this->demoCohort($context);
        $this->demoAttendance($context);
        $this->demoWebsite($context);

        $this->command?->info(config('app.demo_password') === self::PUBLIC_PASSWORD
            ? 'Demo ready. Password for every account: '.self::PUBLIC_PASSWORD
            : 'Demo ready. Password for every account: DEMO_PASSWORD in .env.production.');
    }

    /** Placeholder seller details, a paid 60-seat licence and an unpaid monthly order for Ubuntu. */
    private function demoBilling(TenantContext $context): void
    {
        BillingSetting::current()->update([
            'seller_name' => 'SimuWork Demo (Pty) Ltd', 'registration_number' => '2026/000000/07', 'vat_number' => '4000000000',
            'address' => ['line1' => '1 Demo Street', 'city' => 'Johannesburg', 'province' => 'Gauteng', 'postal_code' => '2001'],
            'email' => 'accounts@simuwork.demo', 'bank' => ['bank' => 'Demo Bank', 'account_name' => 'SimuWork Demo (Pty) Ltd', 'account_number' => '1234567890', 'branch_code' => '250655', 'account_type' => 'Cheque'],
        ]);
        $tenant = Tenant::query()->where('slug', 'ubuntu')->firstOrFail();
        if ($context->runAs($tenant, fn () => LicencePool::query()->exists())) {
            return;
        }
        $hq = $context->runAs(null, fn () => User::query()->whereNull('tenant_id')->where('email', 'srini@hq.demo')->firstOrFail(), platform: true);
        $admin = $context->runAs($tenant, fn () => User::query()->where('email', 'admin@ubuntu.demo')->firstOrFail());
        $context->runAs($tenant, function () use ($tenant, $admin, $hq): void {
            $orders = app(LicenceOrders::class);
            // demoSeed: on a live server HQ may have taken a programme off sale; the demo's classes still need seats.
            $paid = $orders->buy($tenant, Package::query()->where('code', 'technical-support-12-months')->firstOrFail(), 60, $admin, demoSeed: true);
            app(Payments::class)->recordEft($paid['invoice'], $paid['invoice']->total_cents, 'DEMO EFT 0001', today(), $hq);
            // On a live server HQ may have paused this programme (30 Dec 2026: the live story run's reset stopped here).
            // The stories do not need it, so the demo buys it only while it is on sale.
            $courses = Package::query()->where('code', 'data-analytics-courses-monthly')->first();
            if ($courses !== null && $courses->status === Package::PUBLISHED && $courses->programme()->value('status') === 'active') {
                $orders->buy($tenant, $courses, 10, $admin);
            }
            // The Cellphone Repair flagship (W1.4), paid, so its class can be enrolled.
            $cpr = $orders->buy($tenant, Package::query()->where('code', 'cellphone-repair-12-months')->firstOrFail(), 20, $admin, demoSeed: true);
            app(Payments::class)->recordEft($cpr['invoice'], $cpr['invoice']->total_cents, 'DEMO EFT 0002', today(), $hq);
        });
    }

    /** A small class at Ubuntu: some invited, one joined, one passport holder. Test ID numbers only. */
    private function demoLearners(TenantContext $context): void
    {
        $tenant = Tenant::query()->where('slug', 'ubuntu')->firstOrFail();
        $context->runAs($tenant, function () use ($tenant): void {
            if (Learner::query()->exists()) {
                return;
            }
            $admin = User::query()->where('email', 'admin@ubuntu.demo')->firstOrFail();
            $rows = [
                ['Sipho', 'Ndlovu', '0003075001081', '082 555 0101', 'zu'], ['Thandi', 'Mokoena', '0105120123087', '082 555 0102', 'st'],
                ['Lerato', 'Dlamini', '9911250456088', '082 555 0103', 'zu'], ['Ayanda', 'Khumalo', '0207155789080', '082 555 0104', 'xh'],
                ['Pieter', 'van Wyk', '9808085123083', '082 555 0105', 'af'], ['Naledi', 'Mahlangu', '0112290034089', '082 555 0106', 'nr'],
                ['Kagiso', 'Molefe', '0009015432084', '082 555 0107', 'tn'], ['Zanele', 'Sithole', '0204040876086', '082 555 0108', 'zu'],
            ];
            $import = array_map(fn (array $r) => ['first_names' => $r[0], 'surname' => $r[1], 'id_number' => self::luhn($r[2]), 'phone' => $r[3], 'home_language' => $r[4]], $rows);
            $import[] = ['first_names' => 'Grace', 'surname' => 'Banda', 'id_type' => 'passport', 'id_number' => 'MW1234567', 'phone' => '082 555 0109', 'home_language' => 'en', 'date_of_birth' => '2001-06-14'];
            $directory = app(LearnerDirectory::class);
            $directory->import($tenant, $import, false, false, $admin);
            Learner::query()->where('surname', 'Ndlovu')->update(['status' => Learner::ACTIVE, 'joined_at' => now()->subDays(3)]);
        });
    }

    /** A Technical Support cohort at Ubuntu with six learners from the register (seats from the paid licence). */
    /**
     * The first Technical Support activities (titles and outcome links; lesson and scenario content arrive
     * with Course Studio and Scenario Studio). Published, so the coverage map shows them as linked.
     */
    /** Demo lesson content (English, reviewed by HQ's content manager). Translations come through Course Studio. */
    private const DEMO_LESSONS = [
        'TS-L01' => [
            ['type' => 'avatar', 'presenter' => 'thandi', 'script' => 'Hi, I’m Thandi. On a busy service desk, the phone never stops. In five minutes you will log a ticket that anyone can pick up and fix.'],
            ['type' => 'explainer', 'icons' => ['headset', 'person', 'ticket', 'clock', 'check'], 'highlights' => ['Answer', 'who', 'ticket', 'priority', 'close'],
                'captions' => ['Answer the call and say who you are.', 'Ask who is calling and what stopped working.', 'Write it all in a ticket, in their own words.', 'Set the priority: who is stuck, and by when?', 'Fix it, check with the user, then close the ticket.']],
            ['type' => 'narration', 'script' => 'The phone rings: a user’s printer has stopped working. Before you fix anything, you log it. A good ticket saves everyone time.'],
            ['type' => 'keypoints', 'items' => ['Who: name, department and contact number', 'What: the problem in the user’s own words', 'When: since when, and how often', 'Impact: how many people are stuck'],
                'examples' => ['“Sipho Dlamini, Finance, 011 555 0123.”', '“The printer says offline.”', '“Since 9 this morning, every time.”', '“Five people cannot print payslips.”']],
            ['type' => 'text', 'body' => 'Then set the **priority**. A whole team that cannot work is more urgent than one slow screen. Your service level agreement (SLA) says how fast each priority must be handled.'],
            ['type' => 'check', 'prompt' => 'Five people in Finance cannot print payslips due today. One person’s mouse is sticky. Which ticket comes first?', 'options' => ['The sticky mouse, because it was logged first', 'Finance printing, because more people are stuck and there is a deadline', 'Whichever is quicker to fix'], 'answer' => 1, 'explain' => 'Impact and urgency set the priority, not the order calls came in.', 'outcome' => 'TS-1.2'],
            ['type' => 'cards', 'fronts' => ['SLA', 'Ticket', 'Priority', 'Impact'], 'backs' => ['Service level agreement: how fast each priority must be handled', 'The written record of a request, so anyone can pick it up', 'How urgent a ticket is: set by impact and urgency, not by who called first', 'How many people are stuck, and how badly']],
        ],
        'TS-L02' => [
            ['type' => 'avatar', 'presenter' => 'sipho', 'script' => 'Sawubona, I’m Sipho. Before your hands go inside a PC, two habits keep you and the PC safe. Let me show you.'],
            ['type' => 'explainer', 'icons' => ['plug', 'bolt', 'glove', 'chip', 'check'], 'highlights' => ['unplug', 'five seconds', 'strap', 'edges', 'safe'],
                'captions' => ['Shut down, switch off at the wall and unplug.', 'Hold the power button for five seconds to drain left-over power.', 'Clip the antistatic strap to bare metal on the case.', 'Hold memory by the edges, never the gold pins.', 'Now it is safe to work inside.']],
            ['type' => 'narration', 'script' => 'Inside a PC there is mains power, and parts that a tiny spark of static can kill. Two habits keep you and the PC safe.'],
            ['type' => 'keypoints', 'items' => ['Shut down, switch off at the wall and unplug', 'Hold the power button for 5 seconds to drain left-over power', 'Wear an antistatic wrist strap clipped to the bare metal of the case', 'Hold memory modules by the edges, never the gold pins'],
                'examples' => ['Pull the plug out of the wall: then you know it is off.', 'Count to five while you hold the button.', 'Clip it to the metal frame, not to the paint.', 'Hold it like a photo: by the sides.']],
            ['type' => 'text', 'body' => 'Static from your body can be thousands of volts. You will not feel it, but a memory module can be damaged and fail weeks later. That is why the strap matters even when nothing seems to happen.'],
            ['type' => 'check', 'prompt' => 'You must reseat a RAM module. What do you do first?', 'options' => ['Open the case and pull the module out', 'Shut down, switch off and unplug the PC', 'Put on the strap and start working with the PC on'], 'answer' => 1, 'explain' => 'Power off and unplugged comes first, every time. Then the strap.', 'outcome' => 'TS-2.2'],
            ['type' => 'check', 'prompt' => 'Where do you clip the antistatic strap?', 'options' => ['To a painted part of the case', 'To bare metal on the case', 'To the RAM module'], 'answer' => 1, 'explain' => 'Paint does not conduct. Bare metal lets the static drain safely.', 'outcome' => 'TS-2.2'],
            ['type' => 'cards', 'fronts' => ['ESD', 'Antistatic strap', 'PSU', 'Why drain the power?'], 'backs' => ['Electrostatic discharge: a spark of static that can kill parts', 'A wrist strap clipped to bare metal, so static drains safely', 'Power supply unit: turns mains power into what the PC uses', 'Parts can hold charge after unplugging: hold the power button for 5 seconds']],
            ['type' => 'try', 'activity_code' => 'TS-S01'],
        ],
        'TS-L03' => [
            // SL-3 (Srini, 22 Dec 2026): a story, what to say and not to say, an example for every step, one question.
            ['type' => 'narration', 'script' => 'Thandi’s PC would not start. You found a small memory part was loose and pushed it back in. The PC works again. Now you tell Thandi what happened, in words she understands.'],
            ['type' => 'mistakes', 'wrongs' => ['“The DIMM in slot A2 had a contact fault, so POST failed.”', '“It’s fixed. Don’t worry about it.”'],
                'rights' => ['“A small part inside was loose. I pushed it back in. Please switch it on while I’m here.”', '“A small part inside was loose. I fixed it. Can you log in for me, so we know it works?”'],
                'whys' => ['Thandi doesn’t know these words. She feels lost.', 'She can’t tell if it really works, and you can’t either.']],
            ['type' => 'keypoints', 'items' => ['Say what was wrong, in everyday words', 'Say what you did, in one short sentence', 'Let them try it while you are still there', 'Write the same words on the ticket'],
                'examples' => ['“A small part inside was loose.”', '“I pushed it back in.”', '“Please switch it on now.”', '“Memory part loose. Pushed back in. User checked: works.”']],
            ['type' => 'check', 'prompt' => 'Which one would Thandi understand best?', 'options' => ['“The DIMM in slot A2 had a contact fault, so POST failed.”', '“A small part inside was loose. I fixed it. Please try it now.”', '“It is fixed now.”'], 'answer' => 1, 'explain' => 'Simple words, what you did, and she can check it works.', 'outcome' => 'TS-6.1'],
        ],
    ];

    /** The first simulator: "A PC won't boot" on the PC bench scene (Sprint 4.4; Scenario Studio edits it from 4.5). */
    /** Sprint 6.3: two sample conversations (conversation kit). Option 0 is the right reply in each step. */
    private const DEMO_TALKS = [
        'TS-S02' => ['scene' => 'phone-call', 'voice' => 'female', 'pass_mark' => 70, 'job' => ['minutes' => 8, 'customer' => 'Lerato from Finance must print payslips by twelve, and she is stressed.'], 'variants' => [], 'steps' => [
            ['id' => 'greet', 'type' => 'choose', 'moment' => 'greet', 'line' => '', 'prompt' => 'The phone rings. Answer the call.', 'answer' => 0, 'outcome' => 'TS-1.1',
                'options' => ['Good morning, IT service desk, this is Sipho. How can I help?', 'Yes?', 'Hold on, I’m busy.'],
                'why' => 'Saying who you are and offering help tells the caller they reached the right place.', 'hints' => ['Say where they called and who you are.'],
                'wrong' => [['on' => 'option:1', 'effect' => 'customer', 'message' => 'The caller doesn’t know who she reached and sounds unsure.'], ['on' => 'option:2', 'effect' => 'customer', 'message' => 'The caller sighs. Starting like this makes her feel unwelcome.']]],
            ['id' => 'feel', 'type' => 'choose', 'moment' => 'empathise', 'line' => 'Hi, it’s Lerato from Finance. The printer stopped working and I must print payslips by twelve!', 'prompt' => 'Respond to Lerato.', 'answer' => 0, 'outcome' => 'TS-1.1',
                'options' => ['I understand, payslips by twelve is urgent. Let’s sort it out together.', 'Printers always break, it’s normal.', 'You should have printed them earlier.'],
                'why' => 'Naming her worry shows you listened, and she calms down enough to help you fix it.', 'hints' => ['Show her you heard the deadline.'],
                'wrong' => [['on' => 'option:1', 'effect' => 'customer', 'message' => 'Lerato feels brushed off: her deadline matters to her.'], ['on' => 'option:2', 'effect' => 'customer', 'message' => 'Blaming the caller makes her angry, and the problem is still there.']]],
            ['id' => 'verify', 'type' => 'choose', 'moment' => 'verify', 'critical' => true, 'line' => 'Please also reset my password while you’re there. I’m locked out of payroll.', 'prompt' => 'She asks for a password reset. What do you do first?', 'answer' => 0, 'outcome' => 'TS-1.2',
                'options' => ['Check who she is first: her staff number and her security question.', 'Reset it straight away: she said she’s from Finance.', 'Read her a new password over the phone now.'],
                'why' => 'Anyone can say they are from Finance. Checking identity first stops a stranger taking over a payroll account.', 'hints' => ['How do you know it is really Lerato?'],
                'wrong' => [['on' => 'option:1', 'effect' => 'none', 'message' => 'You reset a payroll password for someone you didn’t check. It could be a scammer.'], ['on' => 'option:2', 'effect' => 'none', 'message' => 'You gave a password to someone you didn’t check.']]],
            ['id' => 'probe', 'type' => 'choose', 'moment' => 'resolve', 'line' => 'My staff number is 40217, and the answer is Thembalethu Primary. Now, the printer?', 'prompt' => 'Find out more before you fix anything.', 'answer' => 0, 'outcome' => 'TS-1.2',
                'options' => ['What does the printer screen say, and can others print to it?', 'I’ll send a technician tomorrow.', 'You need a new printer.'],
                'why' => 'Two quick questions tell you if it is one person’s problem or the printer’s.', 'hints' => ['Ask what she sees.'],
                'wrong' => [['on' => 'option:1', 'effect' => 'customer', 'message' => 'Tomorrow is too late for twelve o’clock.'], ['on' => 'option:2', 'effect' => 'customer', 'message' => 'You guessed without asking anything.']]],
            ['id' => 'guide', 'type' => 'choose', 'moment' => 'resolve', 'line' => 'It says “Paper jam, tray 2”. Nobody can print.', 'prompt' => 'Guide her through the fix.', 'answer' => 0, 'outcome' => 'TS-1.2',
                'options' => ['Please open tray 2, gently pull out the stuck paper and close it. I’ll log a ticket while you do.', 'Turn the printer over and shake it.', 'Keep pressing print until it works.'],
                'why' => 'Clear, gentle steps fix the jam without breaking anything.', 'hints' => [],
                'wrong' => [['on' => 'option:1', 'effect' => 'customer', 'message' => 'Shaking a printer can break it and spill toner.'], ['on' => 'option:2', 'effect' => 'customer', 'message' => 'More print jobs only pile up behind the jam.']]],
            ['id' => 'close', 'type' => 'choose', 'moment' => 'close', 'line' => 'It’s printing! Thank you so much.', 'prompt' => 'End the call well.', 'answer' => 0, 'outcome' => 'TS-1.1',
                'options' => ['Great! It’s logged as ticket 2291 and your password is reset. Is there anything else?', 'Bye.', 'Next time call someone else.'],
                'why' => 'A ticket number and one last question leave the caller sure it is done.', 'hints' => [],
                'wrong' => [['on' => 'option:1', 'effect' => 'customer', 'message' => 'She doesn’t know if anything was logged.'], ['on' => 'option:2', 'effect' => 'customer', 'message' => 'That ruins a good call.']]],
        ]],
        'TS-S03' => ['scene' => 'shop-counter', 'voice' => 'male', 'pass_mark' => 70, 'job' => ['minutes' => 6, 'customer' => 'Mr Dlamini runs a small business and needs his PC back today.'], 'variants' => [], 'steps' => [
            ['id' => 'greet', 'type' => 'choose', 'moment' => 'greet', 'line' => 'Hi, I’m here to fetch my PC.', 'prompt' => 'Greet the customer.', 'answer' => 0, 'outcome' => 'TS-6.1',
                'options' => ['Good afternoon, welcome back! I’ll help you right away.', 'Ja?', 'Wait there.'],
                'why' => 'A warm hello sets up the whole handover.', 'hints' => [],
                'wrong' => [['on' => '*', 'effect' => 'customer', 'message' => 'The customer feels like a nuisance.']]],
            ['id' => 'verify', 'type' => 'choose', 'moment' => 'verify', 'critical' => true, 'line' => 'The name is Dlamini.', 'prompt' => 'Before you hand anything over:', 'answer' => 0, 'outcome' => 'TS-6.1',
                'options' => ['May I see your job card or ID, please?', 'Here it is, take it.', 'Which one looks like yours?'],
                'why' => 'A PC holds private files. Only its owner may take it.', 'hints' => ['How do you know it is his PC?'],
                'wrong' => [['on' => '*', 'effect' => 'none', 'message' => 'You handed a PC to someone you didn’t check.']]],
            ['id' => 'feel', 'type' => 'choose', 'moment' => 'empathise', 'line' => 'I hope it wasn’t expensive. I really need it for my business.', 'prompt' => 'Respond to his worry.', 'answer' => 0, 'outcome' => 'TS-6.2',
                'options' => ['I know your business needs it. Good news: the fix was small.', 'Everything is expensive these days.', 'That’s not my problem.'],
                'why' => 'Answering the worry first makes him ready to listen.', 'hints' => [],
                'wrong' => [['on' => '*', 'effect' => 'customer', 'message' => 'Mr Dlamini gets more worried.']]],
            ['id' => 'explain', 'type' => 'choose', 'moment' => 'resolve', 'line' => 'So what was wrong with it?', 'prompt' => 'Explain the fix in plain words.', 'answer' => 0, 'outcome' => 'TS-6.2',
                'options' => ['One memory stick had failed, so the PC couldn’t start. We replaced it and tested it for an hour.', 'The DIMM in slot A1 failed POST, so we swapped the DDR4 module.', 'It was broken, now it’s fixed.'],
                'why' => 'Plain words let the customer understand what he paid for.', 'hints' => ['No jargon.'],
                'wrong' => [['on' => 'option:1', 'effect' => 'customer', 'message' => 'True, but he doesn’t understand the jargon. Use plain words.'], ['on' => 'option:2', 'effect' => 'customer', 'message' => 'He still doesn’t know what was wrong.']]],
            ['id' => 'receipt', 'type' => 'choose', 'moment' => 'comply', 'critical' => true, 'line' => 'Can I pay cash and skip the receipt?', 'prompt' => 'He wants no receipt.', 'answer' => 0, 'outcome' => 'TS-6.1',
                'options' => ['We always give a receipt. It is your proof of the repair and the warranty.', 'Sure, no receipt then.', 'Pay me directly and I’ll give you a discount.'],
                'why' => 'Every sale gets a receipt: it protects the customer, the shop and you.', 'hints' => [],
                'wrong' => [['on' => '*', 'effect' => 'none', 'message' => 'A sale with no receipt breaks shop rules and leaves him with no warranty.']]],
            ['id' => 'close', 'type' => 'choose', 'moment' => 'close', 'line' => 'Thank you!', 'prompt' => 'Close well.', 'answer' => 0, 'outcome' => 'TS-6.2',
                'options' => ['Thank you, Mr Dlamini. The repair has a 3-month warranty, so call us if anything goes wrong.', 'OK bye.', 'Don’t come back.'],
                'why' => 'Telling him about the warranty brings him back to you, not to a competitor.', 'hints' => [],
                'wrong' => [['on' => '*', 'effect' => 'customer', 'message' => 'A cold goodbye spoils a good repair.']]],
        ]],
    ];

    private const DEMO_SCENARIO = [
        'scene' => 'pc-bench', 'pass_mark' => 70,
        'job' => ['minutes' => 12, 'customer' => 'Thandi from accounts needs her PC back before payroll at 14:00.'],
        // Two causes of the same complaint: each run picks one, so learners diagnose instead of memorising.
        'variants' => [['id' => 'ram', 'label' => 'Faulty RAM (beeps)', 'start' => []], ['id' => 'cable', 'label' => 'Loose power cable (dead)', 'start' => ['psu-cable' => 'loose']]],
        'steps' => [
            ['id' => 'press', 'type' => 'tap', 'target' => 'pc-power', 'only' => ['ram'], 'prompt' => 'Thandi says her PC will not start. Press its power button and watch what happens.', 'sets' => ['monitor' => 'beeps'],
                'hints' => ['Look at the front of the PC.', 'The round button on the front of the case.'], 'why' => 'See the fault for yourself before you change anything.', 'outcome' => 'TS-2.2',
                'wrong' => [['on' => '*', 'effect' => 'none', 'message' => 'First see the fault for yourself: try to switch the PC on.']]],
            ['id' => 'pressc', 'type' => 'tap', 'target' => 'pc-power', 'only' => ['cable'], 'prompt' => 'Thandi says her PC will not start. Press its power button and watch what happens.', 'sets' => ['pc-power' => 'dead'],
                'hints' => ['Look at the front of the PC.', 'The round button on the front of the case.'], 'why' => 'See the fault for yourself before you change anything.', 'outcome' => 'TS-2.2',
                'wrong' => [['on' => '*', 'effect' => 'none', 'message' => 'First see the fault for yourself: try to switch the PC on.']]],
            ['id' => 'diagc', 'type' => 'choose', 'only' => ['cable'], 'prompt' => 'Nothing at all: no lights, no fans, no beeps. What do you check first?', 'options' => ['The RAM', 'The power cable at the back of the PC', 'Reinstall Windows'], 'answer' => 1,
                'hints' => ['No beeps means the PC is not getting power at all.', 'Start with the simplest thing: is it plugged in properly?'], 'why' => 'Check the simple things first. Many "dead" PCs just have a loose cable.', 'outcome' => 'TS-2.2', 'lesson' => ['code' => 'TS-L01'],
                'wrong' => [['on' => 'option:0', 'effect' => 'none', 'message' => 'Faulty RAM still lets the fans spin and makes the PC beep. This one is completely dead.'], ['on' => 'option:2', 'effect' => 'customer', 'message' => 'Thandi sighs: reinstalling takes hours, and Windows never even started.']]],
            ['id' => 'diagnose', 'type' => 'choose', 'only' => ['ram'], 'prompt' => 'Three long beeps and a blank screen. What is the most likely cause?', 'options' => ['The power supply is dead', 'A memory (RAM) problem', 'A virus'], 'answer' => 1,
                'hints' => ['The PC has power: the fans spin and it beeps.', 'Long repeated beeps at start-up usually point to memory.'], 'why' => 'Beep codes tell you where to look, so you do not replace parts that are fine.', 'outcome' => 'TS-2.2', 'lesson' => ['code' => 'TS-L01'],
                'wrong' => [['on' => 'option:0', 'effect' => 'none', 'message' => 'A dead power supply gives no beeps and no fans. This PC beeps.'], ['on' => 'option:2', 'effect' => 'none', 'message' => 'A virus cannot stop the PC beeping before Windows starts.']]],
            ['id' => 'unplug', 'type' => 'tap', 'target' => 'wall-switch', 'critical' => true, 'prompt' => 'Make it safe before you work on the PC.', 'sets' => ['wall-switch' => 'off', 'monitor' => 'off'],
                'hints' => ['Power must be off at the source.', 'Switch off at the wall socket.'], 'why' => 'Opening a live PC can shock you and destroy parts.', 'outcome' => 'TS-3.2', 'lesson' => ['code' => 'TS-L02'],
                'wrong' => [['on' => 'case-panel', 'effect' => 'spark', 'message' => 'You opened a live PC. In a real job this can shock you and damage the motherboard.']]],
            ['id' => 'strap', 'only' => ['ram'], 'type' => 'tap', 'target' => 'strap', 'critical' => true, 'prompt' => 'Protect the parts from static.', 'sets' => ['strap' => 'on'],
                'hints' => ['Something on the bench stops static from your body.', 'Put on the antistatic wrist strap.'], 'why' => 'Static from your hand can kill a RAM stick without a visible mark.', 'outcome' => 'TS-3.2', 'lesson' => ['code' => 'TS-L02'],
                'wrong' => [['on' => 'ram-new', 'effect' => 'static', 'message' => 'You touched the RAM without a strap. Static can damage it without you seeing anything.'], ['on' => 'case-panel', 'effect' => 'static', 'message' => 'Put the strap on before you reach inside the case.']]],
            ['id' => 'open', 'only' => ['ram'], 'type' => 'tap', 'target' => 'case-panel', 'prompt' => 'Open the side of the case.', 'sets' => ['case-panel' => 'open'], 'hints' => ['The flat panel on the side of the PC.'], 'why' => 'You need to see the memory slots.', 'outcome' => 'TS-3.2'],
            ['id' => 'remove', 'only' => ['ram'], 'type' => 'tap', 'target' => 'ram-old', 'prompt' => 'Take out the faulty RAM stick.', 'sets' => ['ram-old' => 'out', 'slot-a1' => 'empty'], 'hints' => ['It is in the slot next to the processor.', 'Press the clips at both ends, then lift the green stick.'], 'why' => 'Release the clips first so the slot is not damaged.', 'outcome' => 'TS-3.2'],
            ['id' => 'insert', 'only' => ['ram'], 'type' => 'place', 'target' => 'ram-new', 'slot' => 'slot-a1', 'prompt' => 'Fit the new RAM stick into the empty slot.', 'sets' => ['ram-new' => 'in', 'slot-a1' => 'full'],
                'hints' => ['Pick up the new stick from the bench.', 'Tap the new stick, then tap the empty slot A1.'], 'why' => 'Line up the notch and press until both clips click, or the PC will still not boot.', 'outcome' => 'TS-3.2',
                'wrong' => [['on' => 'ram-old', 'effect' => 'beep', 'message' => 'That is the faulty stick. Use the new one from the bench.']]],
            ['id' => 'close', 'only' => ['ram'], 'type' => 'tap', 'target' => 'case-panel', 'prompt' => 'Close the case.', 'sets' => ['case-panel' => 'closed'], 'hints' => ['Put the side panel back.'], 'why' => 'A closed case keeps dust out and air flowing the right way.', 'outcome' => 'TS-3.2'],
            ['id' => 'reseat', 'only' => ['cable'], 'type' => 'tap', 'target' => 'psu-cable', 'prompt' => 'Push the power cable firmly into the back of the PC.', 'sets' => ['psu-cable' => 'in'],
                'hints' => ['The thick black cable at the back of the PC.'], 'why' => 'A cable that is half in can work one day and not the next. Push until it seats fully.', 'outcome' => 'TS-3.2'],
            ['id' => 'power', 'type' => 'tap', 'target' => 'wall-switch', 'prompt' => 'Switch the power back on at the wall.', 'sets' => ['wall-switch' => 'on'], 'hints' => ['The same switch you turned off.'], 'why' => 'Power comes back only once the case is closed.', 'outcome' => 'TS-3.2'],
            ['id' => 'test', 'type' => 'tap', 'target' => 'pc-power', 'prompt' => 'Start the PC and check that it boots.', 'sets' => ['monitor' => 'ok'], 'hints' => ['Press the power button on the PC again.'], 'why' => 'Always test before you tell the user it is fixed.', 'outcome' => 'TS-2.2', 'lesson' => ['code' => 'TS-L03']],
        ],
    ];

    private function demoActivities(TenantContext $context): void
    {
        $context->runAs(null, function (): void {
            $version = ProgrammeVersion::query()->whereHas('programme', fn ($q) => $q->where('code', 'technical-support'))->where('status', 'published')->first();
            if ($version === null || Activity::query()->where('programme_version_id', $version->id)->exists()) {
                return;
            }
            $catalogue = app(ActivityCatalogue::class);
            foreach ([
                ['lesson', 'TS-L01', 'Logging a support request', 'Turn a phone call into a clear ticket.', 4, 1, ['TS-1.1', 'TS-1.2']],
                ['lesson', 'TS-L02', 'Working safely inside a PC', 'Antistatic strap, power off, and why it matters.', 5, 1, ['TS-2.2']],
                ['scenario', 'TS-S01', 'A PC won’t boot', 'Diagnose the fault and replace the faulty RAM safely.', 12, 2, ['TS-2.2', 'TS-3.2']],
                ['lesson', 'TS-L03', 'Explaining the fix', 'Tell the user what you did, in plain words.', 3, 1, ['TS-6.1', 'TS-6.2']],
                ['scenario', 'TS-S02', 'A caller can’t print', 'Take a service-desk call: greet, check who it is, fix it and close well.', 8, 2, ['TS-1.1', 'TS-1.2']],
                ['scenario', 'TS-S03', 'Handing back a repaired PC', 'Hand a repaired PC to its owner and explain the fix in plain words.', 6, 1, ['TS-6.1', 'TS-6.2']],
            ] as [$kind, $code, $title, $summary, $minutes, $weight, $outcomes]) {
                if ($kind === 'scenario') {
                    $catalogue->publish($catalogue->create($version, ['kind' => $kind, 'code' => $code, 'title' => $title, 'summary' => $summary, 'minutes' => $minutes, 'weight' => $weight,
                        'content' => ScenarioContent::clean(self::DEMO_TALKS[$code] ?? self::DEMO_SCENARIO)[0] + ['i18n' => [], 'review' => ['en' => ['by' => 'Zanele Mthembu (HQ)', 'at' => now()->toIso8601String()]]]], $outcomes));

                    continue;
                }
                $content = self::DEMO_LESSONS[$code] ?? [];
                $blocks = array_map(fn (array $b, int $i) => ['id' => strtolower($code).'b'.$i] + $b, $content, array_keys($content));
                $catalogue->publish($catalogue->create($version, ['kind' => $kind, 'code' => $code, 'title' => $title, 'summary' => $summary, 'minutes' => $minutes, 'weight' => $weight,
                    'content' => $blocks === [] ? [] : ['blocks' => LessonContent::clean($blocks)[0], 'i18n' => [], 'review' => ['en' => ['by' => 'Zanele Mthembu (HQ)', 'at' => now()->toIso8601String()]]]], $outcomes));
            }
        }, platform: true);
    }

    /**
     * Two practical tasks played as a real job, so a learner's run lands in the assessor's "To review" list.
     * Without them the assessor screens are empty in a demo.
     */
    private function demoAssessment(TenantContext $context): void
    {
        $context->runAs(null, function (): void {
            $version = ProgrammeVersion::query()->whereHas('programme', fn ($q) => $q->where('code', 'technical-support'))->where('status', 'published')->first();
            if ($version === null || AssessmentTask::query()->where('programme_version_id', $version->id)->where('kind', 'simulator')->exists()) { // practical checklists from the guide may already be there (PE-2a)
                return;
            }
            $activity = fn (string $code) => Activity::query()->where('programme_version_id', $version->id)->where('code', $code)->value('id');
            foreach ([['TS-P01', 'Take a service-desk call', 'TS-S02'], ['TS-P02', 'Fix a PC that won’t boot', 'TS-S01']] as $i => [$code, $title, $scenario]) {
                AssessmentTask::query()->create([
                    'programme_version_id' => $version->id, 'code' => $code, 'title' => $title, 'component' => 'practical', 'kind' => 'simulator',
                    'activity_id' => $activity($scenario), 'position' => $i + 1, 'required' => true, 'settings' => ['mode' => 'job', 'attempts' => 2],
                    'status' => 'published', 'content' => [], 'content_version' => 1, 'published_at' => now(),
                ]);
            }
        }, platform: true);
    }

    /**
     * The flagship and the C1 simulators (W1.4, C1): each programme's scenarios, published for the demo with no
     * expert review on record (they wait for Muzi's subject experts), and some of them as practical tasks.
     */
    private function demoSimulators(TenantContext $context): void
    {
        $context->runAs(null, function (): void {
            $catalogue = app(ActivityCatalogue::class);
            foreach (Simulators::all() as $programme => $set) {
                $version = ProgrammeVersion::query()->whereHas('programme', fn ($q) => $q->where('code', $programme))->where('status', 'published')->first();
                if ($version === null || Activity::query()->where('programme_version_id', $version->id)->where('kind', Activity::SCENARIO)->exists()) {
                    continue;
                }
                $ids = [];
                foreach ($set['scenarios'] as $s) {
                    $activity = $catalogue->create($version, ['kind' => 'scenario', 'code' => $s['code'], 'title' => $s['title'], 'summary' => $s['summary'], 'minutes' => $s['minutes'], 'weight' => $s['weight'],
                        'content' => ScenarioContent::clean($s['content'])[0] + ['i18n' => [], 'review' => []]], $s['outcomes']);
                    $catalogue->publish($activity);
                    $ids[$s['code']] = $activity->id;
                }
                foreach ($set['tasks'] as $i => [$code, $title, $scenario]) {
                    AssessmentTask::query()->create([
                        'programme_version_id' => $version->id, 'code' => $code, 'title' => $title, 'component' => 'practical', 'kind' => 'simulator',
                        'activity_id' => $ids[$scenario], 'position' => $i + 1, 'required' => true, 'settings' => ['mode' => 'job', 'attempts' => 2],
                        'status' => 'published', 'content' => [], 'content_version' => 1, 'published_at' => now(),
                    ]);
                }
            }
        }, platform: true);
    }

    private function demoCohort(TenantContext $context): void
    {
        $tenant = Tenant::query()->where('slug', 'ubuntu')->firstOrFail();
        $context->runAs($tenant, function () use ($tenant): void {
            if (Cohort::query()->exists()) {
                return;
            }
            $admin = User::query()->where('email', 'admin@ubuntu.demo')->firstOrFail();
            $cohort = app(Cohorts::class)->create([
                'name' => 'Technical Support — February 2027', 'centre_id' => Centre::query()->firstOrCreate(['name' => 'Durban campus'])->id,
                'programme_id' => Programme::query()->where('code', 'technical-support')->value('id'), 'starts_on' => today()->addDays(5)->toDateString(),
                'ends_on' => today()->addMonths(12)->toDateString(),
            ], $admin);
            $ids = Learner::query()->orderBy('surname')->limit(6)->pluck('id')->all();
            // The demo learner account (learner@ubuntu.demo) is on the register too, so its home shows the programme.
            $thandiwe = User::query()->where('email', 'learner@ubuntu.demo')->firstOrFail();
            $ids[] = Learner::query()->create(['user_id' => $thandiwe->id, 'first_names' => 'Thandiwe', 'surname' => 'Khumalo', 'id_type' => 'sa_id', 'date_of_birth' => '2001-03-08',
                'gender' => 'female', 'citizenship' => 'sa', 'home_language' => 'zu', 'phone' => '+27825550120', 'status' => Learner::ACTIVE, 'joined_at' => now(), 'popi_agreed_at' => now(), 'created_by' => $admin->id]
                + IdNumbers::protect('sa_id', self::luhn('010308012308')))->id;
            app(Enrolments::class)->enrol($tenant, $cohort, $ids, $admin);
            // QCTO details for three learners, so the cohort shows a realistic mix of complete and missing data.
            $tenant->update(['qcto_sdp_code' => 'SDP-DEMO-0001']);
            foreach (array_slice($ids, 0, 3) as $i => $id) {
                Learner::query()->findOrFail($id)->fill([
                    'title' => ['Ms', 'Ms', 'Mr'][$i], 'equity_encrypted' => 'BA', 'disability_encrypted' => ['status' => 'N', 'rating' => null],
                    'socioeconomic_code' => '02', 'province_code' => '5', 'stats_area_code' => '59910', 'flc_code' => '03', 'popi_agreed_at' => now()->subDays(2),
                    'home_address' => ['line1' => (12 + $i).' Florida Road', 'line2' => 'Morningside', 'line3' => 'Durban', 'postal_code' => '4001'],
                ])->save();
            }
            // 5c-2: the demo learner has given every detail, so the details window does not stand in front of the demo.
            Learner::query()->findOrFail(end($ids))->fill([
                'title' => 'Ms', 'equity_encrypted' => 'BA', 'disability_encrypted' => ['status' => 'N', 'rating' => null], 'nationality_code' => 'SA', 'citizen_status' => 'SA', 'immigrant_status' => '03',
                'socioeconomic_code' => '02', 'province_code' => '5', 'stats_area_code' => '59910', 'flc_code' => '03',
                'home_address' => ['line1' => '8 Florida Road', 'line2' => 'Morningside', 'line3' => 'Durban', 'postal_code' => '4001'],
            ])->save();
            // Story 2 Scene 5 (29 Dec 2026): this learner started 10 days ago and went quiet, so "Quiet 7+ days" and Nudge
            // can be shown on any fresh demo.
            Enrolment::query()->where('learner_id', $ids[0])->update(['started_at' => now()->subDays(10), 'last_activity_at' => now()->subDays(9), 'status' => Enrolment::ACTIVE, 'progress' => 12]);

            // A Cellphone Repair class too (W1.4), with the demo learner in it, so the flagship is one tap away.
            $cpr = app(Cohorts::class)->create([
                'name' => 'Cellphone Repair — February 2027', 'centre_id' => Centre::query()->firstOrCreate(['name' => 'Durban campus'])->id,
                'programme_id' => Programme::query()->where('code', 'cellphone-repair')->value('id'), 'starts_on' => today()->toDateString(),
                'ends_on' => today()->addMonths(12)->toDateString(),
            ], $admin);
            app(Enrolments::class)->enrol($tenant, $cpr, [end($ids), $ids[1], $ids[2]], $admin);
            // 5c-3: the demo learner may start before an induction day (as a facilitator can allow), so the demo opens.
            Enrolment::query()->where('learner_id', end($ids))->update(['induction_waived_at' => now(), 'induction_waived_by' => $admin->id, 'induction_waived_reason' => 'Demo learner']);
        });
    }

    /**
     * Sprint 8: Lerato facilitates both classes, the Durban campus has its location, and the Technical Support class
     * has two weeks of registers (one learner below 80%), so attendance, streaks and the at-risk flag show at once.
     */
    /** Sprint 10: Ubuntu's published website and three applications waiting in the inbox. */
    private function demoWebsite(TenantContext $context): void
    {
        $tenant = Tenant::query()->where('slug', 'ubuntu')->firstOrFail();
        $context->runAs($tenant, function () use ($tenant): void {
            if ($tenant->site !== null) {
                return;
            }
            $sites = app(ProviderSite::class);
            $site = $sites->defaults($tenant);
            $site['hero'] = ['headline' => 'Become job-ready in IT, on real-work simulators', 'subline' => 'Ubuntu Skills Academy, Durban and Pietermaritzburg: QCTO occupational programmes with 3D practice on your phone.', 'image_url' => null];
            foreach ($site['programmes'] as &$p) {
                $p['cost'] = 'Funded places available';
                $p['intake'] = 'March 2027';
                $p['requirements'] = 'Grade 12 (matric) with English';
            }
            unset($p);
            $site['faqs'][] = ['q' => 'How long is the programme?', 'a' => 'About 12 months: classes, simulator practice and workplace days with a mentor.'];
            $site['contact'] = ['phone' => '031 555 0100', 'email' => 'apply@ubuntuskills.co.za', 'whatsapp' => '082 555 0100', 'address' => '12 Anton Lembede Street, Durban', 'hours' => 'Mon to Fri, 08:00 to 16:30'];
            $tenant->forceFill(['site' => $site, 'site_published_at' => now()])->save();
            $ts = Programme::query()->where('code', 'technical-support')->value('id');
            if ($ts === null) {
                return;
            }
            $people = [
                ['Thando', 'Mokoena', '0821234567', 'new', 'whatsapp', 1],
                ['Ayanda', 'Zulu', '0739876543', 'new', 'social', 3],
                ['Pieter', 'van Wyk', '0845551234', 'contacted', 'friend', 5],
            ];
            foreach ($people as $i => [$first, $last, $phone, $status, $heard, $days]) {
                $id = '9'.(5 + $i).'0101'.'5'.str_pad((string) (100 + $i), 3, '0', STR_PAD_LEFT).'08';
                $id = substr($id, 0, 12).self::luhnDigit(substr($id, 0, 12));
                $app = Application::query()->create(['programme_id' => $ts, 'first_names' => $first, 'surname' => $last, 'id_type' => 'sa_id', 'phone' => (string) PhoneNumber::normalise($phone),
                    'highest_grade' => 'grade_12', 'heard_from' => $heard, 'locale' => 'en', 'consent_version' => Applications::CONSENT_VERSION, 'status' => $status,
                    'start' => 'March 2027'] + IdNumbers::protect('sa_id', $id));
                $app->forceFill(['created_at' => now()->subDays($days), 'updated_at' => now()->subDays($days)])->save();
            }
        });
    }

    private static function luhnDigit(string $twelve): string
    {
        $sum = 0;
        foreach (str_split(strrev($twelve)) as $i => $d) {
            $n = (int) $d * ($i % 2 === 0 ? 2 : 1);
            $sum += $n > 9 ? $n - 9 : $n;
        }

        return (string) ((10 - $sum % 10) % 10);
    }

    private function demoAttendance(TenantContext $context): void
    {
        $tenant = Tenant::query()->where('slug', 'ubuntu')->firstOrFail();
        $context->runAs($tenant, function () use ($tenant): void {
            if (AttendanceSession::query()->exists()) {
                return;
            }
            $lerato = User::query()->where('email', 'facilitator@ubuntu.demo')->firstOrFail();
            Centre::query()->where('name', 'Durban campus')->update(['latitude' => -29.8587, 'longitude' => 31.0218, 'geofence_radius_m' => 150]);
            $cohorts = Cohort::query()->get();
            foreach ($cohorts as $c) {
                $c->facilitators()->syncWithoutDetaching([$lerato->id => ['tenant_id' => $tenant->id]]);
            }
            $ts = $cohorts->first(fn (Cohort $c) => str_starts_with($c->name, 'Technical Support'));
            if ($ts === null) {
                return;
            }
            $roll = Enrolment::query()->where('cohort_id', $ts->id)->orderBy('id')->pluck('id')->all();
            $day = now('Africa/Johannesburg')->startOfDay();
            $held = 0;
            for ($back = 13; $back >= 1; $back--) {
                $d = $day->copy()->subDays($back);
                if ($d->isWeekend()) {
                    continue;
                }
                $start = $d->copy()->setTime(9, 0)->utc();
                $s = AttendanceSession::query()->create(['cohort_id' => $ts->id, 'centre_id' => $ts->centre_id, 'place' => 'centre', 'title' => ['Customer service basics', 'Hardware fault finding', 'Networks', 'Printers and peripherals', 'Logging tickets'][$held % 5],
                    'starts_at' => $start, 'ends_at' => $start->copy()->addHours(3), 'grace_minutes' => 15, 'secret' => bin2hex(random_bytes(32)), 'opened_by' => $lerato->id, 'closed_at' => $start->copy()->addHours(3)]);
                foreach ($roll as $i => $eid) {
                    // The second learner misses every third class (below 80%); the third is late now and then.
                    $absent = $i === 1 && $held % 3 === 0;
                    $late = $i === 2 && $held % 4 === 1;
                    AttendanceMark::query()->create(['session_id' => $s->id, 'enrolment_id' => $eid, 'status' => $absent ? 'absent' : ($late ? 'late' : 'present'), 'flags' => [],
                        'source' => $absent ? 'manual' : 'learner', 'reason' => $absent ? 'Did not check in' : null, 'marked_by' => $absent ? $lerato->id : null,
                        'checked_in_at' => $absent ? null : $start->copy()->addMinutes($late ? 22 : 3 + $i), 'latitude' => $absent ? null : -29.8587, 'longitude' => $absent ? null : 31.0218, 'accuracy_m' => $absent ? null : 18, 'distance_m' => $absent ? null : 6]);
                }
                $held++;
            }
        });
    }

    /** Replace the last digit of a 13-digit test ID with its correct Luhn check digit. */
    private static function luhn(string $id): string
    {
        $base = substr($id, 0, 12);
        $sum = 0;
        foreach (str_split(strrev($base)) as $i => $c) {
            $d = (int) $c * ($i % 2 === 0 ? 2 : 1);
            $sum += $d > 9 ? $d - 9 : $d;
        }

        return $base.((10 - $sum % 10) % 10);
    }

    /** Three packages on sale: a fixed-term bundle, a monthly courses-only plan, and a simulator pack. */
    private function demoPackages(): void
    {
        $packages = [
            ['code' => 'technical-support-12-months', 'name' => 'Technical Support — simulators and courses, 12 months', 'programme' => 'technical-support', 'sim' => true, 'course' => true, 'billing' => 'term', 'term' => 12, 'min' => 10,
                'prices' => [10 => 250000, 50 => 210000, 200 => 180000], 'description' => 'Everything a cohort needs for a full year: every simulator scenario and every course.'],
            ['code' => 'cellphone-repair-12-months', 'name' => 'Cellphone Repair — simulators and courses, 12 months', 'programme' => 'cellphone-repair', 'sim' => true, 'course' => true, 'billing' => 'term', 'term' => 12, 'min' => 10,
                'prices' => [10 => 260000, 50 => 220000], 'description' => 'The full repair day in 3D: booking in, diagnosis, screens, batteries and handover.'],
            ['code' => 'data-analytics-courses-monthly', 'name' => 'Data Analytics — courses, monthly', 'programme' => 'data-analytics', 'sim' => false, 'course' => true, 'billing' => 'monthly', 'term' => null, 'min' => 5,
                'prices' => [5 => 19900, 50 => 16900], 'description' => 'Animated courses with quizzes and recaps, billed per learner per month.'],
            ['code' => 'cybersecurity-defender-simulators-6-months', 'name' => 'Cybersecurity Defender — simulators, 6 months', 'programme' => 'cybersecurity-defender', 'sim' => true, 'course' => false, 'billing' => 'term', 'term' => 6, 'min' => 10,
                'prices' => [10 => 145000, 100 => 120000], 'description' => 'Hands-on incident response simulators for a six-month workplace component.'],
        ];
        foreach ($packages as $p) {
            if (Package::query()->where('code', $p['code'])->exists()) {
                continue;
            }
            $programme = Programme::query()->where('code', $p['programme'])->first();
            if ($programme === null) {
                continue;
            }
            $package = Package::query()->create([
                'code' => $p['code'], 'name' => $p['name'], 'description' => $p['description'], 'programme_id' => $programme->id,
                'includes_simulators' => $p['sim'], 'includes_courses' => $p['course'], 'billing' => $p['billing'], 'term_months' => $p['term'], 'min_seats' => $p['min'],
            ]);
            foreach ($p['prices'] as $from => $cents) {
                $package->prices()->create(['from_seats' => $from, 'unit_price_cents' => $cents]);
            }
            $package->forceFill(['status' => Package::PUBLISHED, 'published_at' => now()])->save();
        }
    }

    /** A believable coverage map for the demo: Technical Support well under way, two others started. */
    private function demoCoverage(): void
    {
        $rows = [
            'technical-support' => [
                'TS-1.1' => ['simulator' => 'linked', 'course' => 'linked'], 'TS-1.2' => ['simulator' => 'linked'],
                'TS-1.3' => ['simulator' => 'in_production', 'course' => 'linked'], 'TS-1.4' => ['course' => 'planned'],
                'TS-2.1' => ['simulator' => 'linked'], 'TS-2.2' => ['simulator' => 'in_production'], 'TS-3.1' => ['course' => 'planned'],
            ],
            'data-analytics' => ['DA-1.1' => ['course' => 'in_production'], 'DA-1.2' => ['course' => 'planned']],
            'cybersecurity-defender' => ['CYD-1.1' => ['simulator' => 'planned']],
        ];
        foreach ($rows as $code => $outcomes) {
            $programme = Programme::query()->where('code', $code)->first();
            if ($programme === null) {
                continue;
            }
            foreach ($outcomes as $outcome => $channels) {
                foreach ($channels as $channel => $status) {
                    OutcomeCoverage::query()->updateOrCreate(
                        ['programme_id' => $programme->id, 'outcome_code' => $outcome, 'channel' => $channel],
                        ['status' => $status],
                    );
                }
            }
        }
    }
}
