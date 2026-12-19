<?php

declare(strict_types=1);

namespace Tests\Feature\Documents;

use App\Documents\GeneratedDocuments;
use App\Documents\TemplateLibrary;
use App\Documents\Tick;
use App\Learners\IdNumbers;
use App\Models\Centre;
use App\Models\Cohort;
use App\Models\Enrolment;
use App\Models\GeneratedDocument;
use App\Models\Learner;
use App\Models\LicencePool;
use App\Models\Package;
use App\Models\Workplace;
use App\Programmes\GuideImporter;
use App\Tenancy\TenantContext;
use Dompdf\Dompdf;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Access\AccessTestCase;
use ZipArchive;

/**
 * U7-1b (Srini, 18 Dec 2026): a SETA form is uploaded as it is; the system finds its fields and suggests what fills
 * each one; HQ confirms; the provider makes a learner's document as a PDF in the form's own layout, stamped, and a
 * final document is refused while a required field is empty.
 */
final class TemplateFieldsTest extends AccessTestCase
{
    private const ID = '8001015009087';

    private string $hq;

    private string $tp;

    private string $enrolment;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        app(GuideImporter::class)->import(publish: true);
        app(TenantContext::class)->clear();
        [, $this->hq] = $this->person(null, 'super_admin');
        [, $this->tp] = $this->person($this->ubuntu, 'tp_admin');
        $this->ubuntu->update(['legal_name' => 'Ubuntu Skills Academy (Pty) Ltd', 'accreditation_number' => 'SDP-ACC-77']);
        $programme = (string) DB::table('programmes')->where('code', 'technical-support')->value('id');
        $package = Package::query()->create(['code' => 'ts', 'name' => 'TS', 'programme_id' => $programme, 'includes_simulators' => true, 'includes_courses' => true, 'billing' => 'term', 'term_months' => 12, 'min_seats' => 1]);
        $this->enrolment = (string) app(TenantContext::class)->runAs($this->ubuntu, function () use ($programme, $package): string {
            $pool = LicencePool::query()->forceCreate(['package_id' => $package->id, 'programme_id' => $programme, 'billing' => 'term', 'term_months' => 12, 'unit_price_cents' => 1, 'seats' => 5, 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31', 'status' => 'active']);
            $version = DB::table('programme_versions')->where('programme_id', $programme)->where('status', 'published')->value('id');
            $cohort = Cohort::query()->create(['centre_id' => Centre::query()->create(['name' => 'Soweto campus'])->id, 'programme_id' => $programme, 'programme_version_id' => $version,
                'name' => 'TS March', 'starts_on' => '2027-03-15', 'ends_on' => '2028-02-28', 'join_code' => 'TESTCODE']);
            $learner = Learner::query()->create(['first_names' => 'Sipho', 'surname' => 'Ndlovu', 'id_type' => 'sa_id', 'date_of_birth' => '1980-01-01', 'gender' => 'male',
                'phone' => '+27825550101', 'status' => 'active'] + IdNumbers::protect('sa_id', self::ID));
            $e = Enrolment::query()->create(['learner_id' => $learner->id, 'cohort_id' => $cohort->id, 'programme_id' => $programme, 'programme_version_id' => $version, 'licence_pool_id' => $pool->id, 'seat_taken_at' => now(), 'started_at' => '2027-03-15', 'status' => 'active']);
            Workplace::query()->create(['enrolment_id' => $e->id, 'employer' => 'Vodacom (Pty) Ltd', 'mentor_name' => 'Lerato Dube', 'mentor_phone' => '+27820000000', 'confirm_by' => 'link', 'starts_on' => '2027-03-15']);

            return $e->id;
        });
        app(TenantContext::class)->clear();
    }

    /** @return array<string, string> */
    private function h(string $token): array
    {
        return $this->bearer($token) + ['Accept' => 'application/json'];
    }

    /** A form laid out the way SETA forms are: bold headings, blanks, a table, a placeholder split across runs. */
    private function setaForm(): UploadedFile
    {
        $r = fn (string $t, bool $b = false) => '<w:r>'.($b ? '<w:rPr><w:b/></w:rPr>' : '').'<w:t xml:space="preserve">'.htmlspecialchars($t, ENT_XML1).'</w:t></w:r>';
        $p = fn (string ...$runs) => '<w:p>'.implode('', $runs).'</w:p>';
        $cell = fn (string $t) => '<w:tc><w:p>'.($t !== '' ? $r($t) : '').'</w:p></w:tc>';
        $body = $p($r('MICT SETA LEARNERSHIP AGREEMENT', true))
            .$p($r('LEARNER DETAILS', true))
            .$p($r('Surname: _______________'))
            .$p($r('ID Number: '), $r('____________'))
            .$p($r('Learner number: {{learner.'), $r('first_names}}'))
            .$p($r('EMPLOYER DETAILS', true))
            .$p($r('Name: ____________________'))
            .'<w:tbl><w:tr>'.$cell('SDL Number').$cell('').'</w:tr><w:tr>'.$cell('Contact person').$cell('').'</w:tr></w:tbl>'
            .$p($r('QUALIFICATION', true))
            .$p($r('Qualification title:'))
            .$p($r('SIGNATURES', true))
            .$p($r('Signature of Learner: ____________ Date: __________'));

        return $this->docx('MICT learnership agreement.docx', $body);
    }

    /** A minimal Word file with this body. */
    private function docx(string $name, string $body): UploadedFile
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'.$body.'<w:sectPr/></w:body></w:document>';
        $path = (string) tempnam(sys_get_temp_dir(), 'seta');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>');
        $zip->addFromString('word/document.xml', $xml);
        $zip->close();

        return UploadedFile::fake()->createWithContent($name, (string) file_get_contents($path));
    }

