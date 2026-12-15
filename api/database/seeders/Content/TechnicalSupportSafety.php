<?php

declare(strict_types=1);

namespace Database\Seeders\Content;

/**
 * U2-4e (Srini, 15 Dec 2026): Technical Support workshop safety and preventive maintenance (US 114636). Walk a repair
 * workshop for hazards, make each safe (a dangerous choice fails a real job), do a maintenance job in order and log
 * it; L1 to L4. Each job is a JSON file in database/data/safety whose cases (seeds) the safety engine turns into a
 * workshop; CI proves every one (web/src/test/safety-cases.test.ts). Written by Mayura Consultancy Services; published
 * for the pilot with no subject-expert review on record (the experts validate them with the review tools).
 */
final class TechnicalSupportSafety
{
    public const FAMILIES = [];

    public const LESSONS = [];

    public const TESTS = [];

    public const DIR = 'database/data/safety';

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
