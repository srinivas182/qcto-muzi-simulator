<?php

declare(strict_types=1);

namespace Database\Seeders\Content;

/**
 * U2-4b (Srini, 15 Dec 2026): Technical Support network building. Cable and set up an office network, or fix
 * one someone else built, from L1 to L4. Each job is a JSON file in
 * database/data/netbuild whose cases (seeds) the builder engine turns into an office; the engine works out every answer and CI
 * proves the stored ones (web/src/test/netbuild-cases.test.ts). Written by Mayura Consultancy Services; published for the
 * pilot with no subject-expert review on record (the experts validate them with the review tools).
 */
final class TechnicalSupportBuild
{
    public const FAMILIES = [];

    public const LESSONS = [];

    public const TESTS = [];

    public const DIR = 'database/data/netbuild';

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
