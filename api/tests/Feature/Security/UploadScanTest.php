<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Security\UploadScanner;
use App\Tenancy\TenantContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Access\AccessTestCase;
use ZipArchive;

/** SEC-5: every upload is checked before any controller sees it. */
final class UploadScanTest extends AccessTestCase
{
    private function verdict(UploadedFile $file): string
    {
        $v = app(UploadScanner::class)->check($file);

        return $v['ok'] ? 'ok' : (string) $v['reason'];
    }

    private function docx(bool $macros): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'docx');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<Types/>');
        $zip->addFromString('word/document.xml', '<w:document/>');
        if ($macros) {
            $zip->addFromString('word/vbaProject.bin', 'Sub AutoOpen()');
        }
        $zip->close();

        return new UploadedFile($path, 'plan.docx', null, null, true);
    }

    public function test_real_files_pass_and_disguised_or_dangerous_ones_are_refused(): void
    {
        $this->assertSame('ok', $this->verdict(UploadedFile::fake()->image('work.jpg')));
        $this->assertSame('ok', $this->verdict(UploadedFile::fake()->image('work.png')));
        $this->assertSame('ok', $this->verdict(UploadedFile::fake()->createWithContent('form.pdf', "%PDF-1.7\n1 0 obj << /Type /Catalog >> endobj\n")));
        $this->assertSame('ok', $this->verdict($this->docx(false)));
        $this->assertSame('ok', $this->verdict(UploadedFile::fake()->createWithContent('question.webm', "\0\0\0\x1CftypM4A safari-recording")), 'Safari records MP4 under a .webm name');
        $this->assertSame('ok', $this->verdict(UploadedFile::fake()->createWithContent('mine.jpg', "\x89PNG\r\n\x1A\nphone-png")), 'a PNG called .jpg is still a picture');

        $this->assertSame('blocked_type', $this->verdict(UploadedFile::fake()->createWithContent('setup.exe', 'MZ...')));
        $this->assertSame('blocked_type', $this->verdict(UploadedFile::fake()->createWithContent('page.html', '<script>steal()</script>')));
        $this->assertSame('blocked_type', $this->verdict(UploadedFile::fake()->createWithContent('plan.docm', 'PK')));
        $this->assertSame('program', $this->verdict(UploadedFile::fake()->createWithContent('cv.pdf', "MZ\x90\0this program cannot be run in DOS mode")));
        $this->assertSame('program', $this->verdict(UploadedFile::fake()->createWithContent('id.jpg', "\xFF\xD8\xFF\xE0JFIF<?php system(\$_GET['c']); ?>")));
        $this->assertSame('mismatch', $this->verdict(UploadedFile::fake()->createWithContent('cv.pdf', 'just some text')));
        $this->assertSame('macros', $this->verdict($this->docx(true)));
        $this->assertSame('pdf_launch', $this->verdict(UploadedFile::fake()->createWithContent('form.pdf', "%PDF-1.4\n<< /S /Launch /F (cmd.exe) >>")));
        $this->assertSame('svg_script', $this->verdict(UploadedFile::fake()->createWithContent('logo.svg', '<svg onload="alert(1)"></svg>')));
    }

    /** A stand-in for ClamAV's clamd that speaks its INSTREAM protocol (the real one runs on the server). */
    public function test_the_virus_scanner_protocol_finds_a_virus_and_passes_a_clean_file(): void
    {
        if (! function_exists('pcntl_fork') || ! function_exists('posix_kill')) {
            $this->markTestSkipped('pcntl is needed for the stand-in scanner');
        }
        $server = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
        $this->assertNotFalse($server);
        $port = (int) substr((string) strrchr((string) stream_socket_get_name($server, false), ':'), 1);
        $pid = pcntl_fork();
        if ($pid === 0) {
            for ($n = 0; $n < 2; $n++) {
                $c = stream_socket_accept($server, 10);
                if ($c === false) {
                    break;
                }
                $command = fread($c, 10);
                $data = '';
                while (strlen($len = (string) fread($c, 4)) === 4 && ($size = unpack('N', $len)[1]) > 0) {
                    while ($size > 0) {
                        $part = (string) fread($c, $size);
                        $data .= $part;
                        $size -= strlen($part);
                    }
                }
                fwrite($c, $command === "zINSTREAM\0" && str_contains($data, 'EICAR-STANDARD-ANTIVIRUS-TEST-FILE') ? "stream: Eicar-Test-Signature FOUND\0" : "stream: OK\0");
                fclose($c);
            }
            posix_kill(posix_getpid(), SIGKILL); // leave at once: no shutdown code may touch the parent's database link
        }
        config(['security.clamav.host' => '127.0.0.1', 'security.clamav.port' => $port, 'security.clamav.timeout' => 5]);
        // The industry's harmless test "virus" (EICAR), split here so this file itself does not look like one.
        $eicar = 'X5O!P%@AP[4\\PZX54(P^)7CC)7}$'.'EICAR-STANDARD-ANTIVIRUS-TEST-FILE!$H+H*';
        $infected = app(UploadScanner::class)->check(UploadedFile::fake()->createWithContent('notes.pdf', "%PDF-1.4\n".$eicar));
        $clean = app(UploadScanner::class)->check(UploadedFile::fake()->createWithContent('notes.pdf', "%PDF-1.4\nclean"));
        pcntl_waitpid($pid, $status);
        $this->assertSame('virus', $infected['reason'] ?? null);
        $this->assertSame('Eicar-Test-Signature', $infected['detail'] ?? null);
        $this->assertTrue($clean['ok']);
    }

    public function test_a_scanner_that_does_not_answer_refuses_uploads_until_it_is_back(): void
    {
        config(['security.clamav.host' => '127.0.0.1', 'security.clamav.port' => 1, 'security.clamav.timeout' => 1]);
        $this->assertSame('scanner_down', $this->verdict(UploadedFile::fake()->image('work.jpg')));
    }

    public function test_any_upload_point_refuses_a_bad_file_with_a_plain_reason_and_hq_sees_it(): void
    {
        $bad = UploadedFile::fake()->createWithContent('evidence.jpg', "MZ\x90\0payload");
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.40'])
            ->post($this->url('/learn/practical/anything'), ['photos' => [UploadedFile::fake()->image('a.jpg'), $bad]], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonPath('errors', ['photos.1' => ['This file contains a program, so it was not accepted.']]);

        $event = app(TenantContext::class)->runAs(null, fn () => DB::table('security_events')->where('kind', 'bad_upload')->first(), platform: true);
        $this->assertNotNull($event);
        $detail = json_decode((string) $event->detail, true);
        $this->assertSame('program', $detail['reason']);
        $this->assertSame(hash('sha256', "MZ\x90\0payload"), $detail['sha256']);
        $this->assertArrayNotHasKey('name', $detail); // the file and its name are never kept
    }
}
