<?php

declare(strict_types=1);

namespace Tests\Feature\Learners;

use App\Learners\IdNumbers;
use App\Models\Application;
use App\Models\Learner;
use App\Programmes\GuideImporter;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Access\AccessTestCase;

/** OPS-2: phone numbers an academy can't reach: fixed by the academy; HQ sees counts only. */
final class PhoneCheckTest extends AccessTestCase
{
    private function learner(string $first, string $phone, string $passport): string
    {
        return Learner::query()->create(['first_names' => $first, 'surname' => 'Test', 'id_type' => 'passport', 'phone' => $phone, 'status' => 'active'] + IdNumbers::protect('passport', $passport))->id;
    }

    public function test_ops2_the_academy_fixes_its_own_numbers_and_hq_sees_counts_only(): void
    {
        app(GuideImporter::class)->import(publish: true);
        $programme = (string) DB::table('programmes')->where('code', 'technical-support')->value('id');
        $ids = app(TenantContext::class)->runAs($this->ubuntu, function () use ($programme): array {
            $ids = ['fmt' => $this->learner('Thandiwe', '0825550101', 'P0000001'), 'bad' => $this->learner('Priya', '+913511765', 'P0000002'), 'ok' => $this->learner('Sipho', '+27825550103', 'P0000003')];
            $ids['app'] = Application::query()->create(['programme_id' => $programme, 'first_names' => 'Ayanda', 'surname' => 'Nkosi', 'id_type' => 'passport', 'phone' => '12345', 'email' => 'a@example.test', 'locale' => 'en', 'consent_version' => '2026-12', 'status' => 'new'] + IdNumbers::protect('passport', 'P0000004'))->id;

            return $ids;
        });
        app(TenantContext::class)->runAs($this->lebone, fn () => $this->learner('Lerato', '+2782', 'P0000009'));
        [, $admin] = $this->person($this->ubuntu, 'tp_admin');
        $h = $this->bearer($admin);

        $items = collect($this->fresh()->getJson($this->url('/phone-check'), $h)->assertOk()->json('data'));
        $this->assertSame(3, $items->count()); // the good number and the other academy's are not listed
        $this->assertSame('+27825550101', $items->firstWhere('id', $ids['fmt'])['fix']);
        $this->assertNull($items->firstWhere('id', $ids['bad'])['fix']);
        $this->assertSame('applicant', $items->firstWhere('id', $ids['app'])['type']);

        $this->fresh()->postJson($this->url('/phone-check/fix-formats'), [], $h)->assertOk()->assertJsonPath('data.fixed', 1)->assertJsonCount(2, 'data.items');
        $this->fresh()->putJson($this->url("/phone-check/learner/{$ids['bad']}"), ['phone' => '+91 98765 43210'], $h)->assertOk()->assertJsonPath('data.phone', '+919876543210');
        $this->fresh()->putJson($this->url("/phone-check/applicant/{$ids['app']}"), ['phone' => 'not a number'], $h)->assertStatus(422);
        $this->assertAudited('phone.corrected');
        $this->assertSame('+27825550101', app(TenantContext::class)->runAs($this->ubuntu, fn () => Learner::query()->whereKey($ids['fmt'])->value('phone')));

        // HQ: counts per academy, no names or numbers.
        [, $super] = $this->person(null, 'super_admin', ['email' => 'srini@hq.test']);
        $rows = collect($this->fresh()->getJson($this->url('/platform/phone-check', self::HQ), $this->bearer($super))->assertOk()->json('data'))->keyBy('name');
        $this->assertSame(['invalid' => 1, 'fixable' => 0], array_intersect_key($rows['Ubuntu Skills Academy'], ['invalid' => 1, 'fixable' => 1]));
        $this->assertSame(1, $rows[$this->lebone->name]['invalid']);
        $this->assertSame(['id', 'name', 'invalid', 'fixable'], array_keys($rows['Ubuntu Skills Academy']));
        // An academy can't see HQ's list, and someone without learners.manage can't see the academy's.
        $this->assertContains($this->fresh()->getJson($this->url('/platform/phone-check', self::HQ), $h)->status(), [401, 403, 404]);
        [, $facilitator] = $this->person($this->ubuntu, 'facilitator');
        $this->fresh()->getJson($this->url('/phone-check'), $this->bearer($facilitator))->assertForbidden();
    }
}
