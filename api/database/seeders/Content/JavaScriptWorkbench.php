<?php

declare(strict_types=1);

namespace Database\Seeders\Content;

/**
 * JavaScript Programmer coding jobs on the workbench (P2a, from 14 Dec 2026), linked to the curriculum's practical
 * activities (SP-220373). Each job is a JSON file in database/data/workbench/javascript: the checking engine
 * (web/src/test/workbench-jobs.test.ts) proves every one in CI and writes its expected values and fresh data sets from
 * the reference solution, and this pack loads the same files. Written by Mayura Consultancy Services; published for
 * the pilot with no subject-expert review on record (the experts validate them with the review tools).
 */
final class JavaScriptWorkbench
{
    public const FAMILIES = [];

    public const LESSONS = [];

    public const TESTS = [];

    public const DIR = 'database/data/workbench/javascript';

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
