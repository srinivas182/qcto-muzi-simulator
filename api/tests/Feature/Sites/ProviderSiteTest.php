<?php

declare(strict_types=1);

namespace Tests\Feature\Sites;

use App\Apply\ApplyId;
use App\Apply\IdReader;
use App\Learning\ActivityCatalogue;
use App\Learning\ScenarioContent;
use App\Models\Application;
use App\Models\BillingSetting;
use App\Models\Centre;
use App\Models\Cohort;
use App\Models\CompanyAccess;
use App\Models\DemoRequest;
use App\Models\Enrolment;
use App\Models\Learner;
use App\Models\LicencePool;
use App\Models\Package;
use App\Models\ProgrammeVersion;
use App\Models\Tenant;
use App\Notifications\ApplicationReceived;
use App\Notifications\DemoRequested;
use App\Notifications\NewApplication;
use App\Programmes\GuideImporter;
use App\Tenancy\TenantContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Access\AccessTestCase;

/** Sprint 10: providers' public websites, the application form and the applications inbox. */
final class ProviderSiteTest extends AccessTestCase
{
    private const FOOTER = 'Developed and Maintained by Mayura Consultancy Services';

    private const SA_ID = '8001015009087';

    private string $admin;

    private string $programme;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Storage::fake('public');
        Carbon::setTestNow('2027-02-01 09:00:00');
        app(GuideImporter::class)->import(publish: true);
        app(TenantContext::class)->clear();
        [, $this->admin] = $this->person($this->ubuntu, 'tp_admin', ['email' => 'admin@ubuntu.test']);
        $this->programme = (string) DB::table('programmes')->where('code', 'technical-support')->value('id');
        $this->in($this->ubuntu, function (): void {
            $package = Package::query()->firstOrCreate(['code' => 'ts-test'], ['name' => 'TS', 'programme_id' => $this->programme, 'includes_simulators' => true,
                'includes_courses' => true, 'billing' => 'term', 'term_months' => 12, 'min_seats' => 1]);
            LicencePool::query()->forceCreate(['package_id' => $package->id, 'programme_id' => $this->programme, 'billing' => 'term', 'term_months' => 12,
                'unit_price_cents' => 100000, 'seats' => 10, 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31', 'status' => 'active']);
            Centre::query()->create(['name' => 'Main campus']);
        });
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function in(Tenant $tenant, callable $fn): mixed
    {
        $r = app(TenantContext::class)->runAs($tenant, $fn);
        app(TenantContext::class)->clear();

        return $r;
    }

    private function site(string $path = '/', string $host = 'ubuntu.simuwork.test'): string
    {
        return 'http://'.$host.$path;
    }

    private function publish(array $changes = []): void
    {
        $draft = $this->fresh()->getJson($this->url('/site'), $this->bearer($this->admin))->assertOk()->json('data.draft');
        $this->fresh()->putJson($this->url('/site'), ['draft' => array_replace_recursive($draft, $changes)], $this->bearer($this->admin))->assertOk();
        $this->fresh()->postJson($this->url('/site/publish'), [], $this->bearer($this->admin))->assertOk()->assertJsonPath('data.published', true);
    }

    /** @param array<string, mixed> $over */
    private function apply(array $over = [], string $host = 'ubuntu.simuwork.test'): TestResponse
    {
        return $this->fresh()->post($this->site('/apply', $host), $over + [
            'programme' => 'technical-support', 'first_names' => 'Thando', 'surname' => 'Mokoena', 'id_type' => 'sa_id', 'id_number' => self::SA_ID,
            'phone' => '082 123 4567', 'email' => 'thando@example.com', 'highest_grade' => 'grade_12', 'heard_from' => 'whatsapp', 'consent' => '1',
            't' => Crypt::encryptString((string) (time() - 60)),
            // U7-3a: an SA ID arrives read from its photo, sealed in a token.
            'id_scan' => ApplyId::tokenFor(['id_number' => self::SA_ID, 'surname' => 'MOKOENA', 'first_names' => 'THANDO', 'date_of_birth' => '1980-01-01', 'gender' => 'male', 'citizenship' => 'sa'], 'applications/ids/test.bin'),
        ]);
    }

    public function test_without_a_published_site_the_root_shows_the_academys_own_page(): void
    {
        // 20 Dec 2026: the academy's address never drops to a bare sign-in page; it says the website is coming, with Sign in.
        $this->get($this->site())->assertOk()->assertSee('website is not published yet.', false)->assertSee('href="/sign-in"', false)->assertHeader('Cache-Control', 'no-store, private');
        // The academy exists but has not published: its own page says so, with sign-in and the locked footer (not a bare "not found").
        $this->get($this->site('/apply'))->assertNotFound()->assertSee('website is not published yet.', false)->assertSee('href="/sign-in"', false)
            ->assertSee('Developed and Maintained by Mayura Consultancy Services')->assertSee('noindex')->assertHeader('Cache-Control', 'no-store, private'); // never cached: it changes the moment the academy publishes
        $this->get($this->site('/apply?lang=zu'))->assertNotFound()->assertSee('ayikashicilelwa');
        $this->get('http://nobody.simuwork.test/apply')->assertNotFound()->assertDontSee('not published yet'); // no academy at this address
        $this->get($this->site('/robots.txt'))->assertOk()->assertSee('Disallow: /');
        $this->getJson('http://simuwork.test/')->assertOk()->assertJsonStructure(['app', 'api']); // the API's own address still answers JSON
    }

    public function test_the_published_site_shows_the_programmes_simulators_and_the_locked_footer_on_every_page(): void
    {
        $this->publish(['hero' => ['headline' => 'Become an IT technician'], 'contact' => ['whatsapp' => '082 555 0000', 'phone' => '011 555 0000']]);

        $home = $this->get($this->site())->assertOk()->assertSee('Become an IT technician')->assertSee('Technical Support', false)
            ->assertSee('application/ld+json', false)->assertSee('"FAQPage"', false)->assertSee('https://wa.me/27825550000', false);
        $html = (string) $home->getContent();
        $this->assertStringNotContainsString('<script src', $html, 'No JavaScript on the public site');
        $this->assertLessThan(40_000, strlen($html), 'The home page stays light for cheap phones');
        $this->assertStringContainsString('Content-Security-Policy', (string) $home->headers);

        preg_match('#/programmes/([a-z0-9-]+)#', $html, $m);
        foreach (['/', '/programmes/'.$m[1], '/apply', '/apply/'.$m[1]] as $path) {
            $page = $this->get($this->site($path))->assertOk();
            $page->assertSee('<a class="mcs" href="https://www.mayuraconsultancy.com" rel="noopener">'.self::FOOTER.'</a>', false);
        }
        $this->get($this->site('/programmes/'.$m[1]))->assertSee('What you will be able to do')->assertSee('"Course"', false);
        $this->get($this->site('/programmes/no-such-thing'))->assertNotFound();
        $this->get($this->site('/sitemap.xml'))->assertOk()->assertSee('https://ubuntu.simuwork.test/programmes/'.$m[1], false);
        $this->get($this->site('/robots.txt'))->assertSee('Sitemap: https://ubuntu.simuwork.test/sitemap.xml');
        $this->assertAudited('site.published');

        // Another provider's site is its own: nothing of Ubuntu's leaks onto Lebone's address.
        $this->get($this->site('/', 'lebone.simuwork.test'))->assertOk()->assertSee('Lebone')->assertDontSee('Ubuntu');
    }

    public function test_a_site_published_before_its_seats_still_shows_every_programme_the_academy_holds(): void
    {
        // Srini, 21 Dec 2026: Muzi Academy's site was made before its free-trial seats, so it said "0 programmes" and Apply
        // had nothing to choose. Every programme with seats is on the site and in Apply, whatever the saved list says.
        $this->publish();
        app(TenantContext::class)->runAs(null, function (): void {
            $t = Tenant::query()->findOrFail($this->ubuntu->id);
            $t->forceFill(['site' => ['programmes' => []] + (array) $t->site])->save();
        }, platform: true);
        $this->get($this->site())->assertOk()->assertSee('Technical Support', false);
        $this->get($this->site('/apply'))->assertOk()->assertSee('value="technical-support"', false);
    }

    public function test_the_site_speaks_the_visitors_language(): void
    {
        $this->publish();
        $this->get($this->site('/?lang=zu'))->assertOk()->assertSee('Faka isicelo manje')->assertSee('lang="zu"', false)->assertSee(self::FOOTER);
        $this->fresh()->get($this->site('/apply'), ['Accept-Language' => 'af-ZA,af;q=0.9'])->assertSee('Lees my ID');
        $this->get($this->site('/?lang=xh'))->assertSee('Faka isicelo ngoku');
        // OB-8: words the academy wrote itself are shown as written, in every language.
        Carbon::setTestNow(now()->addMinutes(2));
        $this->fresh()->publish(['hero' => ['headline' => 'Become an IT technician']]);
        $this->get($this->site('/?lang=zu'))->assertSee('Become an IT technician');
    }

    public function test_drafts_stay_private_until_published_and_text_is_never_html(): void
    {
        $this->publish(['hero' => ['headline' => 'Live headline']]);
        $draft = $this->fresh()->getJson($this->url('/site'), $this->bearer($this->admin))->json('data.draft');
        $draft['hero']['headline'] = '<script>alert(1)</script> New headline';
        $this->fresh()->putJson($this->url('/site'), ['draft' => $draft], $this->bearer($this->admin))->assertOk()->assertJsonPath('data.changed', true);

        $this->get($this->site())->assertSee('Live headline')->assertDontSee('New headline');
        $preview = $this->fresh()->get($this->url('/site/preview'), $this->bearer($this->admin))->assertOk();
        $preview->assertSee('&lt;script&gt;alert(1)&lt;/script&gt; New headline', false)->assertDontSee('<script>alert(1)', false)->assertSee('noindex', false)
            ->assertSee('Buttons and forms (like “Read my ID”) work on your live site, not here.'); // OB-8

        // Only programmes the provider holds seats for; only uploaded pictures.
        $draft['programmes'][] = ['code' => 'drone-piloting-repairs'];
        $this->fresh()->putJson($this->url('/site'), ['draft' => $draft], $this->bearer($this->admin))->assertOk()->assertJsonCount(1, 'data.draft.programmes');
        $draft['hero']['image_url'] = 'https://evil.example/x.jpg';
        $this->fresh()->putJson($this->url('/site'), ['draft' => $draft], $this->bearer($this->admin))->assertJsonValidationErrors('hero.image_url');

        // Facilitators can't change the website.
        [, $facilitator] = $this->person($this->ubuntu, 'facilitator');
        $this->fresh()->putJson($this->url('/site'), ['draft' => $draft], $this->bearer($facilitator))->assertForbidden();
    }

    public function test_hero_pictures_are_checked_and_stored_per_provider(): void
    {
        $big = UploadedFile::fake()->image('hero.jpg', 3000, 2000)->size(900);
        $this->fresh()->post($this->url('/site/images'), ['file' => $big], $this->bearer($this->admin) + ['Accept' => 'application/json'])->assertJsonValidationErrors('file');
        $pdf = UploadedFile::fake()->create('hero.pdf', 10, 'application/pdf');
        $this->fresh()->post($this->url('/site/images'), ['file' => $pdf], $this->bearer($this->admin) + ['Accept' => 'application/json'])->assertJsonValidationErrors('file');
        $url = $this->fresh()->post($this->url('/site/images'), ['file' => UploadedFile::fake()->image('hero.jpg', 800, 500)->size(120)], $this->bearer($this->admin) + ['Accept' => 'application/json'])
            ->assertCreated()->json('data.url');
        $this->assertStringStartsWith('/storage/sites/'.$this->ubuntu->id.'/', $url);
        $this->publish(['hero' => ['image_url' => $url]]);
        $this->get($this->site())->assertSee($url, false);
    }

    public function test_a_visitor_applies_and_the_provider_is_told(): void
    {
        $this->publish();
        $this->apply()->assertOk()->assertSee('Thank you, Thando!')->assertSee(self::FOOTER);

        $app = $this->in($this->ubuntu, fn () => Application::query()->firstOrFail());
        $this->assertSame('new', $app->status);
        $this->assertSame('+27821234567', $app->phone);
        $this->assertSame('9087', $app->id_last4);
        $this->assertStringNotContainsString(self::SA_ID, json_encode($app->getAttributes()), 'The ID number is stored encrypted');
        Notification::assertSentOnDemand(ApplicationReceived::class);
        Notification::assertSentTimes(NewApplication::class, 1);
        $this->assertAudited('applications.received');

        // Applying again for the same programme updates the open application.
        $this->apply(['phone' => '0831112222'])->assertOk();
        $this->assertSame(1, $this->in($this->ubuntu, fn () => Application::query()->count()));
        $this->assertSame('+27831112222', $this->in($this->ubuntu, fn () => Application::query()->value('phone')));
        // Lebone has no site and sees none of Ubuntu's applications.
        $this->apply([], 'lebone.simuwork.test')->assertNotFound();
        $this->assertSame(0, $this->in($this->lebone, fn () => Application::query()->count()));
    }

    /** U7-3a: the ID photo is read on our server and fills the form; names must match; certified copies are dated. */
    public function test_an_sa_id_photo_is_read_names_must_match_and_certified_copies_are_dated(): void
    {
        Storage::fake('local');
        $this->publish();
        $photo = fn (string $f) => UploadedFile::fake()->createWithContent($f, (string) file_get_contents(base_path("tests/fixtures/{$f}")));
        // 20 Dec 2026: an ID that cannot be read is no dead end: the form opens and the number is typed (tested below).
        $this->fresh()->post($this->site('/apply/id'), ['programme' => 'technical-support', 'id_photo' => $photo('blurry.jpg')])
            ->assertOk()->assertSee('We could not read your ID automatically')->assertSee('SA ID number (13 digits)');
        $this->fresh()->post($this->site('/apply/id'), ['programme' => 'technical-support', 'id_photo' => UploadedFile::fake()->createWithContent('id.txt', 'not a photo')])
            ->assertStatus(422)->assertSee('Upload a photo (JPEG or PNG) or a PDF of your ID');

        // OB-10: the back of a smart ID card is read from its barcodes (an invented specimen card, not a real person).
        $this->fresh()->post($this->site('/apply/id'), ['programme' => 'technical-support', 'id_photo' => $photo('id-card-back.jpg')])
            ->assertOk()->assertSee('number ending 9089')->assertSee('value="Thando James"', false)->assertSee('value="Specimen"', false);
        Carbon::setTestNow(now()->addMinutes(11)); // the ID photo limit is 10 a visitor every 10 minutes

        $page = $this->fresh()->post($this->site('/apply/id'), ['programme' => 'technical-support', 'id_photo' => $photo('id-card.jpg')])
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertSee('number ending 9087')->assertSee('value="Sipho John"', false)->assertSee('value="Ndlovu"', false)->getContent();
        $this->assertStringNotContainsString('8001015009087', (string) $page);
        preg_match('/name="id_scan" value="([^"]+)"/', (string) $page, $m);
        $token = html_entity_decode($m[1]);
        $form = ['programme' => 'technical-support', 'id_type' => 'sa_id', 'id_scan' => $token, 'first_names' => 'Sipho', 'surname' => 'Ndlovu', 'id_number' => '0000000000000',
            'phone' => '082 555 0101', 'consent' => '1', 't' => Crypt::encryptString((string) (time() - 60))];

        $this->fresh()->post($this->site('/apply'), ['surname' => 'Mkhize'] + $form)->assertStatus(422)->assertSee('This does not match the name on your ID');
        $this->fresh()->post($this->site('/apply'), ['certified_copy' => $photo('id-card.jpg'), 'certified_on' => '2026-07-01'] + $form)->assertStatus(422)->assertSee('more than 6 months ago');
        $this->fresh()->post($this->site('/apply'), ['certified_copy' => $photo('id-card.jpg'), 'certified_on' => '2026-10-15'] + $form)->assertOk()->assertSee('Thank you, Sipho!');

        $app = $this->in($this->ubuntu, fn () => Application::query()->firstOrFail());
        $this->assertSame('9087', $app->id_last4); // the number came from the photo, not the form
        $this->assertEquals(['id_read' => true, 'names_match' => true, 'certified' => 'warn', 'existing_learner' => false], $app->checks);
        $this->assertSame('2026-10-15', $app->certified_on?->toDateString());
        $this->assertNotNull($app->submitted_ip);
        $this->assertStringNotContainsString('REPUBLIC', (string) Storage::disk('local')->get((string) $app->id_document_path)); // stored encrypted

        $list = $this->fresh()->getJson($this->url('/applications'), $this->bearer($this->admin))->assertOk()->json('data.0');
        $this->assertSame([true, true, 'warn'], [$list['has_id_document'], $list['has_certified_copy'], $list['checks']['certified']]);
        $this->fresh()->get($this->url("/applications/{$app->id}/documents/id"), $this->bearer($this->admin))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->assertAudited('applications.document_viewed');
    }

    /** Srini, 20 Dec 2026: an ID photo that cannot be read must not stop anyone applying. */
    public function test_an_unreadable_id_photo_is_kept_and_the_number_is_typed(): void
    {
        Storage::fake('local');
        $this->publish();
        $photo = UploadedFile::fake()->createWithContent('blurry.jpg', (string) file_get_contents(base_path('tests/fixtures/blurry.jpg')));
        $page = (string) $this->fresh()->post($this->site('/apply/id'), ['programme' => 'technical-support', 'id_photo' => $photo])->assertOk()->getContent();
        preg_match('/name="id_scan" value="([^"]+)"/', $page, $m);
        $form = ['programme' => 'technical-support', 'id_type' => 'sa_id', 'id_scan' => html_entity_decode($m[1]), 'first_names' => 'Thandiwe', 'surname' => 'Mokoena',
            'phone' => '082 555 0103', 'consent' => '1', 't' => Crypt::encryptString((string) (time() - 60))];

        $this->fresh()->post($this->site('/apply'), $form + ['id_number' => '8001014009084'])->assertStatus(422)->assertSee('This SA ID number is not valid')->assertDontSee('8001014009084');
        // The ID file is also the certified copy: only the stamp date is asked for.
        $this->fresh()->post($this->site('/apply'), $form + ['id_number' => '8001014009088', 'start' => now()->subDay()->toDateString()])->assertStatus(422)->assertSee('Choose today or a date after today');
        $this->fresh()->post($this->site('/apply'), $form + ['id_number' => '8001014009088', 'cv' => UploadedFile::fake()->createWithContent('cv.txt', 'hello')])->assertStatus(422)->assertSee('Upload your CV as a PDF or Word file');
        // The ID file is also the certified copy: only the stamp date is asked for. A CV and a start date are added.
        $this->fresh()->post($this->site('/apply'), $form + ['id_number' => '800101 4009 088', 'certified_same' => '1', 'certified_on' => now()->subMonth()->toDateString(),
            'start' => now()->addMonth()->toDateString(), 'cv' => UploadedFile::fake()->createWithContent('cv.pdf', "%PDF-1.4\n%%EOF")])
            ->assertOk()->assertSee('Thank you, Thandiwe!')->assertSee('Your reference:')->assertSee('What happens next');
        $app = $this->in($this->ubuntu, fn () => Application::query()->firstOrFail());
        $this->assertSame('9088', $app->id_last4);
        $this->assertEquals(['id_read' => false, 'certified' => 'ok', 'existing_learner' => false], $app->checks);
        $this->assertNotNull($app->id_document_path);
        $this->assertSame($app->id_document_path, $app->certified_copy_path);
        $this->assertNotNull($app->cv_path);
        $row = $this->fresh()->getJson($this->url('/applications'), $this->bearer($this->admin))->assertOk()->json('data.0');
        $this->assertSame([true, true, now()->addMonth()->toDateString()], [$row['certified_same'], $row['has_cv'], $row['start']]);
        $this->fresh()->get($this->url("/applications/{$app->id}/documents/cv"), $this->bearer($this->admin))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        // The menu shows how many applications wait for a call.
        $this->fresh()->getJson($this->url('/nav/counts'), $this->bearer($this->admin))->assertOk()->assertJsonPath('data', ['admin.applications' => 1]);
    }

    /** OB-11 (Varad #6, #14, #15, #16): a Word CV opens on the page as a PDF; the form checks fields before sending. */
    public function test_ob11_a_word_cv_shows_as_a_pdf_and_the_form_checks_before_sending(): void
    {
        Storage::fake('local');
        $this->publish();
        $page = (string) $this->fresh()->get($this->site('/apply?passport=1'))->assertOk()->getContent();
        $this->assertStringNotContainsString('novalidate', $page); // the browser checks required fields, patterns and dates first
        $this->assertStringContainsString('min="'.today()->subMonths(6)->toDateString().'" max="'.today()->toDateString().'"', $page);
        $this->assertStringContainsString('accept=".pdf,.doc,.docx,', $page);
        $this->assertStringContainsString('<span class="go-busy">Sending…</span>', $page);
        $this->assertStringContainsString('<span class="go-busy">Reading your ID…</span>', (string) $this->fresh()->get($this->site('/apply'))->getContent());

        $zip = new \ZipArchive;
        $docx = tempnam(sys_get_temp_dir(), 'cv').'.docx';
        $zip->open($docx, \ZipArchive::CREATE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>');
        $zip->addFromString('word/document.xml', '<?xml version="1.0" encoding="UTF-8"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:p><w:r><w:t>Specimen CV</w:t></w:r></w:p></w:body></w:document>');
        $zip->close();
        $form = ['programme' => 'technical-support', 'id_type' => 'passport', 'id_number' => 'A1234567', 'first_names' => 'Thandiwe', 'surname' => 'Mokoena', 'phone' => '082 555 0103',
            'consent' => '1', 't' => Crypt::encryptString((string) (time() - 60)), 'id_photo' => UploadedFile::fake()->createWithContent('passport.pdf', "%PDF-1.4\n%%EOF"),
            'certified_same' => '1', 'certified_on' => now()->subMonth()->toDateString(), 'cv' => UploadedFile::fake()->createWithContent('cv.docx', (string) file_get_contents($docx))];
        $this->fresh()->post($this->site('/apply'), $form)->assertOk()->assertSee('Thank you, Thandiwe!');
        @unlink($docx);
        $app = $this->in($this->ubuntu, fn () => Application::query()->firstOrFail());
        $this->fresh()->get($this->url("/applications/{$app->id}/documents/cv"), $this->bearer($this->admin))->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document');
        $pdf = $this->fresh()->get($this->url("/applications/{$app->id}/documents/cv?as=pdf"), $this->bearer($this->admin))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', (string) $pdf->getContent());
    }

    /** OB-13 (Varad #1, #2): files already uploaded are kept when the form comes back with a mistake; the email says what is wrong. */
    public function test_ob13_uploaded_files_are_kept_when_the_form_comes_back(): void
    {
        Storage::fake('local');
        $this->publish();
        $this->assertStringContainsString('<span class="need" id="email_need">Enter an email address like name@example.com', (string) $this->fresh()->get($this->site('/apply?passport=1'))->getContent());
        $form = ['programme' => 'technical-support', 'id_type' => 'passport', 'id_number' => 'A1234567', 'first_names' => 'Thandiwe', 'surname' => 'Mokoena', 'phone' => '082 555 0103',
            'consent' => '1', 't' => Crypt::encryptString((string) (time() - 60)), 'certified_same' => '1', 'certified_on' => now()->subMonth()->toDateString()];
        $page = (string) $this->fresh()->post($this->site('/apply'), $form + ['email' => 'not-an-email',
            'id_photo' => UploadedFile::fake()->createWithContent('passport.pdf', "%PDF-1.4\n%%EOF"), 'cv' => UploadedFile::fake()->createWithContent('my-cv.pdf', "%PDF-1.4\n%%EOF")])
            ->assertStatus(422)->assertSee('Enter a valid email address')->assertSee('We kept your file my-cv.pdf')->assertSee('We kept your file passport.pdf')->getContent();
        preg_match('/name="kept_cv" value="([^"]+)"/', $page, $cv);
        preg_match('/name="kept_id_photo" value="([^"]+)"/', $page, $photo);
        $this->assertStringNotContainsString('id="id_photo" name="id_photo" type="file" accept="image/jpeg,image/png,application/pdf" required', $page);
        // A token for one kind of file does not work for another.
        $this->fresh()->post($this->site('/apply'), $form + ['kept_id_photo' => html_entity_decode($cv[1])])->assertStatus(422);
        $this->fresh()->post($this->site('/apply'), $form + ['email' => 'thandiwe@example.com', 'kept_cv' => html_entity_decode($cv[1]), 'kept_id_photo' => html_entity_decode($photo[1])])
            ->assertOk()->assertSee('Thank you, Thandiwe!');
        $app = $this->in($this->ubuntu, fn () => Application::query()->firstOrFail());
        $this->assertStringStartsWith('applications/kept/', (string) $app->cv_path);
        $this->assertStringStartsWith('applications/kept/', (string) $app->id_document_path);
        $this->fresh()->get($this->url("/applications/{$app->id}/documents/cv"), $this->bearer($this->admin))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_reading_tries_harder_and_spots_a_sample_number(): void
    {
        $this->assertTrue(IdReader::badCheckDigit("Identity Number\n8001014009084"));
        $this->assertFalse(IdReader::badCheckDigit("Identity Number\n8001014009088"));
        $reader = new IdReader;
        $sideways = (string) tempnam(sys_get_temp_dir(), 'id');
        $img = imagecreatefromjpeg(base_path('tests/fixtures/id-card.jpg'));
        $this->assertNotFalse($img);
        imagejpeg((imagerotate($img, 90, 0) ?: $img), $sideways, 90);
        $this->assertSame('8001015009087', $reader->read($sideways, 'image/jpeg')['id_number'] ?? null); // a photo taken sideways
        @unlink($sideways);
    }

    public function test_a_passport_applicant_uploads_the_photo_page(): void
    {
        Storage::fake('local');
        $this->publish();
        $this->get($this->site('/apply?passport=1'))->assertOk()->assertSee('Passport number');
        $form = ['programme' => 'technical-support', 'id_type' => 'passport', 'id_number' => 'A1234567', 'first_names' => 'Amara', 'surname' => 'Okafor',
            'phone' => '082 555 0102', 'consent' => '1', 't' => Crypt::encryptString((string) (time() - 60))];
        $this->fresh()->post($this->site('/apply'), $form)->assertStatus(422)->assertSee('photo page');
        $this->fresh()->post($this->site('/apply'), $form + ['id_photo' => UploadedFile::fake()->createWithContent('p.jpg', (string) file_get_contents(base_path('tests/fixtures/id-card.jpg')))])->assertOk();
        $this->assertSame(['id_read' => false, 'existing_learner' => false], $this->in($this->ubuntu, fn () => Application::query()->firstOrFail()->checks));
    }

    public function test_the_form_explains_mistakes_without_echoing_the_id_number(): void
    {
        $this->publish();
        $this->apply(['id_scan' => null, 'id_number' => '8001015009088'])->assertStatus(422)->assertSee('Start with a photo of your SA ID')->assertDontSee('8001015009088');
        $bad = $this->apply(['phone' => '12', 'consent' => null])->assertStatus(422);
        $bad->assertSee('Enter a South African mobile number')->assertSee('Tick the box')->assertSee('value="Thando"', false);
        $bad->assertDontSee('8001015009088');
        $this->assertSame(0, $this->in($this->ubuntu, fn () => Application::query()->count()));
    }

    public function test_bots_are_thanked_and_ignored(): void
    {
        $this->publish();
        $this->apply(['website' => 'http://spam.example'])->assertOk()->assertSee('Thank you');
        $this->apply(['t' => Crypt::encryptString((string) time())])->assertOk(); // filled in faster than a person can
        $this->apply(['t' => 'forged'])->assertOk();
        $this->assertSame(0, $this->in($this->ubuntu, fn () => Application::query()->count()));
        for ($i = 0; $i < 5; $i++) {
            $this->apply(['phone' => '1']);
        }
        $this->apply()->assertStatus(429)->assertSee('Too many tries');
    }

    public function test_accepting_creates_the_learner_enrols_them_and_sends_the_invite(): void
    {
        $this->publish();
        $this->apply()->assertOk();
        $list = $this->fresh()->getJson($this->url('/applications'), $this->bearer($this->admin))->assertOk()->assertJsonPath('counts.new', 1)
            ->assertJsonPath('data.0.id_last4', '9087')->assertJsonMissingPath('data.0.id_number_encrypted');
        $id = $list->json('data.0.id');

        $this->fresh()->patchJson($this->url("/applications/{$id}"), ['status' => 'contacted', 'note' => 'Called, coming Monday'], $this->bearer($this->admin))
            ->assertOk()->assertJsonPath('data.status', 'contacted');
        $this->assertAudited('applications.moved');

        $centre = (string) $this->in($this->ubuntu, fn () => Centre::query()->value('id'));
        $cohort = $this->in($this->ubuntu, fn () => Cohort::query()->create(['name' => 'TS Feb', 'centre_id' => $centre, 'programme_id' => $this->programme,
            'programme_version_id' => DB::table('programme_versions')->where('programme_id', $this->programme)->where('status', 'published')->value('id'),
            'starts_on' => '2027-02-03', 'join_code' => 'TSFEB1', 'join_open' => true]));
        $other = $this->in($this->ubuntu, fn () => Cohort::query()->create(['name' => 'Drones', 'centre_id' => $centre, 'programme_id' => DB::table('programmes')->where('code', 'drone-piloting-repairs')->value('id'),
            'programme_version_id' => $cohort->programme_version_id, 'starts_on' => '2027-02-03', 'join_code' => 'DRN001', 'join_open' => true]));
        $this->fresh()->postJson($this->url("/applications/{$id}/accept"), ['cohort_id' => $other->id], $this->bearer($this->admin))->assertJsonValidationErrors('cohort_id');

        $r = $this->fresh()->postJson($this->url("/applications/{$id}/accept"), ['cohort_id' => $cohort->id], $this->bearer($this->admin))->assertOk()
            ->assertJsonPath('data.status', 'accepted');
        $this->assertNotNull($r->json('invite_url'));
        $learner = $this->in($this->ubuntu, fn () => Learner::query()->findOrFail($r->json('learner_id')));
        $this->assertSame('Thando', $learner->first_names);
        $this->assertSame('9087', $learner->id_last4);
        $this->assertTrue($this->in($this->ubuntu, fn () => Enrolment::query()->where('learner_id', $learner->id)->where('cohort_id', $cohort->id)->exists()));
        $this->assertAudited('applications.accepted');
        $this->fresh()->postJson($this->url("/applications/{$id}/accept"), ['cohort_id' => $cohort->id], $this->bearer($this->admin))->assertStatus(422);

        $csv = $this->fresh()->get($this->url('/applications.csv'), $this->bearer($this->admin))->assertOk()->streamedContent();
        $this->assertStringContainsString('Thando,Mokoena,9087', $csv);
        $this->assertStringContainsString('"Highest school or study level","How they heard about us"', $csv); // OB-13 (Varad #17)
        $this->assertStringContainsString(',Accepted,Thando,Mokoena,9087,"082 123 4567",', $csv);
        $this->assertStringContainsString('"Grade 12 (matric)",WhatsApp', $csv);
        $this->assertDoesNotMatchRegularExpression("/'\\+27/", $csv);
        $this->assertStringNotContainsString(self::SA_ID, $csv);

        [, $facilitator] = $this->person($this->ubuntu, 'facilitator');
        $this->fresh()->getJson($this->url('/applications'), $this->bearer($facilitator))->assertForbidden();
    }

    public function test_old_applications_that_did_not_enrol_are_deleted(): void
    {
        $this->publish();
        $this->apply()->assertOk();
        Carbon::setTestNow('2028-03-01 09:00:00');
        $this->artisan('applications:purge')->assertSuccessful();
        $this->assertSame(0, $this->in($this->ubuntu, fn () => Application::query()->count()));
    }

    public function test_visitors_can_try_a_simulator_without_signing_up_unless_the_provider_switches_it_off(): void
    {
        $this->fresh()->getJson('http://ubuntu.simuwork.test/api/v1/site/taster')->assertNotFound(); // no published site yet
        app(TenantContext::class)->runAs(null, function (): void { // HQ publishes a short simulator
            $version = ProgrammeVersion::query()->where('programme_id', $this->programme)->where('status', 'published')->firstOrFail();
            $catalogue = app(ActivityCatalogue::class);
            $a = $catalogue->create($version, ['kind' => 'scenario', 'code' => 'TS-S99', 'title' => 'A quick fix', 'weight' => 1, 'required' => true], []);
            $catalogue->publish($a);
            $a->update(['minutes' => 3, 'content' => ScenarioContent::clean(['scene' => 'pc-bench', 'pass_mark' => 70, 'job' => null, 'steps' => [
                ['id' => 'unplug', 'type' => 'tap', 'target' => 'wall-switch', 'prompt' => 'Make it safe.'],
            ]])[0]]);
        }, platform: true);
        app(TenantContext::class)->clear();
        $this->publish();
        $this->fresh()->getJson('http://ubuntu.simuwork.test/api/v1/site/taster')->assertOk()->assertJsonPath('data.scenario.title', 'A quick fix')->assertJsonStructure(['data' => ['academy', 'programme' => ['title', 'slug'], 'scenario' => ['id', 'title', 'content' => ['steps']]]]);
        $this->get($this->site())->assertSee('Try a simulator now');
        $this->publish(['taster' => ['enabled' => false]]);
        $this->fresh()->getJson('http://ubuntu.simuwork.test/api/v1/site/taster')->assertNotFound();
        $this->get($this->site())->assertDontSee('Try a simulator now');
    }

    public function test_every_programme_page_has_its_own_guided_taster_and_applying_after_it_is_recorded(): void
    {
        app(TenantContext::class)->runAs(null, function (): void { // two published simulators in the programme
            $version = ProgrammeVersion::query()->where('programme_id', $this->programme)->where('status', 'published')->firstOrFail();
            $catalogue = app(ActivityCatalogue::class);
            foreach ([['TS-S98', 'A long fix', 9], ['TS-S99', 'A quick fix', 3]] as [$code, $title, $min]) {
                $a = $catalogue->create($version, ['kind' => 'scenario', 'code' => $code, 'title' => $title, 'weight' => 1, 'required' => true], []);
                $catalogue->publish($a);
                $a->update(['minutes' => $min, 'content' => ScenarioContent::clean(['scene' => 'pc-bench', 'pass_mark' => 70, 'job' => null, 'steps' => [
                    ['id' => 'unplug', 'type' => 'tap', 'target' => 'wall-switch', 'prompt' => 'Make it safe.', 'why' => 'Power off before you open a PC.'],
                ]])[0]]);
            }
        }, platform: true);
        app(TenantContext::class)->clear();
        $this->publish();

        // The programme row, the programme page and the hero card all lead to that programme's guided taster.
        $this->get($this->site())->assertSee('href="/try/technical-support"', false)->assertSee('Try this job, guided');
        $this->get($this->site('/programmes/technical-support'))->assertSee('href="/try/technical-support"', false)->assertSee('guided, no sign-up');
        // By default the shortest simulator; the academy can pick another for the programme, and nothing else is accepted.
        $taster = 'http://ubuntu.simuwork.test/api/v1/site/taster?programme=technical-support';
        $this->fresh()->getJson($taster)->assertOk()->assertJsonPath('data.scenario.code', 'TS-S99')->assertJsonPath('data.others', []);
        $this->publish(['taster' => ['per' => ['technical-support' => 'TS-S98', 'robotics' => 'TS-S99']]]);
        $this->assertSame(['technical-support' => 'TS-S98'], $this->in($this->ubuntu, fn () => Tenant::query()->findOrFail($this->ubuntu->id)->site['taster']['per']));
        $this->fresh()->getJson($taster)->assertOk()->assertJsonPath('data.scenario.code', 'TS-S98');
        $this->fresh()->getJson('http://ubuntu.simuwork.test/api/v1/site/taster?programme=no-such-programme')->assertNotFound();
        // "Apply" after trying marks where the visitor heard of the academy.
        $this->get($this->site('/apply/technical-support?from=try'))->assertSee('name="heard_from" value="taster"', false);
        $this->apply(['heard_from' => 'taster'])->assertOk()->assertSee('Thank you, Thando!');
        $this->assertSame('taster', $this->in($this->ubuntu, fn () => Application::query()->value('heard_from')));
    }

    public function test_the_bare_domain_has_the_platform_landing_page_and_admin_still_signs_in(): void
    {
        config(['tenancy.contact_email' => 'hello@simuwork.test']);
        foreach (['http://simuwork.test/', 'http://www.simuwork.test/'] as $url) {
            $page = $this->fresh()->get($url)->assertOk()->assertSee('Run your whole training business on one platform.')
                ->assertSee('mailto:hello@simuwork.test', false)->assertSee('Technical Support')
                ->assertSee('<a href="https://www.mayuraconsultancy.com" rel="noopener">'.self::FOOTER.'</a>', false);
            $this->assertStringNotContainsString('<script src', (string) $page->getContent());
        }
        $this->fresh()->get('http://admin.simuwork.test/')->assertRedirect('/sign-in');
        $this->fresh()->get('http://simuwork.test/robots.txt')->assertSee('Allow: /');
        // Once an academy publishes its site with the taster on, the landing page links to it.
        $this->publish();
        $this->fresh()->get('http://simuwork.test/')->assertOk();
    }

    public function test_lp1a_the_platform_website_has_its_five_pages_each_with_the_demo_form_and_the_locked_footer(): void
    {
        config(['tenancy.contact_email' => 'hello@simuwork.test']);
        $pages = ['/' => 'Run your whole training business on one platform.', '/training-providers' => 'Ten stages. One record.',
            '/quality-bodies' => 'Oversight is hard. Traceable evidence makes it easier.', '/learners' => 'From your application to your certificate.',
            '/pricing' => 'Pay per programme, per learner seat.'];
        foreach ($pages as $path => $headline) {
            $html = (string) $this->fresh()->get('http://simuwork.test'.$path)->assertOk()->assertSee($headline, false)->getContent();
            $this->assertStringContainsString('<form class="demo" method="post" action="/demo">', $html, $path);
            $this->assertStringContainsString('<a href="https://www.mayuraconsultancy.com" rel="noopener">'.self::FOOTER.'</a>', $html, $path);
            $this->assertStringNotContainsString('<script', $html, $path); // no JavaScript at all
            $this->assertLessThan(16_000, strlen((string) gzencode($html, 6)), $path); // what a phone downloads
            // Title-case menu, with the page marked; every button goes somewhere.
            foreach (['For Training Providers', 'For Quality Bodies', 'For Learners', 'Pricing', 'Sign In', 'Book a Demo'] as $item) {
                $this->assertStringContainsString('>'.$item.'</a>', $html, "{$path}: {$item}");
            }
            $this->assertDoesNotMatchRegularExpression('/<a(?![^>]*href=)[^>]*>/', $html, "{$path}: a link that goes nowhere");
            $this->assertStringNotContainsString('{{', $html, $path);
            if (is_string(getenv('WT_DUMP')) && getenv('WT_DUMP') !== '') {
                file_put_contents(getenv('WT_DUMP').'/lp'.str_replace('/', '-', $path === '/' ? '/home' : $path).'.html', $html);
            }
        }
        // Real programmes and the live count; the sample academy figures say so.
        $home = (string) $this->fresh()->get('http://simuwork.test/')->getContent();
        $this->assertStringContainsString('id="programmes"', $home);
        $this->assertStringContainsString('Sample academy data', $home);
        // The trial button only when HQ allows academies to sign up themselves.
        BillingSetting::current()->update(['public_signup' => false]);
        $this->assertStringNotContainsString('-Day Trial', (string) $this->fresh()->get('http://simuwork.test/pricing')->getContent());
        BillingSetting::current()->update(['public_signup' => true, 'trial_days' => 30]);
        $this->fresh()->get('http://simuwork.test/pricing')->assertSee('Start a Free 30-Day Trial')->assertSee('href="https://admin.simuwork.test/start"', false);
        // Only on the platform's own domain: an academy's site and HQ have none of these pages.
        $this->publish();
        foreach (array_keys($pages) as $path) {
            if ($path !== '/') {
                $this->fresh()->get($this->site($path))->assertNotFound();
                $this->fresh()->get('http://admin.simuwork.test'.$path)->assertNotFound();
            }
        }
        $this->fresh()->get('http://simuwork.test/sitemap.xml')->assertOk()->assertSee('https://simuwork.test/quality-bodies');
        $this->fresh()->get('http://simuwork.test/robots.txt')->assertSee('Sitemap: https://simuwork.test/sitemap.xml');
    }

    public function test_ob1_book_a_demo_is_a_form_that_reaches_hq(): void
    {
        Notification::fake();
        config(['tenancy.contact_email' => 'hello@simuwork.test']);
        $html = (string) $this->fresh()->get('http://simuwork.test/')->assertOk()->getContent();
        $this->assertStringContainsString('<form class="demo" method="post" action="/demo">', $html);
        $this->assertStringContainsString('<!--email_off--><a href="mailto:hello@simuwork.test">', $html); // Cloudflare leaves it alone
        $this->assertStringNotContainsString('href="mailto:hello@simuwork.test?subject', $html);
        $form = ['name' => 'Lerato Dube', 'academy' => 'Bright Futures Academy', 'email' => 'lerato@bright.test', 'learners' => 120, 'message' => 'IT programmes', 'consent' => '1'];
        $this->fresh()->post('http://simuwork.test/demo', $form + ['t' => Crypt::encryptString((string) time())])->assertOk()->assertSee('Thank you. We will be in touch.'); // too fast: a bot
        $this->assertSame(0, DemoRequest::query()->count());
        // LP-1a: a visitor who has read a few pages can still book (the form has its own counter).
        foreach (range(1, 12) as $i) {
            $this->fresh()->get('http://simuwork.test/'.(['', 'pricing', 'learners'][$i % 3]))->assertOk();
        }
        $this->fresh()->post('http://simuwork.test/demo', $form + ['t' => Crypt::encryptString((string) (time() - 20))])->assertOk()->assertSee('Thank you. We will be in touch.');
        $this->assertSame(['Bright Futures Academy', 120], [DemoRequest::query()->value('academy'), DemoRequest::query()->value('learners')]);
        Notification::assertSentOnDemand(DemoRequested::class);
        $this->fresh()->post($this->site('/demo'), $form + ['t' => Crypt::encryptString((string) (time() - 20))])->assertNotFound(); // only on the platform's domain
    }

    public function test_the_academy_site_uses_its_brand_and_job_cards_and_never_shows_a_lone_number(): void
    {
        $this->publish(['layout' => 'warm']);
        $html = (string) $this->get($this->site())->assertOk()->getContent();
        $this->assertStringContainsString('class="hero hero-warm"', $html);
        $this->assertGreaterThanOrEqual(2, substr_count($html, 'class="fact"'), 'The facts strip always has company');
        $this->assertStringContainsString('class="rows"', $html);
        $this->assertLessThan(60_000, strlen($html));
    }

    public function test_wt1_a_new_academy_gets_the_jacaranda_design_with_only_real_facts_and_the_locked_footer(): void
    {
        // WT-1 (Srini, 21 Dec 2026): a photo-led design written as the academy, for learners and employers.
        $this->publish(['contact' => ['email' => 'hello@ubuntu.test']]);
        $home = $this->get($this->site())->assertOk();
        $html = (string) $home->getContent();
        $this->assertStringContainsString('class="t-jacaranda themed is-home"', $html);
        $this->assertStringContainsString('We train the people businesses hire.', $html);
        foreach (['id="programmes"', 'id="employers"', 'id="funding"', 'class="j-pick"', 'name="programme" value="technical-support"', '/site-defaults/photos/', '/site-fonts/dm-sans-400.woff2', 'href="mailto:hello@ubuntu.test"'] as $part) {
            $this->assertStringContainsString($part, $html);
        }
        // Nothing invented: no learners yet, so no results section, and no accreditation number until the academy gives one.
        $this->assertStringNotContainsString('class="j-sec j-out"', $html);
        $this->assertStringNotContainsString('Accreditation no.', $html);
        $this->assertStringNotContainsString('<script src', $html);
        $this->assertLessThan(40_000, strlen($html), 'The home page stays light for cheap phones');
        $this->assertStringContainsString("font-src 'self'", (string) $home->headers->get('Content-Security-Policy'));
        if (is_string(getenv('WT_DUMP')) && getenv('WT_DUMP') !== '') {
            file_put_contents(getenv('WT_DUMP').'/home.html', $html);
        }

        // The academy's own facts appear once it fills them in; every page keeps the theme and the locked footer.
        $this->publish(['trust' => ['accreditation' => 'SDP1234/56', 'setas' => 'MICT SETA', 'bbbee' => 'Level 2 contributor']]);
        $this->get($this->site())->assertSee('Accreditation no. SDP1234/56')->assertSee('MICT SETA')->assertSee('Level 2 contributor');
        preg_match('#/programmes/([a-z0-9-]+)#', $html, $m);
        foreach (['/programmes/'.$m[1], '/apply', '/apply?programme=technical-support'] as $path) {
            $page = $this->get($this->site($path))->assertOk()->assertSee('class="t-jacaranda', false)
                ->assertSee('<a class="mcs" href="https://www.mayuraconsultancy.com" rel="noopener">'.self::FOOTER.'</a>', false);
            if (is_string(getenv('WT_DUMP')) && getenv('WT_DUMP') !== '') {
                file_put_contents(getenv('WT_DUMP').'/'.trim(str_replace(['/', '?', '='], '-', $path), '-').'.html', (string) $page->getContent());
            }
        }
        $this->get($this->site('/?lang=zu'))->assertSee('Abaqashi')->assertSee('Faka isicelo ngemizuzu emibili')
            // OB-8: the starter hero, why-us cards and questions in the visitor's language too.
            ->assertSee('Siqeqesha abantu amabhizinisi abaqashayo.')->assertDontSee('We train the people businesses hire.')
            ->assertSee('Ama-simulator omsebenzi')->assertSee('Ngidinga ikhompyutha yami?');
        $this->get($this->site('/?lang=af'))->assertSee('Ons lei die mense op wat besighede aanstel.');

        // WT-1b: four more designs on the same page structure, each with its own fonts, and the locked footer.
        foreach (['editorial' => 'gelasio-600', 'vivid' => 'poppins-700', 'corporate' => 'montserrat-800', 'night' => 'bitter-700'] as $design => $font) {
            Carbon::setTestNow(now()->addMinutes(2)); // publishing is rate-limited
            $this->publish(['layout' => $design]);
            $page = (string) $this->get($this->site())->assertOk()->getContent();
            $this->assertStringContainsString('class="t-'.$design.' themed is-home"', $page);
            $this->assertStringContainsString('/site-fonts/'.$font.'.woff2', $page);
            $this->assertStringContainsString('<a class="mcs" href="https://www.mayuraconsultancy.com" rel="noopener">'.self::FOOTER.'</a>', $page);
            $this->assertStringNotContainsString('<script src', $page);
            $this->assertLessThan(40_000, strlen($page));
            if (is_string(getenv('WT_DUMP')) && getenv('WT_DUMP') !== '') {
                file_put_contents(getenv('WT_DUMP').'/'.$design.'.html', $page);
            }
            $apply = (string) $this->get($this->site('/apply'))->assertOk()->assertSee('class="t-'.$design.' themed"', false)->getContent();
            if ($design === 'night') {
                // OB-8: on Night's light inner pages the header button keeps its own colours and the fields are light.
                $this->assertStringContainsString('.t-night:not(.is-home) .top a:not(.btn)', $apply);
                $this->assertStringContainsString('.t-night:not(.is-home) select', $apply);
            }
            if (is_string(getenv('WT_DUMP')) && getenv('WT_DUMP') !== '') {
                file_put_contents(getenv('WT_DUMP').'/'.$design.'-apply.html', $apply);
            }
        }

        // The older designs still work for academies that chose them.
        Carbon::setTestNow(now()->addMinutes(2));
        $this->publish(['layout' => 'bold']);
        $this->get($this->site())->assertSee('class="hero hero-bold"', false);
    }

    public function test_wt3_sections_can_be_reordered_and_hidden_and_employers_and_about_pages_use_the_academys_words(): void
    {
        $this->publish(['sections' => [['key' => 'employers', 'on' => true], ['key' => 'funding', 'on' => false], ['key' => 'nonsense', 'on' => true]],
            'employers' => ['headline' => 'Hire job-ready technicians', 'text' => 'We train for Durban IT firms.', 'points' => ['Learnerships for your staff', '', 'SETA paperwork handled']],
            'about' => ['headline' => 'Twenty years in Durban', 'text' => "Started in a garage.\n\nNow three centres."], 'contact' => ['email' => 'hi@ubuntu.test']]);
        $home = (string) $this->get($this->site())->assertOk()->getContent();
        $this->assertStringContainsString('id="employers" style="order:1"', $home);
        $this->assertStringNotContainsString('id="funding"', $home, 'A hidden section is left out');
        $this->assertStringContainsString('Hire job-ready technicians', $home);
        $this->assertStringContainsString('href="/employers"', $home);

        $this->get($this->site('/employers'))->assertOk()->assertSee('Hire job-ready technicians')->assertSee('SETA paperwork handled')->assertSee('href="mailto:hi@ubuntu.test"', false)
            ->assertSee('<a class="mcs" href="https://www.mayuraconsultancy.com" rel="noopener">'.self::FOOTER.'</a>', false);
        $this->get($this->site('/about'))->assertOk()->assertSee('Twenty years in Durban')->assertSee('Started in a garage.')->assertSee('Now three centres.')->assertSee('Main campus')
            ->assertSee('<a class="mcs" href="https://www.mayuraconsultancy.com" rel="noopener">'.self::FOOTER.'</a>', false);
        $this->get($this->site('/about?lang=zu'))->assertOk()->assertSee('Lapho siqeqesha khona');
        if (is_string(getenv('WT_DUMP')) && getenv('WT_DUMP') !== '') {
            foreach (['/employers' => 'employers', '/about' => 'about', '/programmes/technical-support' => 'programme-themed'] as $path => $name) {
                file_put_contents(getenv('WT_DUMP').'/'.$name.'.html', (string) $this->get($this->site($path))->getContent());
            }
        }
        $this->get($this->site('/sitemap.xml'))->assertSee('https://ubuntu.simuwork.test/employers', false);

        // Only pictures uploaded here are accepted.
        $draft = $this->fresh()->getJson($this->url('/site'), $this->bearer($this->admin))->json('data.draft');
        $this->fresh()->putJson($this->url('/site'), ['draft' => ['photos' => ['why' => 'https://evil.example/x.jpg']] + $draft], $this->bearer($this->admin))
            ->assertUnprocessable()->assertJsonValidationErrors('photos.why');
    }

    public function test_wt4_centre_staff_write_their_own_centre_page_and_hq_sees_every_academy_website(): void
    {
        $this->publish();
        [$main, $other] = $this->in($this->ubuntu, fn () => [Centre::query()->where('name', 'Main campus')->sole(), Centre::query()->create(['name' => 'Pinetown', 'address' => '1 Old Main Road, Pinetown'])]);
        // A centre manager works at Pinetown only.
        [$cm, $cmToken] = $this->person($this->ubuntu, 'centre_manager', ['email' => 'cm@ubuntu.test']);
        $this->in($this->ubuntu, fn () => DB::table('role_user')->where('user_id', $cm->id)->update(['centre_id' => $other->id]));

        $this->fresh()->getJson($this->url('/centre-pages'), $this->bearer($cmToken))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Pinetown')
            ->assertJsonPath('data.0.url', 'https://ubuntu.simuwork.test/centres/pinetown');
        $this->assertContains($this->fresh()->putJson($this->url("/centre-pages/{$main->id}"), ['about' => 'Not mine'], $this->bearer($cmToken))->status(), [403, 404]); // another centre is out of reach
        $this->fresh()->putJson($this->url("/centre-pages/{$other->id}"), ['about' => "Next to the taxi rank.\n\nFree Wi-Fi for learners.", 'hours' => 'Mon–Fri 08:00–17:00',
            'whatsapp' => '082 555 1234', 'photo' => 'https://evil.example/x.jpg'], $this->bearer($cmToken))->assertUnprocessable()->assertJsonValidationErrors('photo');
        $this->fresh()->putJson($this->url("/centre-pages/{$other->id}"), ['about' => "Next to the taxi rank.\n\nFree Wi-Fi for learners.", 'hours' => 'Mon–Fri 08:00–17:00', 'whatsapp' => '082 555 1234'],
            $this->bearer($cmToken))->assertOk()->assertJsonPath('data.hours', 'Mon–Fri 08:00–17:00');
        $this->assertAudited('centre.page.updated');

        $page = $this->fresh()->get($this->site('/centres/pinetown'))->assertOk()->assertSee('Pinetown')->assertSee('Next to the taxi rank.')->assertSee('Free Wi-Fi for learners.')
            ->assertSee('Mon–Fri 08:00–17:00')->assertSee('https://wa.me/27825551234', false)->assertSee('1 Old Main Road, Pinetown')->assertSee('/apply?centre='.$other->id, false)
            ->assertSee('<a class="mcs" href="https://www.mayuraconsultancy.com" rel="noopener">'.self::FOOTER.'</a>', false);
        $this->assertStringNotContainsString('<script src', (string) $page->getContent());
        if (is_string(getenv('WT_DUMP')) && getenv('WT_DUMP') !== '') {
            file_put_contents(getenv('WT_DUMP').'/centre.html', (string) $page->getContent());
        }
        $this->fresh()->get($this->site('/about'))->assertSee('href="/centres/pinetown"', false);
        $this->fresh()->get($this->site('/apply?centre='.$other->id))->assertOk()->assertSee('value="'.$other->id.'"', false);
        $this->fresh()->get($this->site('/sitemap.xml'))->assertSee('https://ubuntu.simuwork.test/centres/main-campus', false);

        // The academy admin can hide a centre's page; it then leaves the website.
        $this->fresh()->putJson($this->url("/centre-pages/{$other->id}"), ['show' => false], $this->bearer($this->admin))->assertOk();
        $this->fresh()->get($this->site('/centres/pinetown'))->assertNotFound();

        // HQ sees every academy's website.
        [, $hq] = $this->person(null, 'super_admin', ['email' => 'srini@hq.test']);
        $rows = collect($this->fresh()->getJson('http://admin.simuwork.test/api/v1/platform/websites', $this->bearer($hq))->assertOk()->json('data'));
        $ubuntu = $rows->firstWhere('name', $this->ubuntu->name);
        $this->assertSame('https://ubuntu.simuwork.test', $ubuntu['url']);
        $this->assertSame('jacaranda', $ubuntu['layout']);
        $this->assertTrue($ubuntu['live']);
        $this->assertContains($this->fresh()->getJson($this->url('/platform/websites'), $this->bearer($this->admin))->status(), [403, 404]); // HQ only
    }

    public function test_ob7_a_learnership_opening_has_its_own_page_and_apply_link_tags_applicants_and_shares_a_cv_only_with_consent(): void
    {
        Storage::fake('local');
        $this->publish();
        $h = $this->bearer($this->admin) + ['Accept' => 'application/json'];
        $centre = $this->in($this->ubuntu, fn () => (string) Centre::query()->value('id'));
        $project = (string) $this->fresh()->postJson($this->url('/projects'), ['name' => 'MICT TS 2027', 'funding_seta' => 'MICT SETA', 'type' => 'learnership', 'programme_ids' => [$this->programme],
            'centre_ids' => [$centre], 'intake_target' => 25, 'starts_on' => '2027-04-01', 'ends_on' => '2028-03-31', 'allowance' => 3500], $h)->assertCreated()->json('data.id');
        $company = (string) $this->fresh()->postJson($this->url('/companies'), ['name' => 'Vodacom'], $h)->json('data.id');
        $this->fresh()->postJson($this->url("/projects/{$project}/companies"), ['company_id' => $company], $h)->assertOk();

        // A programme outside the project is refused; the opening is made, then opened.
        $this->fresh()->postJson($this->url('/openings'), ['title' => 'Cellphone repair learnership', 'programme' => 'cellphone-repair', 'project_id' => $project], $h)->assertUnprocessable()->assertJsonValidationErrors('programme');
        $op = $this->fresh()->postJson($this->url('/openings'), ['title' => 'IT Technical Support learnership 2027', 'programme' => 'technical-support', 'project_id' => $project, 'company_id' => $company,
            'centre_id' => $centre, 'summary' => 'A year of learning with a workplace at Vodacom.', 'requirements' => "Grade 12\nAged 18 to 35\nNot working or studying", 'seats' => 25, 'closes_on' => '2027-02-28'], $h)
            ->assertCreated()->assertJsonPath('data.status', 'draft')->assertJsonPath('data.slug', 'it-technical-support-learnership-2027')->json('data');
        $this->assertAudited('openings.created');
        $this->get($this->site('/openings/'.$op['slug']))->assertNotFound(); // a draft is not public
        $this->fresh()->patchJson($this->url("/openings/{$op['id']}"), ['title' => $op['title'], 'programme' => 'technical-support', 'project_id' => $project, 'company_id' => $company, 'closes_on' => '2027-02-28', 'status' => 'open'], $h)
            ->assertOk()->assertJsonPath('data.taking', true);

        // Its own page, on the home page, in the sitemap; the apply link fixes the programme.
        $this->get($this->site('/openings/'.$op['slug']))->assertOk()->assertSee('IT Technical Support learnership 2027')->assertSee('MICT SETA learnership')->assertSee('Vodacom')
            ->assertSee('R 3 500 a month')->assertSee('A year of learning with a workplace at Vodacom.')->assertSee('Aged 18 to 35')->assertSee('"@type":"JobPosting"', false)->assertSee('/apply?opening='.$op['slug'], false);
        $this->get($this->site('/'))->assertOk()->assertSee('Learnerships open now')->assertSee('IT Technical Support learnership 2027');
        $this->get($this->site('/sitemap.xml'))->assertSee('/openings/'.$op['slug']);
        $this->get($this->site('/apply?opening='.$op['slug']))->assertOk()->assertSee('You are applying for: IT Technical Support learnership 2027')->assertSee('name="opening" value="'.$op['slug'].'"', false);

        // Two applicants: one agrees to share the CV with Vodacom, one doesn't.
        $cv = fn () => UploadedFile::fake()->createWithContent('cv.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");
        $this->apply(['opening' => $op['slug'], 'programme' => 'python-programmer', 'cv' => $cv(), 'cv_share' => '1'])->assertOk()->assertSee('IT Technical Support learnership 2027');
        $other = '9001015009082';
        $this->apply(['opening' => $op['slug'], 'cv' => $cv(), 'first_names' => 'Lerato', 'surname' => 'Dube', 'id_number' => $other,
            'id_scan' => ApplyId::tokenFor(['id_number' => $other, 'surname' => 'DUBE', 'first_names' => 'LERATO', 'date_of_birth' => '1990-01-01', 'gender' => 'female', 'citizenship' => 'sa'], 'applications/ids/test2.bin')])->assertOk();
        $list = $this->fresh()->getJson($this->url('/applications?opening='.$op['id']), $h)->assertOk()->json('data');
        $this->assertCount(2, $list);
        $byName = collect($list)->keyBy('first_names');
        $this->assertSame('technical-support', $byName['Thando']['programme']['code']); // the opening's programme, whatever was sent
        $this->assertSame(['id' => $op['id'], 'title' => 'IT Technical Support learnership 2027', 'project' => 'MICT TS 2027'], $byName['Thando']['opening']);
        $this->assertTrue($byName['Thando']['cv_shared']);
        $this->assertFalse($byName['Lerato']['cv_shared']);
        $this->fresh()->getJson($this->url('/openings'), $h)->assertOk()->assertJsonPath('data.0.applications', 2)->assertJsonPath('data.0.cv_shared', 1);

        // The company sees the CV only of the applicant who agreed.
        [$user, $contact] = $this->person($this->ubuntu, 'company_contact', ['email' => 'thabo@vodacom.test']);
        $this->in($this->ubuntu, fn () => CompanyAccess::query()->create(['company_id' => $company, 'project_id' => $project, 'user_id' => $user->id, 'name' => 'Thabo', 'ends_on' => '2027-12-31']));
        foreach ($byName as $a) {
            $this->fresh()->postJson($this->url("/applications/{$a['id']}/interview"), ['project_id' => $project, 'company_id' => $company], $h)->assertCreated();
        }
        $board = collect($this->fresh()->getJson($this->url("/company/projects/{$project}/interviews"), $this->bearer($contact))->assertOk()->json('data.interviews'))->keyBy('name');
        $this->assertTrue($board['Thando Mokoena']['cv']);
        $this->assertFalse($board['Lerato Dube']['cv']);
        $this->assertSame('IT Technical Support learnership 2027', $board['Thando Mokoena']['opening']);
        $this->fresh()->get($this->url("/company/projects/{$project}/interviews/{$board['Thando Mokoena']['id']}/cv"), $this->bearer($contact))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertAudited('applications.cv_viewed_by_company');
        $this->fresh()->get($this->url("/company/projects/{$project}/interviews/{$board['Lerato Dube']['id']}/cv"), $this->bearer($contact) + ['Accept' => 'application/json'])->assertNotFound();

        // Closed: the page says so, and the link no longer takes applications.
        $this->fresh()->patchJson($this->url("/openings/{$op['id']}"), ['title' => $op['title'], 'programme' => 'technical-support', 'project_id' => $project, 'status' => 'closed'], $h)->assertOk()->assertJsonPath('data.taking', false);
        $this->get($this->site('/openings/'.$op['slug']))->assertOk()->assertSee('Applications for this learnership have closed.');
        $this->apply(['opening' => $op['slug']])->assertStatus(422)->assertSee('This learnership has closed for applications.');
    }
}
