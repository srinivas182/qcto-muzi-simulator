<?php

declare(strict_types=1);

namespace Database\Seeders\Content;

/** The Git simulator jobs (P2b-3) for the Python Programmer, linked to its PM-01 Git practical activities. */
final class PythonGit
{
    public const FAMILIES = [];

    public const LESSONS = [];

    public const TESTS = [];

    /** @return list<array<string, mixed>> */
    public static function scenarios(): array
    {
        return GitLevels::for('PYP');
    }
}
