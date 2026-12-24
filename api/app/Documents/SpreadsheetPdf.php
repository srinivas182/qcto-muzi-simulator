<?php

declare(strict_types=1);

namespace App\Documents;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * SF-2: an Excel form (a SETA's facilitation or monitoring report) turned into a PDF by LibreOffice, macros never run.
 * OB-11: also a Word CV, so the academy can read it on the page.
 */
final class SpreadsheetPdf
{
    public static function convert(string $raw, string $type, string $failed = 'This Excel file could not be turned into a PDF. Open it in Excel, save it again and upload it.'): string
    {
        $dir = storage_path('app/tmp/xls-'.Str::uuid()->toString());
        File::ensureDirectoryExists($dir);
        try {
            $in = $dir.'/form.'.$type;
            file_put_contents($in, $raw);
            $run = Process::timeout(90)->env(['HOME' => $dir])->run([
                'soffice', '-env:UserInstallation=file://'.$dir.'/profile', '--headless', '--norestore', '--nologo', '--convert-to', 'pdf', '--outdir', $dir, $in,
            ]);
            $pdf = $dir.'/form.pdf';
            if (! $run->successful() || ! is_file($pdf)) {
                throw ValidationException::withMessages(['file' => $failed]);
            }

            return (string) file_get_contents($pdf);
        } finally {
            File::deleteDirectory($dir);
        }
    }
}
