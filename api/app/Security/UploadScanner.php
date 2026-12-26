<?php

declare(strict_types=1);

namespace App\Security;

use Illuminate\Http\UploadedFile;
use RuntimeException;

/**
 * SEC-5 (Srini, 26 Dec 2026): every uploaded file is checked before any part of the platform sees it.
 *
 * 1. Never accepted: programs and scripts (.exe, .php, .html, .js …), whatever they are called, and files whose
 *    contents are a program (Windows or Linux executables, scripts, PHP hidden in a picture).
 * 2. The contents must match the name: a ".jpg" must be a picture, a ".pdf" a PDF, a ".docx" an Office file.
 * 3. Office files with macros (.docm, vbaProject.bin), PDFs that launch programs, and pictures (SVG) with scripts are
 *    refused.
 * 4. A virus scan by ClamAV when the server runs it (CLAMAV_HOST). If the scanner is set up but not answering, the
 *    upload is refused with "try again in a minute" (fail closed) and HQ is told.
 */
final class UploadScanner
{
    /** Extensions never accepted, whatever the contents. */
    private const NEVER = [
        'exe', 'dll', 'com', 'scr', 'msi', 'bat', 'cmd', 'ps1', 'vbs', 'vbe', 'js', 'mjs', 'jse', 'wsf', 'hta', 'jar',
        'sh', 'bash', 'php', 'phtml', 'phar', 'php3', 'php4', 'php5', 'php7', 'pht', 'html', 'htm', 'xhtml', 'shtml',
        'svgz', 'apk', 'app', 'dmg', 'iso', 'lnk', 'reg', 'cpl', 'docm', 'xlsm', 'pptm', 'dotm', 'xltm', 'potm',
    ];

    /** What the first bytes of each kind of file look like. */
    private const FAMILIES = [
        'jpg' => 'jpeg', 'jpeg' => 'jpeg', 'png' => 'png', 'gif' => 'gif', 'webp' => 'webp', 'pdf' => 'pdf',
        'docx' => 'zip', 'xlsx' => 'zip', 'pptx' => 'zip', 'zip' => 'zip', 'glb' => 'glb', 'mp4' => 'mp4',
        'm4a' => 'mp4', 'mov' => 'mp4', 'aac' => 'mp3', 'webm' => 'webm', 'mp3' => 'mp3', 'wav' => 'wav', 'ogg' => 'ogg',
        'doc' => 'ole', 'xls' => 'ole', 'ppt' => 'ole', 'heic' => 'heic', 'heif' => 'heic',
    ];

    /** @return array{ok: bool, reason?: string, message?: string, detail?: string} */
    public function check(UploadedFile $file): array
    {
        $path = $file->getRealPath();
        if ($path === false || ! is_readable($path)) {
            return self::no('unreadable', 'That file could not be read. Try choosing it again.');
        }
        $ext = strtolower($file->getClientOriginalExtension());
        if (in_array($ext, self::NEVER, true)) {
            return self::no('blocked_type', 'Files of this type (.'.$ext.') are not accepted, for everyone\'s safety. Upload a PDF, a picture or an Office file instead.');
        }
        $head = (string) file_get_contents($path, false, null, 0, 4096);
        if (self::isProgram($head)) {
            return self::no('program', 'This file contains a program, so it was not accepted.');
        }
        $family = self::FAMILIES[$ext] ?? null;
        if ($family !== null && ! self::matchesGroup($family, $head)) {
            return self::no('mismatch', 'This file is not really a .'.$ext.' file, so it was not accepted. Save it again as .'.$ext.' and upload that.');
        }
        if (self::hidesPhp($path)) {
            return self::no('program', 'This file contains a program, so it was not accepted.');
        }
        if ($family === 'zip' && self::hasMacros($path)) {
            return self::no('macros', 'This Office file contains macros, so it was not accepted. Save it as .docx or .xlsx without macros.');
        }
        if ($family === 'pdf' && self::launchesPrograms($path)) {
            return self::no('pdf_launch', 'This PDF tries to open programs, so it was not accepted. Print it to a new PDF and upload that.');
        }
        if ($ext === 'svg' && self::scriptedSvg($path)) {
            return self::no('svg_script', 'This picture contains scripts, so it was not accepted. Upload it as a PNG instead.');
        }

        return $this->virusScan($path, $family);
    }

    /** @return array{ok: bool, reason?: string, message?: string, detail?: string} */
    private function virusScan(string $path, ?string $family): array
    {
        $host = (string) config('security.clamav.host');
        if ($host === '') {
            return ['ok' => true];
        }
        // The scanner reads up to 100 MB (clamd's StreamMaxLength). Bigger recordings and 3D models (already checked
        // for programs above) pass; anything else that big is refused, since it could not be checked.
        if ((int) filesize($path) > (int) config('security.clamav.max_bytes')) {
            return in_array($family, ['mp4', 'webm', 'mp3', 'wav', 'ogg', 'glb'], true) ? ['ok' => true]
                : self::no('too_big_to_scan', 'This file is too big to check for viruses. Upload a smaller file (under 100 MB).');
        }
        try {
            $answer = self::clamd($host, (int) config('security.clamav.port'), $path, (int) config('security.clamav.timeout'));
        } catch (RuntimeException $e) {
            return self::no('scanner_down', 'Uploads are being checked for viruses, and the checker is busy. Try again in a minute.', $e->getMessage());
        }
        if (str_ends_with($answer, 'OK')) {
            return ['ok' => true];
        }
        if (str_contains($answer, 'FOUND')) {
            return self::no('virus', 'This file has a virus or other harmful content, so it was not accepted. Scan your computer, then upload a clean copy.', trim(str_replace(['stream:', 'FOUND'], '', $answer)));
        }

        return self::no('scanner_down', 'Uploads are being checked for viruses, and the checker is busy. Try again in a minute.', $answer);
    }

