<?php

declare(strict_types=1);

namespace Database\Seeders\Content;

/**
 * U2-4a (Srini, 15 Dec 2026): Technical Support network troubleshooting at the command prompt. A user's PC with
 * one fault (cable, DHCP, gateway, DNS, IP clash, wrong Wi-Fi), from L1 to L4. Each job is a JSON file in
 * database/data/net whose cases (seeds) the network engine turns into an office; the engine works out every answer and CI
 * proves the stored ones (web/src/test/net-cases.test.ts). Written by Mayura Consultancy Services; published for the
 * pilot with no subject-expert review on record (the experts validate them with the review tools).
 */
final class TechnicalSupportCli
{
    public const FAMILIES = [];

    public const LESSONS = [];

    public const TESTS = [];

    public const DIR = 'database/data/net';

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
