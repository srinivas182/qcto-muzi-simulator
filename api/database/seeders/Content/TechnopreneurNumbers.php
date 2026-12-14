<?php

declare(strict_types=1);

namespace Database\Seeders\Content;

/**
 * Technopreneur business numbers (P4-2, 15 Dec 2026): township business cases where the learner works out the fixed
 * costs, contribution, break-even, worst case and start-up capital, then advises the owner. Linked to the practical
 * activities (PM-01 viability, PM-03 profit and break-even). Each job is a JSON file in database/data/biz whose cases
 * (seeds) the business engine turns into businesses; the engine works out every answer and CI proves the stored ones
 * (web/src/test/biz-cases.test.ts). Written by Mayura Consultancy Services; published for the pilot with no
 * subject-expert review on record.
 */
final class TechnopreneurNumbers
{
    public const FAMILIES = [];

    public const LESSONS = [];

    public const TESTS = [];

    public const DIR = 'database/data/biz';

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
