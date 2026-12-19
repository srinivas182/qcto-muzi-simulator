<?php

declare(strict_types=1);

namespace App\Documents;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use ZipArchive;

/**
 * U7-1a: checks an uploaded template by its content, not its name. Word files must be real .docx packages
 * without macros; PDFs must be real PDFs without scripts, launch actions or embedded files. Large or nested
 * archives are refused (zip bombs).
 */
final class TemplateFiles
{
    public const MAX_BYTES = 10 * 1024 * 1024;

    private const MAX_UNPACKED = 60 * 1024 * 1024;

    /** @return 'docx'|'pdf'|'xlsx'|'xls' */
    public static function check(UploadedFile $file): string
    {
        $path = (string) $file->getRealPath();
        $size = (int) $file->getSize();
        if ($size <= 0 || $size > self::MAX_BYTES) {
            self::fail('The file must be smaller than 10 MB.');
        }
        $head = (string) file_get_contents($path, false, null, 0, 8);
        if (str_starts_with($head, '%PDF-')) {
            $raw = (string) file_get_contents($path);
            foreach (['/JavaScript', '/JS ', '/Launch', '/EmbeddedFile', '/RichMedia'] as $bad) {
                if (str_contains($raw, $bad)) {
                    self::fail('This PDF contains scripts or attachments. Save it again as a plain PDF and upload it.');
                }
            }

            return 'pdf';
        }
        // SF-2: an old Excel (.xls) form, by its content and its name (old Word .doc files share the format).
        if (str_starts_with($head, "\xD0\xCF\x11\xE0") && strtolower($file->getClientOriginalExtension()) === 'xls') {
            return 'xls';
        }
        if (str_starts_with($head, "PK\x03\x04")) {
            $zip = new ZipArchive;
            if ($zip->open($path) !== true) {
                self::fail('This Word file is damaged. Open it in Word, save it as .docx and upload it again.');
            }
            $unpacked = 0;
            $document = false;
            $workbook = false;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                $name = (string) ($stat['name'] ?? '');
                $unpacked += (int) ($stat['size'] ?? 0);
                if (str_contains($name, '..') || str_starts_with($name, '/')) {
                    $zip->close();
                    self::fail('This Word file is not safe to open.');
                }
                if (stripos($name, 'vbaProject') !== false || stripos($name, 'activeX') !== false) {
                    $zip->close();
                    self::fail('This file has macros. Save it without macros (.docx or .xlsx) and upload it again.');
                }
                $document = $document || $name === 'word/document.xml';
                $workbook = $workbook || $name === 'xl/workbook.xml';
            }
            $count = $zip->numFiles;
            $zip->close();
            if ($count > 2000 || $unpacked > self::MAX_UNPACKED) {
                self::fail('This Word file is too large once opened.');
            }
            if (! $document && $workbook) {
                return 'xlsx'; // SF-2: an Excel form, turned into a PDF when it is stored
            }
            if (! $document) {
                self::fail('Only Word (.docx), PDF and Excel (.xlsx, .xls) files can be templates. Old .doc files: open in Word and save as .docx.');
            }

            return 'docx';
        }
        self::fail('Only Word (.docx), PDF and Excel (.xlsx, .xls) files can be templates. Old .doc files: open in Word and save as .docx.');
    }

    private static function fail(string $message): never
    {
        throw ValidationException::withMessages(['file' => $message]);
    }
}
