<?php

declare(strict_types=1);

namespace Tests\Feature\Platform;

use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/** Sprint 7.5: no server on the internet may run the demo with the password published in the docs. */
final class DemoPasswordTest extends TestCase
{
    use RefreshDatabase;

    public function test_ops_check_fails_a_demo_server_that_uses_the_public_password(): void
    {
        $this->app['env'] = 'staging';
        config(['app.demo_password' => DemoSeeder::PUBLIC_PASSWORD]);

        Artisan::call('ops:check');

        $this->assertMatchesRegularExpression('/FAIL\s+Demo accounts use a private password/', Artisan::output());
    }

    public function test_a_private_demo_password_passes_and_is_what_the_seeder_uses(): void
    {
        $this->app['env'] = 'staging';
        config(['app.demo_password' => 'a-private-one-9f3k2']);

        Artisan::call('ops:check');
        $this->assertMatchesRegularExpression('/ok\s+Demo accounts use a private password/', Artisan::output());

        $this->seed(DemoSeeder::class);
        $login = fn (string $password) => $this->postJson('http://admin.simuwork.test/api/v1/platform/auth/login', ['email' => 'srini@hq.demo', 'password' => $password]);
        $login(DemoSeeder::PUBLIC_PASSWORD)->assertStatus(422);
        $login('a-private-one-9f3k2')->assertOk();
    }
}
