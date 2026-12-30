<?php

declare(strict_types=1);

namespace App\Platform;

use Database\Seeders\DemoSeeder;

/**
 * When the demo academy (slug "ubuntu") may be seeded or reset.
 *
 * Anywhere but production: always. In production only for live story runs (Srini, 30 Dec 2026): STORY_RUNS=true and a
 * private DEMO_PASSWORD (never the public one from the docs). Only the demo academy is ever touched; no other academy
 * can be reset by this path.
 */
final class DemoGuard
{
    public static function allowed(): bool
    {
        if (! app()->isProduction()) {
            return true;
        }
        $password = (string) config('app.demo_password');

        return (bool) config('app.story_runs') && $password !== '' && $password !== DemoSeeder::PUBLIC_PASSWORD;
    }
}
