<?php

declare(strict_types=1);

namespace Tests\Feature\Programmes;

use App\Models\Programme;
use App\Models\ProgrammeSource;
use App\Programmes\GuideImporter;
use App\Tenancy\TenantContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Access\AccessTestCase;
use ZipArchive;

/**
 * P1b (Srini, 14 Dec 2026): HQ imports a programme's module pack (.zip); the structure is read with its QCTO codes and
 * the documents are kept as HQ-only source material. Nothing is launched.
 */
final class ModulePackTest extends AccessTestCase
{
    private string $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        app(GuideImporter::class)->import(publish: true);
        app(TenantContext::class)->runAs(null, fn () => Programme::query()->create(['code' => 'python-programmer', 'prefix' => 'PYP', 'title' => 'Python Programmer',
            'family' => 'Services SETA: ICT and business services', 'position' => 20]), platform: true);
        app(TenantContext::class)->clear();
        [, $this->admin] = $this->person(null, 'super_admin');
    }

    public function test_a_module_pack_becomes_the_next_version_with_qcto_codes_and_its_documents_are_kept_for_hq(): void
    {
        $zip = $this->pack();
        [, $finance] = $this->fresh()->person(null, 'support_finance', ['email' => 'finance@mayuraconsultancy.com']);
        $this->fresh()->post($this->url('/platform/programmes/python-programmer/module-pack', self::HQ), ['file' => $zip], $this->json_($finance))->assertForbidden();

        $r = $this->fresh()->post($this->url('/platform/programmes/python-programmer/module-pack', self::HQ), ['file' => $zip, 'publish' => '1'], $this->json_($this->admin))
            ->assertCreated()->json('data');
        $this->assertSame([1, 'published'], [$r['version'], $r['status']]);
        $this->assertSame(['modules' => 2, 'topics' => 2, 'activities' => 2, 'documents' => 3, 'duplicates' => 1, 'credits' => 10],
            array_intersect_key($r['totals'], array_flip(['modules', 'topics', 'activities', 'documents', 'duplicates', 'credits'])));
        $this->assertContains('Could not read broken.docx.', $r['to_confirm']);
        $this->assertAudited('programmes.module_pack_imported');

        $codes = DB::table('outcomes')->orderBy('code')->whereIn('programme_version_id', DB::table('programme_versions')->where('programme_id',
            Programme::query()->where('code', 'python-programmer')->value('id'))->select('id'))->pluck('code')->all();
        $this->assertSame(['PYP-KM03-KT01', 'PYP-KM03-KT02', 'PYP-PM03-PA0101', 'PYP-PM03-PA0102'], $codes);
        $this->fresh()->getJson($this->url('/platform/programmes/python-programmer', self::HQ), $this->bearer($this->admin))
            ->assertJsonPath('data.current.duty_areas.0.title', 'KM-03 Principles of Programming with Python');

        // The documents are source material, by module and kind, the conflict copy skipped; files stay private.
        $sources = app(TenantContext::class)->runAs(null, fn () => ProgrammeSource::query()->get(['module', 'kind', 'filename', 'path']), platform: true)->sortBy('kind')->values();
        $this->assertSame([[null, 'curriculum', 'SP Curr Python Programmer 4 60.docx'], ['KM-03', 'learner_guide', 'KM-03-Learner Guide.docx'], ['PM-03', 'practical', '900221-000-00-PM-03.docx']],
            $sources->map(fn ($s) => [$s->module, $s->kind, $s->filename])->all());
        Storage::disk('local')->assertExists((string) $sources[0]->path);

        // Nothing was launched (no presenter videos before HQ has checked the material).
        $this->fresh()->getJson($this->url('/platform/programmes/python-programmer/launch', self::HQ), $this->bearer($this->admin))->assertJsonPath('data', null);
    }

    public function test_a_zip_without_qcto_modules_is_refused(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'z').'.zip';
        $z = new ZipArchive;
        $z->open($path, ZipArchive::CREATE);
        $z->addFromString('notes.txt', str_repeat('Just some notes without any module codes. ', 5));
        $z->close();
        $this->fresh()->post($this->url('/platform/programmes/python-programmer/module-pack', self::HQ), ['file' => new UploadedFile($path, 'notes.zip', 'application/zip', null, true)], $this->json_($this->admin))
            ->assertUnprocessable()->assertJsonValidationErrors('file');
    }

    /** @return array<string, string> */
    private function json_(string $token): array
    {
        return $this->bearer($token) + ['Accept' => 'application/json'];
    }

    private function pack(): UploadedFile
    {
        $curriculum = "Contents\n1. 900221-000-00-KM-03, Principles of Programming with Python, NQF Level 4, Credits 4\n2. 900221-000-00-PM-03, Program with Python, NQF Level 4, Credits 6\n"
            ."1. Skills Programme Purpose\n\nImplement solutions to solve real-life problems with Python.\n\n"
            ."3.2.1. KM-03-KT01 : Making decisions in Python 30%\nKT0101 if statements\nIAC0101 Decision statements are explained\n"
            ."3.2.2. KM-03-KT02 : Operators 70%\nKT0201 Arithmetic operators\n"
            ."1.2.1. PM-03-PS01 : Create decisions in Python\nPA0101 Create decisions using IF\nPA0102 Use ELIF for multiple expressions\nIAC0101 Expected results are achieved\n";
        $guide = "KM-03 Learner Guide\nPrinciples of Programming with Python\n".str_repeat('An if statement runs code only when its condition is true. ', 20);
        $practical = "900221-000-00-PM-03, Program with Python\n".str_repeat('Write a program that prints a grade for a mark. ', 20);
        $path = tempnam(sys_get_temp_dir(), 'z').'.zip';
        $z = new ZipArchive;
        $z->open($path, ZipArchive::CREATE);
        $z->addFromString('SP 230375-Python Programmer/SP Curr Python Programmer 4 60.docx', self::docx($curriculum));
        $z->addFromString('SP 230375-Python Programmer/900221-000-00-KM-03/KM-03-Learner Guide.docx', self::docx($guide));
        $z->addFromString('SP 230375-Python Programmer/900221-000-00-KM-03/KM-03-Learner Guide-ThwalaM-LenovoT440p-Office.docx', self::docx($guide));
        $z->addFromString('SP 230375-Python Programmer/Practicals/900221-000-00-PM-03.docx', self::docx($practical));
        $z->addFromString('SP 230375-Python Programmer/Practicals/broken.docx', 'not a word file');
        $z->addFromString('SP 230375-Python Programmer/logo.png', 'png');
        $z->close();

        return new UploadedFile($path, 'SP_230375-Python_Programmer.zip', 'application/zip', null, true);
    }

    private static function docx(string $text): string
    {
        $paras = implode('', array_map(fn ($l) => '<w:p><w:r><w:t xml:space="preserve">'.htmlspecialchars($l, ENT_XML1).'</w:t></w:r></w:p>', explode("\n", $text)));
        $path = tempnam(sys_get_temp_dir(), 'd');
        $z = new ZipArchive;
        $z->open($path, ZipArchive::OVERWRITE);
        $z->addFromString('word/document.xml', '<?xml version="1.0"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'.$paras.'</w:body></w:document>');
        $z->close();
        $bytes = (string) file_get_contents($path);
        unlink($path);

        return $bytes;
    }
}
