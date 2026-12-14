<?php

declare(strict_types=1);

namespace Database\Seeders\Content;

/**
 * Git simulator jobs (P2b-3, from 14 Dec 2026) for PM-01 "Getting started with GIT" (PA0401 to PA0405), the same in
 * every coding programme. Each job is a JSON file in database/data/git; the checking engine
 * (web/src/test/git-levels.test.ts) plays its reference solution in CI and proves every goal is met, and that the
 * starting repository does not already meet them. A programme's pack gives the codes its prefix. Written by Mayura
 * Consultancy Services; published for the pilot with no subject-expert review on record.
 */
final class GitLevels
{
    public const DIR = 'database/data/git';

    /** @return list<array<string, mixed>> */
    public static function for(string $prefix): array
    {
        $files = glob(base_path(self::DIR.'/*.json')) ?: [];
        sort($files);
        $out = [];
        foreach ($files as $file) {
            $job = json_decode((string) file_get_contents($file), true, 64, JSON_THROW_ON_ERROR);
            $job['code'] = "{$prefix}-{$job['code']}";
            $job['outcomes'] = array_map(fn (string $o) => "{$prefix}-{$o}", $job['outcomes']);
            $job['content']['outcome'] = "{$prefix}-{$job['content']['outcome']}";
            $out[] = $job;
        }

        return $out;
    }
}
