<?php

declare(strict_types=1);

namespace Tests\Feature\Programmes;

use App\Jobs\LaunchProgramme;
use App\Models\ClassTask;
use App\Models\Programme;
use App\Models\ProgrammeSource;
use App\Programmes\CurriculumDiff;
use App\Programmes\GuideImporter;
use App\Programmes\PackImports;
use App\Programmes\ProgrammeRoute;
use App\Programmes\SourceExcerpts;
use App\Tenancy\TenantContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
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
        Bus::fake([LaunchProgramme::class]);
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
            ->assertAccepted()->json('data.report'); // 16 Dec: imported by the worker (sync in tests)
        $this->assertSame([1, 'published'], [$r['version'], $r['status']]);
        $this->assertSame(['modules' => 2, 'topics' => 2, 'activities' => 2, 'documents' => 3, 'duplicates' => 1, 'credits' => 10],
            array_intersect_key($r['totals'], array_flip(['modules', 'topics', 'activities', 'documents', 'duplicates', 'credits'])));
        $this->assertContains('Could not read broken.docx (add a readable copy in the Pack check).', $r['to_confirm']);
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

        // U2-3: "Import, build and publish": the build (lessons, simulators, quizzes; no videos) starts in the background.
        $this->assertTrue($r['launched']);
        $this->assertSame('qcto', $r['route']['suggested']['route']); // U7-0: KM, PM and WM modules: the QCTO route
        $this->assertSame(['qcto', true], [$r['route']['route'], $r['route']['automatic']]); // SF-4a-6: set from the curriculum; HQ can change it
        Bus::assertDispatched(LaunchProgramme::class, fn (LaunchProgramme $job) => $job->videos === false);
        $this->fresh()->getJson($this->url('/platform/programmes/python-programmer/launch', self::HQ), $this->bearer($this->admin))
            ->assertJsonPath('data.status', 'running')->assertJsonPath('data.videos', false);
    }

    public function test_u4_3_a_new_pack_shows_what_changes_before_anything_is_saved(): void
    {
        $url = $this->url('/platform/programmes/python-programmer/module-pack/diff', self::HQ);
        // Nothing published yet: everything is new.
        $d = $this->fresh()->post($url, ['file' => $this->pack()], $this->json_($this->admin))->assertOk()->json('data');
        $this->assertNull($d['published']);
        $this->assertCount(2, $d['topics']['new']);
        $this->assertSame(['PYP-KM03-KT01', 'PYP-KM03-KT02', 'PYP-PM03-PA0101', 'PYP-PM03-PA0102'], array_column($d['outcomes']['new'], 'code'));
        $this->assertSame(0, DB::table('programme_versions')->where('programme_id', Programme::query()->where('code', 'python-programmer')->value('id'))->count()); // nothing saved

        // Once published, the same pack changes nothing; a reworded or dropped outcome shows up.
        $this->fresh()->post($this->url('/platform/programmes/python-programmer/module-pack', self::HQ), ['file' => $this->pack(), 'publish' => '1'], $this->json_($this->admin))->assertAccepted();
        $same = $this->fresh()->post($url, ['file' => $this->pack()], $this->json_($this->admin))->assertOk()->json('data');
        $this->assertSame(1, $same['published']);
        $this->assertSame([[], [], [], 2], [$same['topics']['new'], $same['outcomes']['new'], $same['outcomes']['removed'], $same['topics']['kept']]);
        $programme = Programme::query()->where('code', 'python-programmer')->firstOrFail();
        $structure = ['duty_areas' => [['title' => 'KM-03 Principles of Programming with Python', 'outcomes' => [['code' => 'PYP-KM03-KT01', 'statement' => 'Something quite different']]]]];
        $diff = app(TenantContext::class)->runAs(null, fn () => CurriculumDiff::compare($programme, $structure), platform: true);
        $this->assertSame(['PYP-KM03-KT01'], array_column($diff['outcomes']['changed'], 'code'));
        $this->assertSame(['PYP-KM03-KT02', 'PYP-PM03-PA0101', 'PYP-PM03-PA0102'], array_column($diff['outcomes']['removed'], 'code'));
        $this->assertCount(1, $diff['topics']['removed']);
    }

    public function test_a_pack_from_windows_with_non_utf8_names_and_text_imports(): void
    {
        $r = $this->fresh()->post($this->url('/platform/programmes/python-programmer/module-pack', self::HQ), ['file' => $this->pack(true), 'publish' => '1'], $this->json_($this->admin))
            ->assertAccepted()->assertJsonPath('data.status', 'done')->json('data.report');
        $this->assertSame(1, $r['version']);
        // The text is stored as UTF-8 ("Résumé"), without the NUL byte; the zip library already decodes old DOS names.
        $text = (string) app(TenantContext::class)->runAs(null, fn () => ProgrammeSource::query()->where('filename', 'like', '%notes.txt')->value('text'), platform: true);
        $this->assertStringContainsString('Résumé of the KM-03 guide. ', $text);
    }

    public function test_a_zip_without_qcto_modules_is_refused(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'z').'.zip';
        $z = new ZipArchive;
        $z->open($path, ZipArchive::CREATE);
        $z->addFromString('notes.txt', str_repeat('Just some notes without any module codes. ', 5));
        $z->close();
        $this->fresh()->post($this->url('/platform/programmes/python-programmer/module-pack', self::HQ), ['file' => new UploadedFile($path, 'notes.zip', 'application/zip', null, true)], $this->json_($this->admin))
            ->assertAccepted()->assertJsonPath('data.status', 'failed');
        // The reason stays on the Build page (GET), not a toast that fades.
        $state = $this->fresh()->getJson($this->url('/platform/programmes/python-programmer/module-pack', self::HQ), $this->json_($this->admin))->assertOk()->json('data');
        $this->assertSame(['failed', 'notes.zip'], [$state['status'], $state['file']]);
        $this->assertNotSame('', $state['message']);
        $this->assertSame([], Storage::disk('local')->files(PackImports::DIR)); // the upload is removed after reading
    }

    /** @return array<string, string> */
    /** U6-2: the Pack check shows each module's documents; one document can be added on its own; a workplace module is the logbook. */
    public function test_u6_2_the_pack_check_shows_each_modules_documents_and_one_document_can_be_added(): void
    {
        $this->fresh()->post($this->url('/platform/programmes/python-programmer/module-pack', self::HQ), ['file' => $this->pack(workplace: true), 'publish' => '1'], $this->json_($this->admin))->assertAccepted();
        $pid = (string) app(TenantContext::class)->runAs(null, fn () => Programme::query()->where('code', 'python-programmer')->value('id'), platform: true);
        // A workplace module with nothing to read is the workplace experience, evidenced by the logbook: not "missing".
        $codes = DB::table('outcomes')->whereIn('programme_version_id', DB::table('programme_versions')->where('programme_id', $pid)->select('id'))->pluck('code')->all();
        $this->assertContains('PYP-WM01-WE01', $codes);

        $check = $this->fresh()->getJson($this->url('/platform/programmes/python-programmer/pack-check', self::HQ), $this->bearer($this->admin))->assertOk()->json('data');
        $km = collect($check['modules'])->firstWhere('module', 'KM-03');
        $this->assertSame(['learner_guide' => 1, 'workbook' => 0, 'practical' => 0, 'assessment' => 0, 'memo' => 0], $km['documents']);
        $this->assertSame('Principles of Programming with Python', $km['title']);
        $this->assertSame(1, collect($check['modules'])->firstWhere('module', 'PM-03')['documents']['practical']);

        // Class tasks read before the new workbook are read again from it.
        app(TenantContext::class)->runAs(null, fn () => ClassTask::query()->create(['programme_id' => $pid, 'outcome_code' => 'PYP-KM03-KT01', 'tasks' => [], 'sources' => [], 'reason' => 'none']), platform: true);
        $workbook = new UploadedFile(tap(tempnam(sys_get_temp_dir(), 'w'), fn ($f) => file_put_contents($f, self::docx(str_repeat('Activity 1.2: write an if statement that prints Pass for a mark of 50 or more. ', 5)))),
            'KM-03 Workbook.docx', null, null, true);
        [, $finance] = $this->fresh()->person(null, 'support_finance', ['email' => 'finance2@mayuraconsultancy.com']);
        $this->fresh()->post($this->url('/platform/programmes/python-programmer/sources', self::HQ), ['file' => $workbook], $this->json_($finance))->assertForbidden();
        $r = $this->fresh()->post($this->url('/platform/programmes/python-programmer/sources', self::HQ), ['file' => $workbook], $this->json_($this->admin))->assertCreated()->json('data');
        $this->assertSame(['filename' => 'KM-03 Workbook.docx', 'kind' => 'workbook', 'module' => 'KM-03'], array_intersect_key($r['added'], array_flip(['filename', 'kind', 'module'])));
        $this->assertSame(1, collect($r['modules'])->firstWhere('module', 'KM-03')['documents']['workbook']);
        $this->assertSame(0, app(TenantContext::class)->runAs(null, fn () => ClassTask::query()->count(), platform: true));
        $this->assertAudited('programmes.source_added');

        $junk = new UploadedFile(tap(tempnam(sys_get_temp_dir(), 'j'), fn ($f) => file_put_contents($f, 'x')), 'notes.txt', null, null, true);
        $this->fresh()->post($this->url('/platform/programmes/python-programmer/sources', self::HQ), ['file' => $junk], $this->json_($this->admin))->assertUnprocessable();
    }

    /** U7-0: HQ sets the route (QCTO or legacy) and who certifies it; a legacy programme takes no classes after its last enrolment date. */
    public function test_u7_0_hq_sets_the_route_and_a_legacy_programme_closes_on_its_last_enrolment_date(): void
    {
        $url = fn (string $p) => $this->url('/platform/programmes/python-programmer'.$p, self::HQ);
        [, $finance] = $this->fresh()->person(null, 'support_finance', ['email' => 'finance3@mayuraconsultancy.com']);
        $this->fresh()->putJson($url('/route'), ['route' => 'qcto'], $this->bearer($finance))->assertForbidden();
        $this->fresh()->putJson($url('/route'), ['route' => 'legacy'], $this->bearer($this->admin))->assertUnprocessable()->assertJsonValidationErrors('quality_body');
        $this->fresh()->putJson($url('/route'), ['route' => 'legacy', 'quality_body' => 'Services SETA', 'last_enrolment' => '2028-06-30', 'quality_partner' => 'ignored'], $this->bearer($this->admin))
            ->assertOk()->assertJsonPath('data.route', 'legacy')->assertJsonPath('data.quality_body', 'Services SETA')->assertJsonPath('data.last_enrolment', '2028-06-30')
            ->assertJsonPath('data.quality_partner', null)->assertJsonPath('data.confirmed', true);
        $this->assertAudited('programme.route_set');
        $this->fresh()->getJson($url(''), $this->bearer($this->admin))->assertJsonPath('data.programme.route.route', 'legacy');
        $row = collect($this->fresh()->getJson($this->url('/platform/programmes', self::HQ), $this->bearer($this->admin))->json('data'))->firstWhere('code', 'python-programmer');
        $this->assertSame(['legacy', 'Services SETA'], [$row['route'], $row['quality_body']]);

        $programme = app(TenantContext::class)->runAs(null, fn () => Programme::query()->where('code', 'python-programmer')->firstOrFail(), platform: true);
        ProgrammeRoute::assertOpen($programme, '2028-06-30'); // on the date: still open
        try {
            ProgrammeRoute::assertOpen($programme, '2028-07-01');
            $this->fail('A class after the last enrolment date must be refused.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('last enrolment date', (string) collect($e->errors())->flatten()->first());
        }

        // QCTO: certified by the QCTO, with the assessment centre for the EISA; the legacy date no longer applies.
        $this->fresh()->putJson($url('/route'), ['route' => 'qcto', 'quality_partner' => 'MICT SETA (QCTO Quality Partner)', 'last_enrolment' => '2028-06-30'], $this->bearer($this->admin))
            ->assertOk()->assertJsonPath('data.quality_body', 'QCTO')->assertJsonPath('data.last_enrolment', null)->assertJsonPath('data.quality_partner', 'MICT SETA (QCTO Quality Partner)');
        ProgrammeRoute::assertOpen($programme->refresh(), '2030-01-01');

        // Muzi: programmes whose title begins with "Occupational Certificate" (OC) follow the QCTO route.
        $oc = app(TenantContext::class)->runAs(null, fn () => Programme::query()->create(['code' => 'oc-csa', 'prefix' => 'CSA', 'title' => 'OC-Cyber Security Analyst -118986', 'family' => 'x']), platform: true);
        $this->assertSame('qcto', ProgrammeRoute::suggest($oc)['route'] ?? null);
    }

    private function json_(string $token): array
    {
        return $this->bearer($token) + ['Accept' => 'application/json'];
    }

    private function pack(bool $windowsNames = false, bool $workplace = false): UploadedFile
    {
        $curriculum = "Contents\n1. 900221-000-00-KM-03, Principles of Programming with Python, NQF Level 4, Credits 4\n2. 900221-000-00-PM-03, Program with Python, NQF Level 4, Credits 6\n"
            ."1. Skills Programme Purpose\n\nImplement solutions to solve real-life problems with Python.\n\n"
            ."3.2.1. KM-03-KT01 : Making decisions in Python 30%\nKT0101 if statements\nIAC0101 Decision statements are explained\n"
            ."3.2.2. KM-03-KT02 : Operators 70%\nKT0201 Arithmetic operators\n"
            ."1.2.1. PM-03-PS01 : Create decisions in Python\nPA0101 Create decisions using IF\nPA0102 Use ELIF for multiple expressions\nIAC0101 Expected results are achieved\n";
        if ($workplace) {
            $curriculum = str_replace("Credits 6\n", "Credits 6\n3. 900221-000-00-WM-01, Python Programming Work Experience, NQF Level 4, Credits 5\n", $curriculum);
        }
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
        if ($windowsNames) { // a Windows zip: a file name and text in Windows-1252 ("é" is the byte 0xE9), and a NUL byte
            $z->addFromString("SP 230375-Python Programmer/900221-000-00-KM-03/R\xe9sum\xe9 notes.txt", "R\xe9sum\xe9 of the KM-03 guide\0. ".str_repeat('A loop repeats its body while its condition holds. ', 10));
        }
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

    public function test_a_unit_standard_pack_becomes_modules_unit_standards_and_learning_outcomes(): void
    {
        $guide = fn (int $n, string $title, string $rows, int $total) => "                                          48573\n                         National Certificate\n          Systems Support NQF Level 5\n"
            ."Module {$n} - {$title}\n                               Learner Guide\n\n"
            ."  | Qualification: NC Systems Support NQF Level 5 | Doc Type: Learner Guide | Doc Code: LG/0{$n}/2026 |\n"
            ."     Unit Standards\nID          Title                                                                       NQF Level              Credits\n"
            .$rows."                                               Total Credits                                                     {$total}\n\n  Alignment Matrix\n";
        $path = tempnam(sys_get_temp_dir(), 'us').'.zip';
        $z = new ZipArchive;
        $z->open($path, ZipArchive::CREATE);
        $z->addFromString('Systems Support/Module 4/SS_LG Module 4 Networks.txt', $guide(4, 'Computer Network Fundamentals', "114074      Demonstrate an understanding of network architectures.                       5                5\n", 5));
        $z->addFromString('Systems Support/Module 4/SS_AG Module 4 Networks.txt', str_repeat('Assessor guide: model answers for module 4. ', 5));
        $z->addFromString('Systems Support/Module 4/SS_POE Module 4 Networks.txt', str_repeat('Learner portfolio of evidence for module 4. ', 5));
        $z->addFromString('Systems Support/Module 8/SS_Module 4 Integrated Summative Assessment Observation Checklist.txt', str_repeat('Observation checklist for module 4. ', 5));
        $z->addFromString('Systems Support/Module 8/SS_LG Module 8 Support.txt', $guide(8, 'IT Support Services', "114052      Demonstrate appropriate customer care in IT support.                          5                8\n", 8));
        $z->addFromString('Systems Support/Module 8.zip', 'a nested copy');
        $z->close();
        $code = app(TenantContext::class)->runAs(null, fn () => Programme::query()->where('code', 'systems-support')->value('prefix'), platform: true);

        $r = $this->fresh()->post($this->url('/platform/programmes/systems-support/module-pack', self::HQ), ['file' => new UploadedFile($path, 'Systems_Support.zip', 'application/zip', null, true), 'publish' => '1'], $this->json_($this->admin))
            ->assertAccepted()->json('data.report'); // 16 Dec: imported by the worker (sync in tests)
        $this->assertSame(['unit_standards', '48573', 2, 13, 5], [$r['kind'], $r['saqa_id'], $r['totals']['modules'], $r['totals']['credits'], $r['totals']['documents']]);
        $this->assertSame(['M04', 'M08'], array_column($r['modules'], 'code'));
        // Without the PDF's word positions there are no learning outcomes yet: one outcome per unit standard, flagged.
        $this->assertContains('M04 US 114074: no learning outcomes could be read from the alignment matrix.', $r['to_confirm']);
        $this->assertContains('M08 IT Support Services: no assessor guide in the pack.', $r['to_confirm']);

        $version = DB::table('programme_versions')->where('programme_id', DB::table('programmes')->where('code', 'systems-support')->value('id'))->where('number', $r['version'])->first();
        $this->assertSame('published', $version->status);
        $this->assertSame(["{$code}-M04-114074", "{$code}-M08-114052"], DB::table('outcomes')->where('programme_version_id', $version->id)->orderBy('code')->pluck('code')->all());
        $this->assertSame(['M04 Computer Network Fundamentals', 'M08 IT Support Services'], DB::table('duty_areas')->where('programme_version_id', $version->id)->orderBy('number')->pluck('title')->all());
        $sources = app(TenantContext::class)->runAs(null, fn () => ProgrammeSource::query()->orderBy('filename')->get(['module', 'kind', 'filename'])->map(fn ($s) => "{$s->module} {$s->kind}")->all(), platform: true);
        $this->assertSame(['M04 assessor_guide', 'M04 learner_guide', 'M04 poe', 'M04 practical_assessment', 'M08 learner_guide'], collect($sources)->sort()->values()->all());
    }

    public function test_a_pack_with_one_folder_per_unit_standard_becomes_topics_in_the_outline_order_with_sessions_as_outcomes(): void
    {
        // U2-3: Technical Support (SAQA 78964): the outline lists skills programmes in teaching order; each unit
        // standard has its own folder; the learner guide's SESSIONs are its specific outcomes.
        $outline = "FURTHER EDUCATION AND TRAINING CERTIFICATE: INFORMATION TECHNOLOGY TECHNICAL SUPPORT\nID 78964 LEVEL 4 - 171 CREDITS\n"
            ."SKILLS PROGRAM 4\nBASIC COMPUTING\nFOURTH MONTH\tBASIC COMPUTING\tELO 2\n\tExplain computer architecture concepts\t14917\tC\t7\t27\n"
            ."SKILLS PROGRAM 5\nUNDERSTANDING COMPUTER NETWORKS\n\tExplain the principles of computer networks\t14913\tC\t5\t36\n"
            ."Apply comprehension skills to engage oral texts in a business environment\t12154\n5\nFINAL INTERGRATED ASSESSMENT\n";
        $guide = fn (string $s1, string $s2) => "LEARNER GUIDE\nSESSION 1.\n{$s1}.\nLearning Outcomes\nThe explanation identifies the functions of the elements.\nThe explanation outlines how they relate.\nA computer is built from parts.\n"
            .str_repeat('Teaching text about computers and networks. ', 10)."\nSESSION 2.\n{$s2}\nLearning Outcomes\nThe description is clear and complete.\n".str_repeat('More teaching text. ', 10);
        $path = tempnam(sys_get_temp_dir(), 'ts').'.zip';
        $z = new ZipArchive;
        $z->open($path, ZipArchive::CREATE);
        $z->addFromString('Tech Support/FETC - IT Technical Support - 78964 (Curriculum Outline).txt', $outline);
        $z->addFromString('Tech Support/Cores/SAQA - 14917/SAQA - 14917- Learner Guide.txt', $guide('Explain computer architecture elements', 'Explain the organisation of a computer.'));
        $z->addFromString('Tech Support/Cores/SAQA - 14917/SAQA - 14917- Summative memorandum.txt', str_repeat('Model answers for US 14917. ', 5));
        $z->addFromString('Tech Support/Cores/SAQA - 14913/SAQA - 14913 - Learner Guide.txt', $guide('Describe data communication', 'Demonstrate knowledge of main features of LANs'));
        $z->addFromString('Tech Support/Cores/SAQA - 12154/12154 - Learner Guide.txt', "Learner guide without sessions.\n".str_repeat('Listening skills. ', 10));
        $z->addFromString('Assessments/14913 Formative Assessment.txt', str_repeat('Formative questions for US 14913. ', 5));
        $z->addFromString('Assessments/~$QA - 14913 - Learner Guide.txt', str_repeat('Word lock file. ', 10));
        $z->close();
        $prefix = app(TenantContext::class)->runAs(null, fn () => Programme::query()->where('code', 'python-programmer')->value('prefix'), platform: true);

        $r = $this->fresh()->post($this->url('/platform/programmes/python-programmer/module-pack', self::HQ), ['file' => new UploadedFile($path, 'Tech_Support.zip', 'application/zip', null, true), 'publish' => '1'], $this->json_($this->admin))
            ->assertAccepted()->json('data.report'); // 16 Dec: imported by the worker (sync in tests)
        $this->assertSame(['unit_standard_folders', '78964', 2, 3, 4, 17], [$r['kind'], $r['saqa_id'], $r['totals']['modules'], $r['totals']['topics'], $r['totals']['activities'], $r['totals']['credits']]);
        $this->assertSame(['US14917', 'US14913', 'US12154'], array_column($r['modules'], 'code'));
        $this->assertSame('legacy', $r['route']['suggested']['route']); // U7-0: a unit-standard FETC: the legacy SETA route
        $this->assertContains('US 12154: no sessions could be read from the learner guide; one outcome for the whole unit standard.', $r['to_confirm']);
        $this->assertTrue($r['launched']);

        $version = DB::table('programme_versions')->where('programme_id', DB::table('programmes')->where('code', 'python-programmer')->value('id'))->where('number', $r['version'])->first();
        $this->assertSame(['US 14917 Explain computer architecture concepts', 'US 14913 Explain the principles of computer networks', 'US 12154 Apply comprehension skills to engage oral texts in a business environment'],
            DB::table('duty_areas')->where('programme_version_id', $version->id)->orderBy('number')->pluck('title')->all());
        $outcomes = DB::table('outcomes')->where('programme_version_id', $version->id)->orderBy('code')->get(['code', 'plain_words', 'statement']);
        $this->assertSame(["{$prefix}-US12154", "{$prefix}-US14913-SO1", "{$prefix}-US14913-SO2", "{$prefix}-US14917-SO1", "{$prefix}-US14917-SO2"], $outcomes->pluck('code')->all());
        $so = $outcomes->firstWhere('code', "{$prefix}-US14917-SO1");
        $this->assertSame('Explain computer architecture elements', $so->plain_words);
        $this->assertStringContainsString('Criteria: The explanation identifies the functions of the elements; The explanation outlines how they relate.', $so->statement);
        $this->assertStringNotContainsString('A computer is built from parts', $so->statement);

        // The documents are kept by unit standard and kind; Word's lock file is skipped.
        $sources = app(TenantContext::class)->runAs(null, fn () => ProgrammeSource::query()->get(['module', 'kind'])->map(fn ($s) => "{$s->module} {$s->kind}")->sort()->values()->all(), platform: true);
        $this->assertSame([' curriculum', 'US12154 learner_guide', 'US14913 formative', 'US14913 learner_guide', 'US14917 learner_guide', 'US14917 memo'], $sources);

        // 18 Dec 2026: each outcome finds its own unit standard's documents, and the Pack check shows them per unit standard.
        $this->assertSame(['module' => 'US14917', 'anchors' => ['14917']], SourceExcerpts::locate("{$prefix}-US14917-SO1"));
        $this->assertSame(['module' => 'US12154', 'anchors' => ['12154']], SourceExcerpts::locate("{$prefix}-US12154"));
        $check = $this->fresh()->getJson($this->url('/platform/programmes/python-programmer/pack-check', self::HQ), $this->bearer($this->admin))->assertOk()->json('data.modules');
        $this->assertSame(['US14917', 'US14913', 'US12154'], array_column($check, 'module'));
        $this->assertSame('Explain computer architecture concepts', $check[0]['title']);
        $this->assertSame(['learner_guide' => 1, 'workbook' => 0, 'practical' => 0, 'assessment' => 0, 'memo' => 1], $check[0]['documents']);
    }
}
