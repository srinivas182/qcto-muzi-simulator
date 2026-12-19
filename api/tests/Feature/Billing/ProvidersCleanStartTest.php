<?php

declare(strict_types=1);

namespace Tests\Feature\Billing;

use App\Billing\Invoicer;
use App\Billing\PackageCatalogue;
use App\Models\BillingSetting;
use App\Models\Package;
use App\Models\Programme;
use App\Models\Tenant;
use App\Programmes\GuideImporter;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Access\AccessTestCase;

/** CP-0: a clean start: every provider and package goes, HQ's work stays, fresh default packages are published. */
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

        $this->artisan('providers:clean-start', ['--yes' => true, '--providers' => '2'])->assertSuccessful();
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
}
