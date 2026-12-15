<?php

declare(strict_types=1);

namespace Database\Seeders\Content;

/**
 * U2-4d (Srini, 15 Dec 2026): Technical Support help-desk shift. A queue of tickets to prioritise (impact × urgency),
 * work in the right order and fix within their service levels, each at the desk its fault needs (the command prompt,
 * Windows fix-it or the network builder), then a shift handover; L1 to L4. Each job is a JSON file in
 * database/data/shift whose cases (seeds) the shift engine turns into a queue; the engine works out every answer and
 * CI proves the stored ones (web/src/test/shift-cases.test.ts). Written by Mayura Consultancy Services; published for
 * the pilot with no subject-expert review on record (the experts validate them with the review tools).
 */
final class TechnicalSupportShift
{
    public const FAMILIES = [];

    public const LESSONS = [];

    public const TESTS = [];

    public const DIR = 'database/data/shift';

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
