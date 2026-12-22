<?php

declare(strict_types=1);

namespace Tests\Feature\Billing;

use App\Billing\Invoicer;
use App\Billing\PackageCatalogue;
use App\Console\Commands\ProvidersCleanStart;
use App\Models\BillingSetting;
use App\Models\Package;
use App\Models\Programme;
use App\Models\Tenant;
use App\Programmes\GuideImporter;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Feature\Access\AccessTestCase;

/**
 * CP-0: a clean start: every provider goes and HQ's work stays; with --fresh-packages the price list is replaced by
 * default packages. OPS-5: without it the price list is kept, and HQ's test lists are cleared.
 */
final class ProvidersCleanStartTest extends AccessTestCase
{
    public function test_it_lists_first_then_deletes_every_provider_and_package_and_publishes_fresh_ones(): void
    {
        Storage::fake('local');
        app(GuideImporter::class)->import(publish: true);
        app(TenantContext::class)->clear();
        [$hq] = $this->person(null, 'super_admin', ['email' => 'srini@hq.test']);
        BillingSetting::current()->update(['seller_name' => 'Julocode', 'vat_number' => '4987654321', 'bank' => ['bank' => 'FNB', 'account_number' => '62812345678', 'branch_code' => '250655']]);
        $old = app(TenantContext::class)->runAs(null, function () use ($hq): Package {
            $c = app(PackageCatalogue::class);
            $p = $c->create(['name' => 'Old TS', 'programme' => 'technical-support', 'includes_simulators' => true, 'includes_courses' => true, 'billing' => 'term', 'term_months' => 12, 'min_seats' => 1], $hq);
            $c->setPrices($p, [['from_seats' => 1, 'unit_price_cents' => 99900]], $hq);

            return $c->publish($p, $hq);
        }, platform: true);
        // The provider has an issued invoice (normally undeletable) and an uploaded file.
        app(TenantContext::class)->runAs($this->ubuntu, function (): void {
            app(Invoicer::class)->issue($this->ubuntu, 'seats', [['description' => 'Seats', 'quantity' => 1, 'unit_cents' => 1000, 'amount_cents' => 1000]], null, null, null);
        });
        Storage::disk('local')->put("tenants/{$this->ubuntu->id}/logo.png", 'x');
        [$learner] = $this->person($this->ubuntu, 'learner');

        $this->artisan('providers:clean-start')->expectsOutputToContain('Training providers to delete: 2')->assertSuccessful();
        $this->assertSame(2, Tenant::query()->count()); // listing deletes nothing
        $this->artisan('providers:clean-start', ['--yes' => true, '--providers' => '5'])->assertFailed(); // the wrong count stops it

        $this->artisan('providers:clean-start', ['--yes' => true, '--providers' => '2', '--fresh-packages' => true])->assertSuccessful();
        $this->assertSame(0, Tenant::withTrashed()->count());
        $users = app(TenantContext::class)->runAs(null, fn () => DB::table('users')->pluck('id')->all(), platform: true);
        $this->assertNotContains($learner->id, $users);
        $this->assertSame(0, app(TenantContext::class)->runAs(null, fn () => DB::table('invoices')->count(), platform: true));
        $this->assertFalse(Storage::disk('local')->exists("tenants/{$this->ubuntu->id}/logo.png"));
        $this->assertContains($hq->id, $users); // HQ stays
        $this->assertGreaterThan(0, Programme::query()->count()); // programmes stay

        $fresh = Package::query()->with('prices')->get();
        $this->assertFalse($fresh->contains('id', $old->id));
        $live = Programme::query()->where('status', 'active')->whereHas('versions', fn ($q) => $q->where('status', 'published'))->count();
        $this->assertSame($live, $fresh->where('status', Package::PUBLISHED)->count());
        $this->assertSame([10 => 250000, 50 => 210000, 200 => 180000], $fresh->first()->prices->pluck('unit_price_cents', 'from_seats')->all());
    }

    public function test_ops5_keeps_the_price_list_clears_hq_test_lists_and_never_seeds_the_demo_in_production(): void
    {
        Storage::fake('local');
        app(GuideImporter::class)->import(publish: true);
        app(TenantContext::class)->clear();
        [$hq] = $this->person(null, 'super_admin', ['email' => 'srini@hq.test']);
        $kept = app(TenantContext::class)->runAs(null, function () use ($hq): Package {
            $c = app(PackageCatalogue::class);
            $p = $c->create(['name' => 'TS seats', 'programme' => 'technical-support', 'includes_simulators' => true, 'includes_courses' => true, 'billing' => 'term', 'term_months' => 12, 'min_seats' => 1], $hq);
            $c->setPrices($p, [['from_seats' => 1, 'unit_price_cents' => 123400]], $hq);

            return $c->publish($p, $hq);
        }, platform: true);
        $platform = fn (callable $f) => app(TenantContext::class)->runAs(null, $f, platform: true);
        $platform(function (): void {
            DB::table('demo_requests')->insert(['id' => (string) Str::uuid(), 'name' => 'Test', 'email' => 't@example.test', 'academy' => 'Test Academy', 'created_at' => now(), 'updated_at' => now()]);
        });
        $this->assertSame(1, $platform(fn () => DB::table('demo_requests')->count()));

        // Listing shows the test lists and that the price list stays; nothing is deleted.
        $this->artisan('providers:clean-start')->expectsOutputToContain('Book a Demo requests to delete: 1')->expectsOutputToContain('Price list kept: 1 packages')->assertSuccessful();

        app()->detectEnvironment(fn () => 'production');
        $this->artisan('providers:clean-start', ['--yes' => true, '--providers' => '2', '--demo' => true])->expectsOutputToContain('never runs in production')->assertFailed();
        $this->assertSame(2, Tenant::query()->count()); // refused before anything was deleted
        app()->detectEnvironment(fn () => 'testing');

        $this->artisan('providers:clean-start', ['--yes' => true, '--providers' => '2'])->expectsOutputToContain('price list kept')->assertSuccessful();
        $this->assertSame(0, Tenant::withTrashed()->count());
        foreach (array_keys(ProvidersCleanStart::TEST_LISTS) as $table) {
            $this->assertSame(0, $platform(fn () => DB::table($table)->count()), $table);
        }
        $this->assertTrue(Package::query()->whereKey($kept->id)->exists()); // HQ's price list stays
        $this->assertSame([1 => 123400], Package::query()->with('prices')->find($kept->id)->prices->pluck('unit_price_cents', 'from_seats')->all());
        $this->assertContains($hq->id, $platform(fn () => DB::table('users')->pluck('id')->all()));
        $this->assertSame(1, $platform(fn () => DB::table('audit_logs')->where('action', 'platform.clean_start')->count()));
    }
}