    private function pdfText(string $bytes): string
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'pdf');
        file_put_contents($file, $bytes);

        return (string) preg_replace('/\s+/', ' ', Process::run(['pdftotext', $file, '-'])->output());
    }

    public function test_the_fields_of_an_uploaded_seta_form_are_found_and_suggested_then_a_learners_document_is_filled(): void
    {
        $list = $this->fresh()->getJson($this->url('/platform/templates', self::HQ), $this->h($this->hq))->json('data.templates');
        $agreement = collect($list)->firstWhere('kind', 'learnership_agreement');
        $t = $this->fresh()->post($this->url("/platform/templates/{$agreement['id']}/versions", self::HQ), ['file' => $this->setaForm()], $this->h($this->hq))->assertCreated()->json('data');
        $base = "/platform/templates/{$agreement['id']}/versions/{$t['draft']['id']}";
        $fields = $this->fresh()->getJson($this->url("{$base}/fields", self::HQ), $this->h($this->hq))->assertOk()->json('data');
        $this->assertFalse($fields['confirmed']);
        $found = collect($fields['fields'])->mapWithKeys(fn ($f) => [$f['label'] => $f['source']])->all();
        $this->assertSame([
            'Surname' => 'learner.surname', 'ID Number' => 'learner.id_number', 'Learner first names' => 'learner.first_names',
            'Name' => 'employer.name', 'SDL Number' => 'employer.sdl_number', 'Contact person' => 'employer.contact',
            'Qualification title' => 'programme.title', 'Signature of Learner' => 'sign.learner', 'Date' => 'date.learner_signed',
        ], $found);

        // HQ: the SDL number is typed in when the document is made (projects arrive in U7-2); the contact is optional.
        $id = fn (string $label) => collect($fields['fields'])->firstWhere('label', $label)['id'];
        $this->fresh()->putJson($this->url("{$base}/fields", self::HQ), ['fields' => [
            ['id' => $id('SDL Number'), 'source' => null, 'required' => true], ['id' => $id('Contact person'), 'source' => 'employer.contact', 'required' => false],
        ]], $this->h($this->hq))->assertOk()->assertJsonPath('data.confirmed', true);
        $this->fresh()->putJson($this->url("{$base}/fields", self::HQ), ['fields' => [['id' => $id('Surname'), 'source' => 'learner.nonsense']]], $this->h($this->hq))->assertUnprocessable();
        $this->assertAudited('template.fields_confirmed');
        $sample = $this->fresh()->get($this->url("{$base}/preview", self::HQ), $this->h($this->hq))->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent();
        $this->assertStringContainsString('Mokoena', $this->pdfText((string) $sample));
        $this->fresh()->postJson($this->url("{$base}/publish", self::HQ), [], $this->h($this->hq))->assertOk();

        // The provider makes Sipho's agreement. Final is refused while the SDL number is empty.
        $doc = ['kind' => 'learnership_agreement', 'enrolment_id' => $this->enrolment];
        $this->fresh()->postJson($this->url('/documents'), $doc + ['final' => true], $this->h($this->tp))
            ->assertUnprocessable()->assertJsonPath('errors.missing', ['SDL Number']);
        $draft = $this->fresh()->postJson($this->url('/documents'), $doc, $this->h($this->tp))->assertCreated()
            ->assertJsonPath('data.status', 'draft')->assertJsonPath('data.missing', ['SDL Number'])->json('data');
        $final = $this->fresh()->postJson($this->url('/documents'), $doc + ['final' => true, 'values' => [$id('SDL Number') => 'L123456789']], $this->h($this->tp))
            ->assertCreated()->assertJsonPath('data.status', 'final')->assertJsonPath('data.missing', [])->assertJsonPath('data.version', 2)->json('data');
        $this->assertAudited('document.generated');

        $text = $this->pdfText((string) $this->fresh()->get($this->url("/documents/{$final['id']}/file"), $this->h($this->tp))->assertOk()->streamedContent());
        foreach (['Ndlovu', self::ID, 'Sipho', 'Vodacom (Pty) Ltd', 'L123456789', $final['number'], 'version 2', 'Developed and Maintained by Mayura Consultancy Services'] as $want) {
            $this->assertStringContainsString($want, $text);
        }
        $this->assertStringNotContainsString('{{', $text);
        $this->assertStringNotContainsString('DRAFT', $text);
        $stored = app(TenantContext::class)->runAs($this->ubuntu, fn () => GeneratedDocument::query()->findOrFail($final['id'])->values);
        $this->assertSame('•••9087', $stored['learner.id_number']); // the ID number lives in the PDF only

        // A second final replaces the first; both are kept.
        $again = $this->fresh()->postJson($this->url('/documents'), $doc + ['final' => true, 'values' => [$id('SDL Number') => 'L123456789']], $this->h($this->tp))->assertCreated()->json('data');
        $docs = collect($this->fresh()->getJson($this->url('/documents?enrolment_id='.$this->enrolment), $this->h($this->tp))->json('data'))->keyBy('id');
        $this->assertSame(['replaced', 'final', 'draft'], [$docs[$final['id']]['status'], $docs[$again['id']]['status'], $docs[$draft['id']]['status']]);

        // Another provider cannot open it.
        [, $lebone] = $this->person($this->lebone, 'tp_admin');
        $this->fresh()->get($this->url("/documents/{$final['id']}/file", 'lebone.simuwork.test'), $this->h($lebone))->assertNotFound();
    }

    public function test_a_providers_copy_keeps_hqs_required_fields_and_pdf_forms_are_filled_by_their_form_fields(): void
    {
        $list = $this->fresh()->getJson($this->url('/templates'), $this->h($this->tp))->json('data.templates');
        $declaration = collect($list)->firstWhere('kind', 'declaration');
        $copy = $this->fresh()->postJson($this->url("/templates/{$declaration['id']}/copy"), [], $this->h($this->tp))->assertCreated()->json('data');
        $fields = $this->fresh()->getJson($this->url("/templates/{$copy['id']}/versions/{$copy['draft']['id']}/fields"), $this->h($this->tp))->json('data.fields');
        $surname = collect($fields)->firstWhere('source', 'learner.surname');
        $this->assertTrue($surname['locked']);
        $this->fresh()->putJson($this->url("/templates/{$copy['id']}/versions/{$copy['draft']['id']}/fields"), ['fields' => [['id' => $surname['id'], 'required' => false]]], $this->h($this->tp))
            ->assertUnprocessable();

        // A fillable PDF form: its form fields are found by name and filled, then flattened.
        $pdf = (string) file_get_contents(base_path('tests/fixtures/form.pdf'));
        $own = $this->fresh()->post($this->url('/templates'), ['kind' => 'appeal', 'title' => 'Appeal form', 'file' => UploadedFile::fake()->createWithContent('appeal.pdf', $pdf)], $this->h($this->tp))->assertCreated()->json('data');
        $f = $this->fresh()->getJson($this->url("/templates/{$own['id']}/versions/{$own['draft']['id']}/fields"), $this->h($this->tp))->json('data.fields');
        $this->assertSame(['learner.surname', 'learner.id_number'], array_column($f, 'source'));
        $this->fresh()->putJson($this->url("/templates/{$own['id']}/versions/{$own['draft']['id']}/fields"), ['fields' => []], $this->h($this->tp))->assertOk();
        $this->fresh()->postJson($this->url("/templates/{$own['id']}/versions/{$own['draft']['id']}/publish"), [], $this->h($this->tp))->assertOk();
        $doc = $this->fresh()->postJson($this->url('/documents'), ['kind' => 'appeal', 'enrolment_id' => $this->enrolment, 'final' => true], $this->h($this->tp))->assertCreated()->json('data');
        $file = (string) tempnam(sys_get_temp_dir(), 'pdf');
        file_put_contents($file, $this->fresh()->get($this->url("/documents/{$doc['id']}/file"), $this->h($this->tp))->streamedContent());
        $text = (string) preg_replace('/\s+/', ' ', Process::run(['pdftotext', $file, '-'])->output());
        $this->assertStringContainsString('Ndlovu', $text);
        $this->assertStringContainsString(self::ID, $text);
        $this->assertStringContainsString($doc['number'], $text);
        app(TenantContext::class)->setTenant($this->ubuntu);
        $this->assertSame($own['id'], app(TemplateLibrary::class)->current('appeal')?->id);
        app(TenantContext::class)->clear();
        $this->assertInstanceOf(GeneratedDocuments::class, app(GeneratedDocuments::class));
    }

    public function test_tick_boxes_are_found_in_word_and_pdf_forms_and_ticked_from_the_learners_profile(): void
    {
        app(TenantContext::class)->runAs($this->ubuntu, function (): void {
            $l = Learner::query()->where('surname', 'Ndlovu')->firstOrFail();
            $l->equity_encrypted = 'BA';
            $l->disability_encrypted = ['status' => 'N'];
            $l->citizen_status = 'SA';
            $l->save();
        });
        $p = fn (string $t) => '<w:p><w:r><w:t xml:space="preserve">'.htmlspecialchars($t, ENT_XML1).'</w:t></w:r></w:p>';
        $word = $this->docx('Services SETA enrolment form.docx', $p('LEARNER ENROLMENT').$p('Surname: ____________').$p('Gender: ☐ Male ☐ Female')
            .$p('Population group: African ☐ Coloured ☐ Indian ☐ White ☐').$p('Disability: ☐ Yes ☐ No').$p('Citizenship: ☐ SA citizen ☐ Other'));
        $own = $this->fresh()->post($this->url('/templates'), ['kind' => 'mentor_checklist', 'title' => 'Enrolment form', 'file' => $word], $this->h($this->tp))->assertCreated()->json('data');
        $base = "/templates/{$own['id']}/versions/{$own['draft']['id']}";
        $fields = $this->fresh()->getJson($this->url("{$base}/fields"), $this->h($this->tp))->assertOk()->json('data.fields');
        $ticks = collect($fields)->where('kind', 'tick')->map(fn ($f) => [$f['label'], $f['source'], $f['match'], $f['required']])->values()->all();
        $this->assertSame([
            ['Gender: Male', 'learner.gender', 'Male', false], ['Gender: Female', 'learner.gender', 'Female', false],
            ['Population group: African', 'learner.equity', 'African', false], ['Population group: Coloured', 'learner.equity', 'Coloured', false],
            ['Population group: Indian', 'learner.equity', 'Indian', false], ['Population group: White', 'learner.equity', 'White', false],
            ['Disability: Yes', 'learner.disabled', 'Yes', false], ['Disability: No', 'learner.disabled', 'No', false],
            ['Citizenship: SA citizen', 'learner.citizenship', 'SA citizen', false], ['Citizenship: Other', 'learner.citizenship', 'Other', false],
        ], $ticks);
        // HQ or the provider can change what a box stands for.
        $other = collect($fields)->firstWhere('label', 'Citizenship: Other');
        $this->fresh()->putJson($this->url("{$base}/fields"), ['fields' => [['id' => $other['id'], 'match' => 'Permanent resident']]], $this->h($this->tp))->assertOk();
        $this->assertSame('Permanent resident', collect($this->fresh()->getJson($this->url("{$base}/fields"), $this->h($this->tp))->json('data.fields'))->firstWhere('id', $other['id'])['match']);
        $this->fresh()->postJson($this->url("{$base}/publish"), [], $this->h($this->tp))->assertOk();

        $doc = $this->fresh()->postJson($this->url('/documents'), ['kind' => 'mentor_checklist', 'enrolment_id' => $this->enrolment, 'final' => true], $this->h($this->tp))->assertCreated()->json('data');
        $text = $this->pdfText((string) $this->fresh()->get($this->url("/documents/{$doc['id']}/file"), $this->h($this->tp))->streamedContent());
        $this->assertSame(4, mb_substr_count($text, Tick::TICKED)); // Male, African, No, SA citizen
        $this->assertStringContainsString(Tick::TICKED.' Male', $text);
        $this->assertStringContainsString('☐ Female', $text);
        $this->assertStringContainsString('African '.Tick::TICKED, $text);

        // A PDF form: check boxes and option buttons become tick boxes.
        $pdf = $this->fresh()->post($this->url('/templates'), ['kind' => 'appeal', 'title' => 'Enrolment (PDF)', 'file' => UploadedFile::fake()->createWithContent('enrolment.pdf', (string) file_get_contents(base_path('tests/fixtures/ticks.pdf')))], $this->h($this->tp))->assertCreated()->json('data');
        $f = collect($this->fresh()->getJson($this->url("/templates/{$pdf['id']}/versions/{$pdf['draft']['id']}/fields"), $this->h($this->tp))->json('data.fields'));
        $this->assertSame([['gender: Male', 'learner.gender', 'Male'], ['gender: Female', 'learner.gender', 'Female'], ['disability', 'learner.disabled', null]],
            $f->where('kind', 'tick')->map(fn ($x) => [$x['label'], $x['source'], $x['match']])->values()->all());
    }

    public function test_a_tick_compares_whole_words(): void
    {
        $this->assertTrue(Tick::on('Female', 'Female'));
        $this->assertFalse(Tick::on('Female', 'Male'));
        $this->assertTrue(Tick::on('Black African', 'African'));
        $this->assertTrue(Tick::on('South African citizen', 'SA citizen'));
        $this->assertFalse(Tick::on('No', 'Yes'));
        $this->assertTrue(Tick::on('Yes', null));
        $this->assertFalse(Tick::on('No', null));
        $this->assertFalse(Tick::on(null, 'Female'));
    }

    /** SF-2: a flat PDF form (no form fields), printed the way SETA forms are. */
    private function flatForm(): UploadedFile
    {
        $at = fn (int $x, int $y, string $t) => "<div style=\"position:absolute;left:{$x}pt;top:{$y}pt;font-size:10pt\">{$t}</div>";
        $dompdf = new Dompdf;
        $dompdf->loadHtml('<html><body style="margin:0;font-family:DejaVu Sans">'.$at(40, 40, '<b>TERMINATIONS AND ABSCONSION FORM</b>')
            .$at(40, 100, 'SURNAME:').$at(40, 130, 'ID NUMBER').$at(40, 160, 'CELL NUMBER').$at(40, 190, 'MIDDLE NAME').'</body></html>');
        $dompdf->setPaper('A4');
        $dompdf->render();
        $file = sys_get_temp_dir().'/flat-'.uniqid().'.pdf';
        file_put_contents($file, (string) $dompdf->output());

        return new UploadedFile($file, 'SSETA termination form.pdf', 'application/pdf', null, true);
    }

    public function test_a_flat_pdf_form_gets_fields_beside_its_labels_hq_moves_adds_and_removes_them_and_the_values_are_written_on_the_page(): void
    {
        $list = $this->fresh()->getJson($this->url('/platform/templates', self::HQ), $this->h($this->hq))->json('data.templates');
        $termination = collect($list)->firstWhere('kind', 'termination_report');
        $t = $this->fresh()->post($this->url("/platform/templates/{$termination['id']}/versions", self::HQ), ['file' => $this->flatForm()], $this->h($this->hq))->assertCreated()->json('data');
        $base = "/platform/templates/{$termination['id']}/versions/{$t['draft']['id']}";
        $data = $this->fresh()->getJson($this->url("{$base}/fields", self::HQ), $this->h($this->hq))->assertOk()->json('data');
        $this->assertCount(1, $data['pages']);
        $this->assertEqualsWithDelta(595.3, $data['pages'][0]['w'], 1);
        $by = collect($data['fields'])->keyBy('source');
        $this->assertSame(['learner.surname', 'learner.id_number', 'learner.phone'], $by->keys()->all()); // "MIDDLE NAME" is not on the record
        $this->assertSame(1, $by['learner.id_number']['place']['page']);
        $this->assertGreaterThan(90, $by['learner.id_number']['place']['x']); // just right of the label
        $this->assertEqualsWithDelta(30, $by['learner.id_number']['place']['y'] - $by['learner.surname']['place']['y'], 4); // on its label's line
        $this->fresh()->get($this->url("{$base}/pages/1", self::HQ), $this->h($this->hq))->assertOk()->assertHeader('Content-Type', 'image/png');

        // HQ moves the ID number, takes the phone off and places the programme title by hand.
        $this->fresh()->putJson($this->url("{$base}/fields", self::HQ), [
            'fields' => [['id' => $by['learner.id_number']['id'], 'anchor' => ['x' => 200, 'y' => 128, 'w' => 180, 'h' => 12]], ['id' => $by['learner.phone']['id'], 'remove' => true]],
            'add' => [['label' => 'Learnership', 'source' => 'programme.title', 'anchor' => ['page' => 1, 'x' => 40, 'y' => 260, 'w' => 300, 'h' => 12]]],
        ], $this->h($this->hq))->assertOk()->assertJsonPath('data.confirmed', true);
        $after = collect($this->fresh()->getJson($this->url("{$base}/fields", self::HQ), $this->h($this->hq))->json('data.fields'))->keyBy('source');
        $this->assertSame(['learner.surname', 'learner.id_number', 'programme.title'], $after->keys()->all());
        $this->assertSame(200.0, (float) $after['learner.id_number']['place']['x']);
        $this->fresh()->putJson($this->url("{$base}/fields", self::HQ), ['fields' => [], 'add' => [['source' => 'learner.nonsense', 'anchor' => ['page' => 1, 'x' => 1, 'y' => 1]]]], $this->h($this->hq))->assertUnprocessable();
        $this->fresh()->postJson($this->url("{$base}/publish", self::HQ), [], $this->h($this->hq))->assertOk();

        // The provider's draft: the values are written on the form's own page.
        $doc = $this->fresh()->postJson($this->url('/documents'), ['kind' => 'termination_report', 'enrolment_id' => $this->enrolment], $this->h($this->tp))->assertCreated()->json('data');
        $text = $this->pdfText((string) $this->fresh()->get($this->url("/documents/{$doc['id']}/file"), $this->h($this->tp))->assertOk()->streamedContent());
        foreach (['TERMINATIONS AND ABSCONSION FORM', 'Ndlovu', self::ID, 'Technical Support', 'Developed and Maintained by Mayura Consultancy Services'] as $want) {
            $this->assertStringContainsString($want, $text);
        }
        $this->assertStringNotContainsString('825550101', $text); // the phone field was taken off
    }

    public function test_an_excel_form_is_kept_as_a_pdf_to_place_fields_on(): void
    {
        $dir = sys_get_temp_dir().'/xls-'.uniqid();
        mkdir($dir);
        file_put_contents("{$dir}/report.csv", "FACILITATION REPORT\nCompany name,\nSDL number,\nAccreditation number,\n");
        Process::timeout(90)->env(['HOME' => $dir])->run(['soffice', '-env:UserInstallation=file://'.$dir.'/profile', '--headless', '--convert-to', 'xlsx', '--outdir', $dir, "{$dir}/report.csv"]);
        $this->assertFileExists("{$dir}/report.xlsx");
        $list = $this->fresh()->getJson($this->url('/platform/templates', self::HQ), $this->h($this->hq))->json('data.templates');
        $report = collect($list)->firstWhere('kind', 'monitoring_report');
        $t = $this->fresh()->post($this->url("/platform/templates/{$report['id']}/versions", self::HQ), ['file' => new UploadedFile("{$dir}/report.xlsx", 'Facilitation Report.xlsx', null, null, true)], $this->h($this->hq))
            ->assertCreated()->json('data');
        $this->assertSame(['pdf', 'Facilitation Report.pdf'], [$t['draft']['file_type'], $t['draft']['file_name']]);
        $fields = $this->fresh()->getJson($this->url("/platform/templates/{$report['id']}/versions/{$t['draft']['id']}/fields", self::HQ), $this->h($this->hq))->json('data.fields');
        $this->assertContains('employer.sdl_number', array_column($fields, 'source'));
    }
}
