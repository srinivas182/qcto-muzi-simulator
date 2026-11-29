<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * `php artisan db:seed` (or `migrate:fresh --seed`) loads the demo world outside production.
 *
 * Production starts empty: the first HQ account comes from `php artisan platform:staff-create`, never from a seeder.
 * Every row here goes through the tenant context, so row-level security still applies while seeding.
 */
final class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command->warn('Nothing to seed in production.');

            return;
        }

        $this->call(DemoSeeder::class);
    }
}
