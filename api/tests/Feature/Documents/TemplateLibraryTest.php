<?php

declare(strict_types=1);

namespace Tests\Feature\Documents;

use App\Documents\DocxWriter;
use App\Documents\TemplateFields;
use App\Documents\TemplateLibrary;
use App\Models\DocumentTemplate;
use App\Tenancy\TenantContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Access\AccessTestCase;

/**
 * U7-1a (Srini, 18 Dec 2026): HQ uploads official SETA and QCTO forms as and when they arrive (each upload a new
 * version, starters until then); a provider uploads its own documents, copies official ones and suggests newer
 * forms to HQ. Providers never see each other's templates.
 */
final class TemplateLibraryTest extends AccessTestCase
{
    private string $hq;

    private string $tp;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        [, $this->hq] = $this->person(null, 'super_admin');
        [, $this->tp] = $this->person($this->ubuntu, 'tp_admin');
    }

    private function docx(string $title = 'Learnership agreement'): UploadedFile
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'docx');
        DocxWriter::write($path, [['type' => 'title', 'text' => $title], ['type' => 'field', 'text' => 'Surname', 'key' => 'learner.surname']]);

        return UploadedFile::fake()->createWithContent('MICT agreement 2027.docx', (string) file_get_contents($path));
    }

    /** Accept every suggested field (U7-1b: a version is published only once its fields are confirmed). */
    private function confirm(string $base, string $template, string $version, string $token, string $host = 'ubuntu.simuwork.test'): void
    {
        $fields = $this->fresh()->getJson($this->url("{$base}/{$template}/versions/{$version}/fields", $host), $this->h($token))->assertOk()->json('data.fields');
        $this->fresh()->putJson($this->url("{$base}/{$template}/versions/{$version}/fields", $host), ['fields' => array_map(fn ($f) => ['id' => $f['id'], 'source' => $f['source'], 'required' => $f['required']], $fields)], $this->h($token))->assertOk();
    }

    /** @return array<string, string> */
    private function h(string $token): array
    {
        return $this->bearer($token) + ['Accept' => 'application/json'];
    }

    /** @return array<string, mixed> */
    private function find(array $list, string $kind, ?bool $official = null): array
    {
        return collect($list)->first(fn ($t) => $t['kind'] === $kind && ($official === null || $t['official'] === $official)) ?? [];
    }

    public function test_hq_sees_the_starter_set_and_replaces_a_starter_by_uploading_the_official_form(): void
    {
        $list = $this->fresh()->getJson($this->url('/platform/templates', self::HQ), $this->h($this->hq))->assertOk()->json('data');
        $this->assertCount(15, $list['templates']);
        $agreement = $this->find($list['templates'], 'learnership_agreement');
        $this->assertTrue($agreement['starter']);
        $this->assertSame('docx', $agreement['live']['file_type']);
        $this->fresh()->getJson($this->url('/platform/templates', self::HQ), $this->h($this->hq))->assertOk(); // starters made once
        $this->assertSame(15, app(TenantContext::class)->runAs(null, fn () => DocumentTemplate::query()->count(), platform: true));

        // The official MICT form arrives: a new version, published, and the starter label goes.
        $url = $this->url("/platform/templates/{$agreement['id']}/versions", self::HQ);
        $t = $this->fresh()->post($url, ['file' => $this->docx(), 'note' => 'Official MICT SETA form from Muzi'], $this->h($this->hq))->assertCreated()->json('data');
        $this->assertSame(2, $t['draft']['number']);
        $this->assertTrue($t['starter']); // not yet published
        $this->fresh()->postJson($this->url("/platform/templates/{$agreement['id']}/versions/{$t['draft']['id']}/publish", self::HQ), [], $this->h($this->hq))
            ->assertUnprocessable()->assertJsonPath('errors.version.0', 'Check the fields first: confirm what fills each one, then publish.');
        $this->confirm('/platform/templates', $agreement['id'], $t['draft']['id'], $this->hq, self::HQ);
        $t = $this->fresh()->postJson($this->url("/platform/templates/{$agreement['id']}/versions/{$t['draft']['id']}/publish", self::HQ), [], $this->h($this->hq))->assertOk()->json('data');
        $this->assertFalse($t['starter']);
        $this->assertSame(2, $t['live']['number']);
        $this->assertAudited('template.published');

        // The file is served privately and each download is recorded.
        $this->fresh()->get($this->url("/platform/templates/{$agreement['id']}/versions/{$t['live']['id']}/file", self::HQ), $this->h($this->hq))
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->assertAudited('template.downloaded');

        // HQ uploads only official kinds; a new official form for another SETA.
        $this->fresh()->post($this->url('/platform/templates', self::HQ), ['kind' => 'policy', 'title' => 'x', 'file' => $this->docx()], $this->h($this->hq))->assertUnprocessable();
        $this->fresh()->post($this->url('/platform/templates', self::HQ), ['kind' => 'learnership_agreement', 'title' => 'Learnership agreement', 'body' => 'Services SETA', 'route' => 'legacy', 'file' => $this->docx()], $this->h($this->hq))
            ->assertCreated()->assertJsonPath('data.status', 'draft')->assertJsonPath('data.official', true);
    }

    public function test_only_word_and_pdf_files_without_macros_or_scripts_are_accepted(): void
    {
        $list = $this->fresh()->getJson($this->url('/platform/templates', self::HQ), $this->h($this->hq))->json('data.templates');
        $url = $this->url('/platform/templates/'.$this->find($list, 'appeal')['id'].'/versions', self::HQ);
        $bad = [
            UploadedFile::fake()->createWithContent('form.doc', "\xD0\xCF\x11\xE0 old word"),
            UploadedFile::fake()->createWithContent('form.pdf', "%PDF-1.4\n1 0 obj << /OpenAction << /S /JavaScript /JS (app.alert(1)) >> >>"),
        ];
        $zip = new \ZipArchive;
        $path = (string) tempnam(sys_get_temp_dir(), 'docm');
        $zip->open($path, \ZipArchive::OVERWRITE);
        $zip->addFromString('word/document.xml', '<w:document/>');
        $zip->addFromString('word/vbaProject.bin', 'macro');
        $zip->close();
        $bad[] = UploadedFile::fake()->createWithContent('form.docx', (string) file_get_contents($path));
        foreach ($bad as $file) {
            $this->fresh()->post($url, ['file' => $file], $this->h($this->hq))->assertUnprocessable()->assertJsonValidationErrors('file');
        }
        $this->fresh()->post($url, ['file' => UploadedFile::fake()->createWithContent('appeal.pdf', "%PDF-1.4\n%plain form\n%%EOF")], $this->h($this->hq))
            ->assertCreated()->assertJsonPath('data.draft.file_type', 'pdf');
    }

    public function test_a_provider_uploads_its_own_documents_copies_official_forms_and_suggests_a_newer_form_to_hq(): void
    {
        $list = $this->fresh()->getJson($this->url('/templates'), $this->h($this->tp))->assertOk()->json('data');
        $this->assertCount(15, $list['templates']); // the published official forms
        $this->assertContains('policy', $list['kinds']['provider']);
        $official = $this->find($list['templates'], 'mentor_checklist');

        // Official forms are changed by HQ only; the provider makes a copy to adapt.
        $this->fresh()->post($this->url("/templates/{$official['id']}/versions"), ['file' => $this->docx()], $this->h($this->tp))->assertForbidden();
        $copy = $this->fresh()->postJson($this->url("/templates/{$official['id']}/copy"), [], $this->h($this->tp))->assertCreated()->json('data');
        $this->assertSame([false, true, $official['id']], [$copy['official'], $copy['mine'], $copy['based_on_id']]);
        $this->fresh()->postJson($this->url("/templates/{$copy['id']}/versions/{$copy['draft']['id']}/publish"), [], $this->h($this->tp))->assertOk();

        // Its own QMS document.
        $own = $this->fresh()->post($this->url('/templates'), ['kind' => 'policy', 'title' => 'Assessment policy', 'file' => $this->docx('Assessment policy')], $this->h($this->tp))
            ->assertCreated()->json('data');
        $this->fresh()->postJson($this->url("/templates/{$own['id']}/suggest"), [], $this->h($this->tp))->assertUnprocessable(); // not a SETA form

        // A newer MICT agreement reached the provider first: it uses it now and suggests it to HQ.
        $newer = $this->fresh()->post($this->url('/templates'), ['kind' => 'learnership_agreement', 'title' => 'MICT learnership agreement 2027', 'body' => 'MICT SETA', 'file' => $this->docx()], $this->h($this->tp))
            ->assertCreated()->json('data');
        $this->confirm('/templates', $newer['id'], $newer['draft']['id'], $this->tp);
        $this->fresh()->postJson($this->url("/templates/{$newer['id']}/versions/{$newer['draft']['id']}/publish"), [], $this->h($this->tp))->assertOk();
        $this->fresh()->postJson($this->url("/templates/{$newer['id']}/suggest"), ['note' => 'MICT sent this on 17 Dec'], $this->h($this->tp))->assertOk()->assertJsonPath('data.suggestion.status', 'pending');
        $this->assertAudited('template.suggested');

        app(TenantContext::class)->setTenant($this->ubuntu);
        $this->assertSame($newer['id'], app(TemplateLibrary::class)->current('learnership_agreement', 'MICT SETA')?->id); // its own comes first
        app(TenantContext::class)->clear();

        // Another provider sees none of it.
        [, $lebone] = $this->person($this->lebone, 'tp_admin');
        $other = $this->fresh()->getJson($this->url('/templates', 'lebone.simuwork.test'), $this->h($lebone))->json('data.templates');
        $this->assertCount(15, $other);
        $this->fresh()->postJson($this->url("/templates/{$newer['id']}/suggest", 'lebone.simuwork.test'), [], $this->h($lebone))->assertNotFound();

        // HQ sees the suggestion and accepts it: a new draft version of the official agreement, for HQ to publish.
        $hq = $this->fresh()->getJson($this->url('/platform/templates', self::HQ), $this->h($this->hq))->json('data');
        $this->assertSame('Ubuntu Skills Academy', $hq['suggestions'][0]['suggestion']['provider']);
        $accepted = $this->fresh()->postJson($this->url("/platform/templates/{$newer['id']}/accept", self::HQ), [], $this->h($this->hq))->assertOk()->json('data');
        $this->assertTrue($accepted['official']);
        $this->assertStringContainsString('MICT sent this on 17 Dec', (string) $accepted['draft']['note']);
        $this->fresh()->postJson($this->url("/platform/templates/{$newer['id']}/accept", self::HQ), [], $this->h($this->hq))->assertUnprocessable(); // answered once
        $this->assertAudited('template.suggestion_accepted');

        // Staff without the permission cannot reach the library.
        [, $facilitator] = $this->person($this->ubuntu, 'facilitator', ['email' => 'fac@ubuntu.test']);
        $this->fresh()->getJson($this->url('/templates'), $this->h($facilitator))->assertForbidden();
    }

    /** OB-3 (Srini, 20 Dec 2026): a starter comes out on the academy's letterhead, with page numbers, in a form layout. */
    public function test_a_starter_is_printed_on_the_academys_letterhead_with_page_numbers(): void
    {
        $this->ubuntu->forceFill(['legal_name' => 'Ubuntu Skills (Pty) Ltd', 'registration_number' => '2019/123456/07', 'accreditation_number' => 'QCTO/SDP/1234', 'contact_phone' => '011 555 0100'])->save();
        $list = $this->fresh()->getJson($this->url('/templates'), $this->h($this->tp))->assertOk()->json('data');
        $agreement = $this->find($list['templates'], 'learnership_agreement');
        $this->assertSame('Starter r3', $agreement['live']['note'] ?? null);
        $pdf = (string) $this->fresh()->get($this->url("/templates/{$agreement['id']}/versions/{$agreement['live']['id']}/preview"), $this->h($this->tp))->assertOk()->getContent();
        $file = (string) tempnam(sys_get_temp_dir(), 'pdf');
        file_put_contents($file, $pdf);
        $text = (string) shell_exec('pdftotext -layout '.escapeshellarg($file).' -');
        @unlink($file);
        $this->assertStringContainsString('Ubuntu Skills (Pty) Ltd', $text);
        $this->assertStringContainsString('Reg. 2019/123456/07', $text);
        $this->assertStringContainsString('Accreditation QCTO/SDP/1234', $text);
        $this->assertMatchesRegularExpression('/Page 1 of \d/', $text);
        $this->assertStringContainsString('Developed and Maintained by Mayura Consultancy Services', $text);
        $this->assertStringContainsString('Signed by', $text); // the signature table

        // A starter made with the old layout gets the new one as a new version on the next visit.
        app(TenantContext::class)->runAs(null, function (): void {
            DocumentTemplate::query()->whereNull('tenant_id')->where('kind', 'declaration')->firstOrFail()->versions()->update(['note' => 'Starter']);
        }, platform: true);
        $list = $this->fresh()->getJson($this->url('/templates'), $this->h($this->tp))->assertOk()->json('data');
        $this->assertSame(['Starter r3', 2], [$this->find($list['templates'], 'declaration')['live']['note'] ?? null, $this->find($list['templates'], 'declaration')['live']['number'] ?? null]);
    }

    public function test_a_running_class_keeps_its_version_unless_hq_marks_the_change_required(): void
    {
        $library = app(TemplateLibrary::class);
        $library->ensureStarters();
        $context = app(TenantContext::class);
        $context->setPlatform();
        $template = DocumentTemplate::query()->where('kind', 'declaration')->firstOrFail();
        [$admin] = $this->person(null, 'super_admin', ['email' => 'hq2@mayuraconsultancy.com']);
        $context->setPlatform();
        Carbon::setTestNow('2027-03-01');
        $v2 = $library->addVersion($template, $this->docx('Declaration v2'), $admin);
        app(TemplateFields::class)->confirm($v2, []);
        $library->publish($v2, $admin, ['starts_on' => '2027-03-01']);
        $template->refresh();

        $this->assertSame(2, $library->versionFor($template)?->number); // new documents
        $this->assertSame(1, $library->versionFor($template, Carbon::parse('2027-01-15'))?->number); // a class from January keeps v1
        $this->assertSame(2, $library->versionFor($template, Carbon::parse('2027-03-02'))?->number);

        $v3 = $library->addVersion($template, $this->docx('Declaration v3'), $admin);
        app(TemplateFields::class)->confirm($v3, []);
        $library->publish($v3, $admin, ['starts_on' => '2027-03-01', 'required_change' => true]);
        $this->assertSame(3, $library->versionFor($template->refresh(), Carbon::parse('2027-01-15'))?->number); // required: everyone moves
        $v4 = $library->addVersion($template, $this->docx('Declaration v4'), $admin);
        app(TemplateFields::class)->confirm($v4, []);
        $library->publish($v4, $admin, ['starts_on' => '2027-04-01']);
        $this->assertSame(3, $library->versionFor($template->refresh())?->number); // v4 not in force yet
        Carbon::setTestNow();
        $context->clear();
    }

    /** SF-1: a document uses the form of the programme's SETA, else the general one; never guessed from another SETA. */
    public function test_the_form_of_the_programmes_seta_is_chosen(): void
    {
        $ids = app(TenantContext::class)->runAs(null, function (): array {
            $make = fn (?string $body) => DocumentTemplate::query()->create(['tenant_id' => null, 'kind' => 'termination_report', 'title' => 'Termination '.($body ?? 'general'), 'body' => $body, 'status' => 'published'])->id;

            return ['general' => $make(null), 'services' => $make('Services SETA'), 'mict' => $make('MICT SETA')];
        }, platform: true);
        DocumentTemplate::query()->withoutGlobalScopes()->where('kind', 'termination_report')->whereNotIn('id', $ids)->update(['status' => 'retired']);
        $library = app(TemplateLibrary::class);
        $pick = fn (?string $body) => app(TenantContext::class)->runAs($this->ubuntu, fn () => $library->current('termination_report', $body)?->id);

        $this->assertSame($ids['services'], $pick('services seta '));
        $this->assertSame($ids['mict'], $pick('MICT SETA'));
        $this->assertSame($ids['general'], $pick('QCTO'));
        $this->assertSame($ids['general'], $pick(null));
    }
}