    /** ClamAV's INSTREAM: the file in chunks, then its verdict ("stream: OK" or "stream: <name> FOUND"). */
    public static function clamd(string $host, int $port, string $path, int $timeout): string
    {
        $socket = @fsockopen($host, $port, $errno, $error, $timeout);
        if ($socket === false) {
            throw new RuntimeException("ClamAV not reachable: {$error}");
        }
        stream_set_timeout($socket, $timeout * 4);
        fwrite($socket, "zINSTREAM\0");
        $in = fopen($path, 'rb');
        if ($in === false) {
            fclose($socket);
            throw new RuntimeException('File not readable');
        }
        while (! feof($in)) {
            $chunk = (string) fread($in, 65536);
            if ($chunk === '') {
                break;
            }
            fwrite($socket, pack('N', strlen($chunk)).$chunk);
        }
        fclose($in);
        fwrite($socket, pack('N', 0));
        $answer = trim((string) stream_get_contents($socket), "\0\r\n ");
        fclose($socket);
        if ($answer === '') {
            throw new RuntimeException('ClamAV gave no answer');
        }

        return $answer;
    }

    private static function isProgram(string $head): bool
    {
        return str_starts_with($head, 'MZ') || str_starts_with($head, "\x7FELF") || str_starts_with($head, '#!')
            || str_starts_with($head, "\xCA\xFE\xBA\xBE") || str_starts_with($head, "\xCF\xFA\xED\xFE") || str_starts_with($head, "\xFE\xED\xFA");
    }

    /**
     * Pictures may be any picture and recordings any recording: phones name a HEIC or PNG "photo.jpg", and Safari
     * records MP4 where Chrome records WebM. Documents must be what they say.
     */
    private static function matchesGroup(string $family, string $head): bool
    {
        $groups = [['jpeg', 'png', 'gif', 'webp', 'heic'], ['mp4', 'webm', 'mp3', 'wav', 'ogg']];
        foreach ($groups as $group) {
            if (in_array($family, $group, true)) {
                return array_filter($group, fn (string $f): bool => self::matches($f, $head)) !== [];
            }
        }

        return self::matches($family, $head);
    }

    private static function matches(string $family, string $head): bool
    {
        return match ($family) {
            'jpeg' => str_starts_with($head, "\xFF\xD8\xFF"),
            'png' => str_starts_with($head, "\x89PNG\r\n\x1A\n"),
            'gif' => str_starts_with($head, 'GIF87a') || str_starts_with($head, 'GIF89a'),
            'webp' => str_starts_with($head, 'RIFF') && substr($head, 8, 4) === 'WEBP',
            'pdf' => str_contains(substr($head, 0, 1024), '%PDF-'),
            'zip' => str_starts_with($head, "PK\x03\x04"),
            'glb' => str_starts_with($head, 'glTF'),
            'mp4', 'heic' => substr($head, 4, 4) === 'ftyp',
            'webm' => str_starts_with($head, "\x1A\x45\xDF\xA3"),
            'mp3' => str_starts_with($head, 'ID3') || (strlen($head) > 1 && ord($head[0]) === 0xFF && (ord($head[1]) & 0xE0) === 0xE0),
            'wav' => str_starts_with($head, 'RIFF') && substr($head, 8, 4) === 'WAVE',
            'ogg' => str_starts_with($head, 'OggS'),
            'ole' => str_starts_with($head, "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1"),
            default => true,
        };
    }

    /** PHP code tucked inside a picture or document (the classic "image that is really a web shell"). */
    private static function hidesPhp(string $path): bool
    {
        return self::grep($path, ['<?php', '<?=']);
    }

    private static function hasMacros(string $path): bool
    {
        $zip = new \ZipArchive;
        if ($zip->open($path, \ZipArchive::RDONLY) !== true) {
            return false;
        }
        $found = false;
        for ($i = 0; $i < $zip->numFiles && ! $found; $i++) {
            $name = strtolower((string) $zip->getNameIndex($i));
            $found = str_ends_with($name, 'vbaproject.bin') || str_ends_with($name, '.bin') && str_contains($name, 'activex');
        }
        $zip->close();

        return $found;
    }

    private static function launchesPrograms(string $path): bool
    {
        return self::grep($path, ['/Launch', '/EmbeddedFile']);
    }

    private static function scriptedSvg(string $path): bool
    {
        $svg = strtolower((string) file_get_contents($path, false, null, 0, 2_000_000));

        return str_contains($svg, '<script') || str_contains($svg, 'javascript:') || preg_match('/\son[a-z]+\s*=/', $svg) === 1
            || str_contains($svg, '<foreignobject') || str_contains($svg, '<!entity');
    }

    /** @param list<string> $needles */
    private static function grep(string $path, array $needles): bool
    {
        $in = fopen($path, 'rb');
        if ($in === false) {
            return false;
        }
        $carry = '';
        while (! feof($in)) {
            $chunk = $carry.(string) fread($in, 1 << 20);
            foreach ($needles as $n) {
                if (stripos($chunk, $n) !== false) {
                    fclose($in);

                    return true;
                }
            }
            $carry = substr($chunk, -16);
        }
        fclose($in);

        return false;
    }

    /** @return array{ok: false, reason: string, message: string, detail?: string} */
    private static function no(string $reason, string $message, ?string $detail = null): array
    {
        return ['ok' => false, 'reason' => $reason, 'message' => $message] + ($detail === null ? [] : ['detail' => mb_substr($detail, 0, 200)]);
    }
}
