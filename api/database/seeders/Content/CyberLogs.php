<?php

declare(strict_types=1);

namespace Database\Seeders\Content;

/**
 * Cybersecurity Defender log investigations (P4-1, 15 Dec 2026): find the attack hidden in a morning of logs, then
 * respond. Linked to the curriculum's practical activities (PM-02, detect threats). Each job is a JSON file in
 * database/data/soc whose cases (seeds) the log engine turns into logs; the engine works out every answer and CI
 * proves the stored ones (web/src/test/soc-cases.test.ts). Written by Mayura Consultancy Services; published for the
 * pilot with no subject-expert review on record (the experts validate them with the review tools).
 */
final class CyberLogs
{
    public const FAMILIES = [];

    public const LESSONS = [];

    public const TESTS = [];

    public const DIR = 'database/data/soc';

    /** @return list<array<string, mixed>> */
    public static function scenarios(): array
    {
        $files = glob(base_path(self::DIR.'/*.json')) ?: [];
        sort($files);
        $out = [];
        foreach ($files as $file) {
            $job = json_decode((string) file_get_contents($file), true, 64, JSON_THROW_ON_ERROR);
            unset($job['engine']); // the engine's generator never goes into the content
            $out[] = $job;
        }

        return $out;
    }
}
