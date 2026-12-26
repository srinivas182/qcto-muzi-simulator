<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Security\Threats;
use App\Security\UploadScanner;
use Illuminate\Console\Command;
use RuntimeException;
use Symfony\Component\Finder\Finder;

/**
 * SEC-5: stored files are scanned again with the latest virus signatures (a file that was clean last month can be
 * known as harmful today). By default it only reports and tells HQ; with --quarantine, a harmful file is moved to
 * storage/app/quarantine (not served) and the move is recorded. Weekly, report only.
 */
final class UploadsRescan extends Command
{
    protected $signature = 'uploads:rescan {--quarantine : move harmful files out of reach}';

    protected $description = 'Scan stored uploads again with the latest virus signatures';

    public function handle(Threats $threats): int
    {
        $host = (string) config('security.clamav.host');
        if ($host === '') {
            $this->warn('The virus scanner is not set up (CLAMAV_HOST is empty). Nothing to do.');

            return self::SUCCESS;
        }
        $root = storage_path('app');
        $files = Finder::create()->files()->in($root)->exclude(['quarantine', 'backups'])->ignoreDotFiles(false);
        $checked = 0;
        $found = [];
        foreach ($files as $file) {
            try {
                $answer = UploadScanner::clamd($host, (int) config('security.clamav.port'), $file->getPathname(), (int) config('security.clamav.timeout'));
            } catch (RuntimeException $e) {
                $this->error('The scanner stopped answering after '.$checked.' files: '.$e->getMessage());

                return self::FAILURE;
            }
            $checked++;
            if (! str_contains($answer, 'FOUND')) {
                continue;
            }
            $relative = $file->getRelativePathname();
            $found[] = $relative;
            $this->line("Harmful: {$relative} ({$answer})");
            $moved = false;
            if ($this->option('quarantine')) {
                $to = $root.'/quarantine/'.now()->format('Y-m-d').'/'.$relative;
                @mkdir(dirname($to), 0700, true);
                $moved = rename($file->getPathname(), $to);
            }
            $threats->record('virus', null, null, ['stored' => $relative, 'found' => mb_substr(trim(str_replace(['stream:', 'FOUND'], '', $answer)), 0, 120), 'quarantined' => $moved]);
        }
        $this->info("Checked {$checked} files; harmful: ".count($found).($found !== [] && ! $this->option('quarantine') ? '. Run with --quarantine to move them out of reach.' : '.'));

        return self::SUCCESS;
    }
}
