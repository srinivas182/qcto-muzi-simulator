<?php

declare(strict_types=1);

namespace Tests\Feature\Platform;

use App\Models\Tenant;
use App\Programmes\GuideImporter;
use App\Tenancy\TenantContext;
use Database\Seeders\DemoSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Sprint 7.4: the demo provider can be put back to a clean state; nothing else is touched. */
final class DemoResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_reset_rebuilds_only_the_demo_provider_and_never_runs_in_production(): void
    {
        app(GuideImporter::class)->import(publish: true);
        $this->artisan('db:seed', ['--class' => 'Database\\Seeders\\DemoSeeder'])->assertSuccessful();
        $platform = fn (callable $f) => app(TenantContext::class)->runAs(null, $f, platform: true);
        $tenantId = $platform(fn () => DB::table('tenants')->where('slug', 'ubuntu')->value('id'));
        $platform(fn () => DB::table('learners')->where('tenant_id', $tenantId)->update(['first_names' => 'Messed-up']));
        $hqContent = $platform(fn () => DB::table('activities')->count());
        $this->assertGreaterThan(0, $platform(fn () => DB::table('invoices')->where('tenant_id', $tenantId)->count()));

        // Invoices are still legal documents everywhere else.
        $this->expectExceptionOnce(fn () => $platform(fn () => DB::transaction(fn () => DB::table('invoices')->where('tenant_id', $tenantId)->delete())), 'invoices cannot be deleted');

        app()->detectEnvironment(fn () => 'production');
        $this->artisan('demo:reset', ['--force' => true])->expectsOutputToContain('never runs in production')->assertFailed();
        app()->detectEnvironment(fn () => 'testing');

        $this->artisan('demo:reset', ['--force' => true])->expectsOutput('The demo provider is fresh again.')->assertSuccessful();
        $fresh = $platform(fn () => DB::table('tenants')->where('slug', 'ubuntu')->value('id'));
        $this->assertNotSame($tenantId, $fresh);
        $this->assertSame(0, $platform(fn () => DB::table('learners')->where('first_names', 'Messed-up')->count()));
        $this->assertGreaterThan(0, $platform(fn () => DB::table('learners')->where('tenant_id', $fresh)->count()));
        $this->assertSame($hqContent, $platform(fn () => DB::table('activities')->count())); // HQ content untouched
        $this->assertSame(0, $platform(fn () => DB::table('users')->where('tenant_id', $tenantId)->count())); // the old provider's people are gone
    }

    public function test_in_production_only_live_story_runs_with_a_private_password_reset_the_demo_and_nothing_else(): void
    {
        app(GuideImporter::class)->import(publish: true);
        $this->artisan('db:seed', ['--class' => 'Database\\Seeders\\DemoSeeder'])->assertSuccessful();
        $platform = fn (callable $f) => app(TenantContext::class)->runAs(null, $f, platform: true);
        $other = $platform(fn () => Tenant::query()->create(['slug' => 'test-academy-2', 'name' => 'Test Academy 2', 'status' => 'active'])->id);
        $old = $platform(fn () => DB::table('tenants')->where('slug', 'ubuntu')->value('id'));

        app()->detectEnvironment(fn () => 'production');
        // STORY_RUNS off: refused.
        config(['app.story_runs' => false, 'app.demo_password' => 'a-private-one-xyz']);
        $this->artisan('demo:reset', ['--force' => true])->assertFailed();
        // STORY_RUNS on but the public password: refused.
        config(['app.story_runs' => true, 'app.demo_password' => DemoSeeder::PUBLIC_PASSWORD]);
        $this->artisan('demo:reset', ['--force' => true])->assertFailed();
        $this->assertSame($old, $platform(fn () => DB::table('tenants')->where('slug', 'ubuntu')->value('id')));
        // STORY_RUNS on with a private password: the demo academy, and only it, is fresh again.
        config(['app.story_runs' => true, 'app.demo_password' => 'a-private-one-xyz']);
        $this->artisan('demo:reset', ['--force' => true])->expectsOutput('The demo provider is fresh again.')->assertSuccessful();
        app()->detectEnvironment(fn () => 'testing');

        $this->assertNotSame($old, $platform(fn () => DB::table('tenants')->where('slug', 'ubuntu')->value('id')));
        $this->assertSame(1, $platform(fn () => DB::table('tenants')->where('id', $other)->where('slug', 'test-academy-2')->count()));
    }

    private function expectExceptionOnce(callable $f, string $message): void
    {
        try {
            $f();
            $this->fail('Expected: '.$message);
        } catch (QueryException $e) {
            $this->assertStringContainsString($message, $e->getMessage());
        }
    }
}
