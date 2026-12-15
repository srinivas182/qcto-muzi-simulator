<?php

declare(strict_types=1);

namespace Database\Seeders\Content;

/**
 * U2-4c (Srini, 15 Dec 2026): Technical Support Windows fix-it. A user's PC with a missing driver, a stopped print
 * spooler, a full disk, a slow start-up, a disabled service or malware, from L1 to L4 (expert: any fault). Each job is
 * a JSON file in database/data/win whose cases (seeds) the Windows engine turns into a PC; the engine works out every
 * answer and CI proves the stored ones (web/src/test/win-cases.test.ts). Written by Mayura Consultancy Services;
 * published for the pilot with no subject-expert review on record (the experts validate them with the review tools).
 */
final class TechnicalSupportWindows
{
    public const FAMILIES = [];

    public const LESSONS = [];

    public const TESTS = [];

    public const DIR = 'database/data/win';

    /** @return list<array<string, mixed>> */
    public static function scenarios(): array
    {
        $files = glob(base_path(self::DIR.'/*.json')) ?: [];
        sort($files);
        $out = [];
        foreach ($files as $file) {
            $out[] = json_decode((string) file_get_contents($file), true, 64, JSON_THROW_ON_ERROR);
        }

        return $out;
    }
}
