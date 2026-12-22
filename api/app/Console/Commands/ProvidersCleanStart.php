<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Audit\AuditLogger;
use App\Billing\PackageCatalogue;
use App\Models\Package;
use App\Models\Programme;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Database\Seeders\DemoSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * CP-0 (Srini, 19 Dec 2026): a clean start. It removes every training provider (their people, learners, classes,
 * documents, invoices and uploaded files). HQ's own work stays: programmes, courses, simulators, templates, HQ staff,
 * the price list (packages and seat prices), settings, integration keys and the audit log.
 *
 * OPS-5 (Srini, 22 Dec 2026, "reset full demo data except HQ and do fresh demo"): it also clears HQ's lists that only
 * hold test traffic: academy sign-ups, Book a Demo requests, Ask Julo questions and payment gateway events. The price
 * list is now kept; --fresh-packages replaces it with one default package per live programme (CP-0's behaviour).
 * --demo seeds the Ubuntu sample academy again afterwards (never in production). Without --yes it only lists.
 *
 *   ./deploy.sh backup                                    (first: an encrypted backup)
 *   ./deploy.sh artisan providers:clean-start             (list)
 *   ./deploy.sh artisan providers:clean-start --yes --providers=N   (N = the number listed, as a check)
 */
final class ProvidersCleanStart extends Command
{
    /** Default seat prices (rand per seat for a 12-month term), from HQ's Technical Support package of 19 Dec 2026. */
    public const BANDS = [10 => 250000, 50 => 210000, 200 => 180000];

    protected $signature = 'providers:clean-start {--yes : Really delete} {--providers= : The number of providers listed, as a check}
        {--fresh-packages : Also replace the price list with one default package per live programme}
        {--demo : Then seed the Ubuntu sample academy again (not in production)}';

    protected $description = 'Delete every training provider and HQ\'s test lists (sign-ups, demo requests, website questions); HQ\'s work and price list stay';

    /** OPS-5: HQ lists that hold only test traffic before launch; nothing in them belongs to HQ's own work. */
    public const TEST_LISTS = ['signups' => 'academy sign-ups', 'demo_requests' => 'Book a Demo requests', 'website_questions' => 'Ask Julo questions', 'payment_events' => 'payment gateway events'];

    public function handle(TenantContext $context, PackageCatalogue $catalogue, AuditLogger $audit): int
    {
        $rc = $context->runAs(null, function () use ($catalogue, $audit): int {
            $tenants = Tenant::withTrashed()->orderBy('name')->get();
            $this->line('Training providers to delete: '.$tenants->count());
            foreach ($tenants as $t) {
                $people = DB::table('users')->where('tenant_id', $t->id)->count();
                $this->line("  - {$t->name} ({$t->slug}): {$people} people");
            }
            foreach (self::TEST_LISTS as $table => $label) {
                $this->line(ucfirst($label).' to delete: '.DB::table($table)->count());
            }
            $freshPackages = (bool) $this->option('fresh-packages');
            $programmes = Programme::query()->where('status', 'active')->whereHas('versions', fn ($q) => $q->where('status', 'published'))->orderBy('title')->get();
            if ($freshPackages) {
                $this->line('Packages to delete: '.Package::query()->count());
                $this->line('Fresh packages to create: '.$programmes->count().' ('.$programmes->pluck('title')->implode(', ').')');
            } else {
                $this->line('Price list kept: '.Package::query()->count().' packages');
            }
            if ($this->option('demo') && app()->isProduction()) {
                $this->error('--demo never runs in production: the sample academy is for demo servers only. Leave out --demo.');

                return self::FAILURE;
            }

            if (! $this->option('yes')) {
                $this->comment("Nothing deleted. To go ahead: providers:clean-start --yes --providers={$tenants->count()}");

                return self::SUCCESS;
            }
            if ((string) $this->option('providers') !== (string) $tenants->count()) {
                $this->error("Add --providers={$tenants->count()} (the number listed) to confirm.");

                return self::FAILURE;
            }
            $actor = User::query()->whereNull('tenant_id')->whereHas('roles', fn ($q) => $q->where('key', 'super_admin'))->orderBy('created_at')->first();
            if (! $actor instanceof User) {
                $this->error('No HQ Super Admin found to own the new packages.');

                return self::FAILURE;
            }

            $files = 0;
            foreach ($tenants as $t) {
                $files += $this->deleteFiles($t);
                foreach ($t->domains()->pluck('host') as $host) {
                    Cache::forget('tenancy:host:'.$host);
                }
                DB::transaction(function () use ($t): void {
                    DB::statement("SET LOCAL app.clean_start = 'on'"); // only here: invoices and their documents may go with the provider
                    $t->forceDelete(); // everything that belongs to the provider cascades
                });
                $this->line("  deleted {$t->name}");
            }
            $cleared = [];
            foreach (array_keys(self::TEST_LISTS) as $table) {
                $cleared[$table] = DB::table($table)->delete();
            }
            $made = [];
            if ($freshPackages) {
                DB::transaction(function (): void {
                    DB::statement("SET LOCAL app.clean_start = 'on'");
                    DB::table('package_prices')->delete();
                    DB::table('packages')->delete();
                });
            }
            foreach ($freshPackages ? $programmes : [] as $p) {
                $package = $catalogue->create([
                    'name' => "{$p->title}: simulators and courses, 12 months", 'programme' => $p->code,
                    'description' => 'Everything a class needs for a full year: every course, simulator, quiz and assessment.',
                    'includes_simulators' => true, 'includes_courses' => true, 'billing' => Package::TERM, 'term_months' => 12, 'min_seats' => array_key_first(self::BANDS),
                ], $actor);
                $catalogue->setPrices($package, array_map(fn (int $from, int $cents) => ['from_seats' => $from, 'unit_price_cents' => $cents], array_keys(self::BANDS), self::BANDS), $actor);
                try {
                    $catalogue->publish($package, $actor);
                    $made[] = $p->title;
                } catch (Throwable $e) {
                    $this->warn("  {$p->title}: left as a draft ({$e->getMessage()})");
                }
            }
            $audit->record('platform.clean_start', $actor, null, ['providers' => $tenants->count(), 'files' => $files, 'packages' => count($made), 'cleared' => $cleared], $actor);
            $this->info("Done: {$tenants->count()} providers and their {$files} files deleted; ".array_sum($cleared).' test records cleared; '
                .($freshPackages ? count($made).' fresh packages published.' : 'price list kept.'));

            return self::SUCCESS;
        }, platform: true);
        if ($rc === self::SUCCESS && $this->option('yes') && $this->option('demo')) {
            $this->call('db:seed', ['--class' => DemoSeeder::class, '--force' => true]); // the Ubuntu sample academy, fresh
        }

        return $rc;
    }

    /** Uploaded files that belong to the provider: every *_path column of its tables, and its own folders. */
    private function deleteFiles(Tenant $t): int
    {
        $n = 0;
        $columns = DB::select("SELECT c.table_name, c.column_name FROM information_schema.columns c
            JOIN information_schema.columns k ON k.table_name = c.table_name AND k.table_schema = c.table_schema AND k.column_name = 'tenant_id'
            WHERE c.table_schema = current_schema() AND c.column_name LIKE '%\\_path' AND c.data_type IN ('character varying', 'text')");
        foreach ($columns as $col) {
            foreach (DB::table($col->table_name)->where('tenant_id', $t->id)->whereNotNull($col->column_name)->pluck($col->column_name) as $path) {
                foreach (['local', 'public'] as $disk) {
                    if (is_string($path) && $path !== '' && Storage::disk($disk)->exists($path)) {
                        Storage::disk($disk)->delete($path);
                        $n++;
                    }
                }
            }
        }
        foreach (['local', 'public'] as $disk) {
            foreach (["tenants/{$t->id}", "tenants/{$t->slug}"] as $dir) {
                Storage::disk($disk)->deleteDirectory($dir);
            }
        }

        return $n;
    }
}
